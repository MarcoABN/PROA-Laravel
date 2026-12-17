<?php

namespace App\Documentos\Conferencia;

use App\Documentos\Comprovante\ComprovanteLido;
use App\Documentos\Comprovante\InteressadoLido;
use App\Documentos\Comprovante\LeitorComprovanteSisap;
use App\Documentos\FormulariosNormam;
use App\Documentos\GeradorDeFormulario;
use App\Documentos\OrigemDocumento;
use App\Documentos\TipoDocumento;
use App\Models\AgendamentoMarinha;
use App\Models\Documento;
use App\Models\SisapServicoDocumento;
use App\Models\SolicitacaoAgendamento;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Confere a documentação de cada serviço do agendamento contra o que o sistema tem: documentos dos
 * cadastros (cliente, embarcação, procurador), anexados no serviço e formulários gerados.
 * Validade conferida na data do atendimento.
 */
class ConferenciaDoAgendamento
{
    public static function carregar(AgendamentoMarinha $agendamento): AgendamentoMarinha
    {
        return $agendamento->load([
            'prestador.documentos',
            'capitania',
            'documentos',
            'solicitacoes' => fn($q) => $q->whereNull('descartada_em')->orderBy('id'),
            'solicitacoes.servico.documentosExigidos',
            'solicitacoes.cliente.documentos',
            'solicitacoes.cliente.embarcacoes',
            'solicitacoes.embarcacao.documentos',
            'solicitacoes.documentos',
        ]);
    }

    /** Data em que os documentos precisam valer: a do atendimento (ou hoje, se ainda não marcado). */
    public static function dataDeReferencia(AgendamentoMarinha $agendamento): CarbonInterface
    {
        return ($agendamento->data_hora ?? now())->copy()->startOfDay();
    }

    /** @return Collection<int, ServicoConferido> */
    public static function servicos(AgendamentoMarinha $agendamento): Collection
    {
        $data = static::dataDeReferencia($agendamento);
        $lido = static::comprovanteLido($agendamento);

        return $agendamento->solicitacoes
            ->map(function (SolicitacaoAgendamento $servico) use ($agendamento, $data, $lido) {
                $interessado = $lido?->interessado($servico->cliente_documento);

                return new ServicoConferido(
                    $servico,
                    $servico->servico?->documentosExigidos
                        ->map(fn(SisapServicoDocumento $exigido) => static::conferir($exigido, $servico, $agendamento, $data))
                        ->values() ?? collect(),
                    agendado: $lido ? $interessado !== null : null,
                    noComprovante: $interessado,
                );
            })
            ->values();
    }

    /**
     * Os serviços agrupados por cliente, na ordem do cadastro: uma pasta por cliente.
     * Com $documento, só a pasta desse cliente.
     *
     * @param  Collection<int, ServicoConferido>  $servicos
     * @return Collection<int, PastaDoCliente>
     */
    public static function pastas(Collection $servicos, ?string $documento = null): Collection
    {
        $documento = $documento !== null ? preg_replace('/\D/', '', $documento) : null;

        return $servicos
            ->groupBy(fn(ServicoConferido $s) => $s->documentoDoCliente())
            ->values()
            ->map(fn(Collection $doCliente, int $i) => new PastaDoCliente($i + 1, $doCliente->first()->documentoDoCliente(), $doCliente->values()))
            ->when($documento !== null, fn(Collection $pastas) => $pastas->filter(fn(PastaDoCliente $p) => $p->documento === $documento))
            ->values();
    }

    /**
     * O comprovante anexado, lido (número, chave, data e interessados). Null sem comprovante ou quando o
     * PDF não tem texto (escaneado). Guardado em cache pelo arquivo, que muda a cada novo anexo.
     */
    public static function comprovanteLido(AgendamentoMarinha $agendamento): ?ComprovanteLido
    {
        $documento = static::comprovanteDoAgendamento($agendamento);

        if (!$documento || !str_ends_with(strtolower($documento->arquivo), '.pdf')) {
            return null;
        }

        $lido = Cache::rememberForever('comprovante-sisap:v1:' . md5($documento->arquivo), function () use ($documento) {
            $disco = Storage::disk(Documento::DISCO);

            return ($disco->exists($documento->arquivo) ? LeitorComprovanteSisap::lerArquivo($disco->get($documento->arquivo)) : null) ?? false;
        });

        return $lido instanceof ComprovanteLido ? $lido : null;
    }

    /**
     * Interessados do comprovante que não estão entre os serviços do agendamento no PROA.
     *
     * @return list<InteressadoLido>
     */
    public static function interessadosForaDoSistema(AgendamentoMarinha $agendamento): array
    {
        $lido = static::comprovanteLido($agendamento);
        $noSistema = $agendamento->solicitacoes->map(fn(SolicitacaoAgendamento $s) => preg_replace('/\D/', '', (string) $s->cliente_documento))->all();

        return array_values(array_filter($lido?->interessados ?? [], fn(InteressadoLido $i) => !in_array($i->documento, $noSistema, true)));
    }

