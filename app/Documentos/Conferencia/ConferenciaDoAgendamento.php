<?php

namespace App\Documentos\Conferencia;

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

        return $agendamento->solicitacoes
            ->map(fn(SolicitacaoAgendamento $servico) => new ServicoConferido(
                $servico,
                $servico->servico?->documentosExigidos
                    ->map(fn(SisapServicoDocumento $exigido) => static::conferir($exigido, $servico, $agendamento, $data))
                    ->values() ?? collect(),
            ))
            ->values();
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
            return $item(Situacao::Entrega, null, 'Entregar em mídia');
        }

        return $item($semDocumento, null, match (true) {
            !$dono && $exigido->origem === OrigemDocumento::Cliente => 'Cliente sem cadastro no PROA',
            !$dono && $exigido->origem === OrigemDocumento::Embarcacao => $servico->cliente ? 'Embarcação não vinculada' : 'Cliente sem cadastro no PROA',
            !$dono && $exigido->origem === OrigemDocumento::Procurador => 'Procurador não encontrado',
            $gerado !== null => 'Formulário gerado: anexe a via assinada',
            $exigido->anexo_substitui && $formulario => 'Ou gere: ' . FormulariosNormam::titulo($formulario),
            default => null,
        });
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