    public static function conferir(SisapServicoDocumento $exigido, SolicitacaoAgendamento $servico, AgendamentoMarinha $agendamento, CarbonInterface $data): ItemConferido
    {
        $semDocumento = $exigido->obrigatorio ? Situacao::Faltando : Situacao::Opcional;
        $formulario = FormulariosNormam::existe($exigido->anexo) ? $exigido->anexo : null;
        $impedimento = $formulario ? GeradorDeFormulario::impedimento($servico, $formulario) : null;
        $gerado = $formulario ? static::gerado($servico, $formulario) : null;

        if ($exigido->origem === OrigemDocumento::Entrega) {
            return new ItemConferido($exigido, Situacao::Entrega);
        }

        if ($exigido->origem === OrigemDocumento::Gerado) {
            return new ItemConferido(
                $exigido,
                $gerado ? Situacao::Ok : $semDocumento,
                documento: $gerado,
                observacao: $gerado ? 'Gerado em ' . $gerado->created_at->format('d/m/Y') : $impedimento,
                formulario: $formulario,
                formularioImpedido: $impedimento,
            );
        }

        $tipo = $exigido->tipoPara($servico->cliente_documento);
        $dono = static::dono($exigido->origem, $servico, $agendamento);
        $documentos = $dono && $tipo
            ? $dono->documentos->filter(fn(Documento $d) => $d->tipo === $tipo)->sortByDesc('id')->values()
            : collect();
        $valido = $documentos->first(fn(Documento $d) => $d->validoEm($data));

        $item = fn(Situacao $situacao, ?Documento $documento = null, ?string $observacao = null) => new ItemConferido(
            $exigido, $situacao, $documento, $observacao, $dono, $tipo, $formulario, $impedimento,
            $exigido->anexo_substitui ? null : $gerado,
        );

        if ($valido) {
            return $item(Situacao::Ok, $valido, ($v = $valido->vencimento()) ? 'Vale até ' . $v->format('d/m/Y') : null);
        }

        if ($exigido->anexo_substitui && $gerado) {
            return $item(Situacao::Substituido, $gerado, 'Substituído por ' . $gerado->rotulo());
        }

        if ($vencido = $documentos->first()) {
            return $item(Situacao::Vencido, $vencido, 'Vence em ' . $vencido->vencimento()->format('d/m/Y') . ', antes do atendimento');
        }

        // Fotos vão em mídia ao órgão: guardar no sistema é opcional, a falta não é pendência.
        if ($tipo && !$tipo->imprimivel()) {
            return $item(Situacao::Entrega);
        }

        return $item($semDocumento, null, match (true) {
            !$dono && $exigido->origem === OrigemDocumento::Cliente => 'Cliente sem cadastro no PROA',
            !$dono && $exigido->origem === OrigemDocumento::Embarcacao => $servico->cliente ? 'Embarcação não vinculada' : 'Cliente sem cadastro no PROA',
            !$dono && $exigido->origem === OrigemDocumento::Procurador => 'Procurador não encontrado',
            $tipo !== null && $tipo !== $exigido->tipo_documento => static::observacaoPessoaJuridica($tipo, $dono),
            $gerado !== null => 'Formulário gerado: anexe a via assinada',
            $exigido->anexo_substitui && $formulario => 'Ou gere: ' . FormulariosNormam::titulo($formulario),
            default => null,
        });
    }

    /**
     * Pessoa jurídica pede outro documento (ex.: contrato social no lugar da identidade). Avisa quando o
     * cadastro tem documentos de outro tipo, que não valem para o item.
     */
    private static function observacaoPessoaJuridica(TipoDocumento $tipo, ?Model $dono): string
    {
        $outros = $dono?->documentos
            ->map(fn(Documento $d) => $d->tipo)
            ->reject(fn(TipoDocumento $t) => $t === $tipo)
            ->filter(fn(TipoDocumento $t) => in_array($t, [TipoDocumento::Identidade, TipoDocumento::CpfCnpj], true))
            ->unique(fn(TipoDocumento $t) => $t->value)
            ->map(fn(TipoDocumento $t) => $t->rotulo());

        return 'Pessoa jurídica: anexe ' . mb_strtolower($tipo->rotulo())
            . ($outros?->isNotEmpty() ? ' (no cadastro há ' . $outros->implode(' e ') . ', que não vale para este item)' : '');
    }

    /** Onde o documento é anexado (null: cadastro ausente). */
    private static function dono(OrigemDocumento $origem, SolicitacaoAgendamento $servico, AgendamentoMarinha $agendamento): ?Model
    {
        return match ($origem) {
            OrigemDocumento::Cliente => $servico->cliente,
            OrigemDocumento::Embarcacao => $servico->embarcacao,
            OrigemDocumento::Procurador => $agendamento->prestador,
            OrigemDocumento::Servico => $servico,
            default => null,
        };
    }

    private static function gerado(SolicitacaoAgendamento $servico, string $formulario): ?Documento
    {
        return $servico->documentos
            ->filter(fn(Documento $d) => $d->anexo === $formulario)
            ->sortByDesc('id')
            ->first();
    }

    public static function comprovanteDoAgendamento(AgendamentoMarinha $agendamento): ?Documento
    {
        return $agendamento->documentos
            ->filter(fn(Documento $d) => $d->tipo === TipoDocumento::ComprovanteAgendamento)
            ->sortByDesc('id')
            ->first();
    }
}
