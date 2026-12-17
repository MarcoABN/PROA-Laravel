<?php

namespace App\Documentos\Impressao;

use App\Models\AgendamentoMarinha;
use App\Models\EscolaNautica;
use App\Models\Proposta;
use App\Models\SolicitacaoAgendamento;
use Illuminate\Support\Facades\Storage;

/**
 * Identidade visual das folhas impressas: logo do PROA, logo e dados da escola náutica (rodapé).
 * A escola é a do procurador (responsável ou instrutor); sem vínculo, a mais usada nas propostas.
 */
final class CabecalhoDosDocumentos
{
    /** Logo do site para a escola que ainda não tem logo no cadastro (domínio do site → arquivo em public/). */
    private const LOGOS_DO_SITE = ['campeaonautica.com.br' => 'images/logo_campeao.jpg'];

    public function __construct(
        public readonly ?string $logoProa,
        public readonly ?EscolaNautica $escola,
        public readonly ?string $logoEscola,
    ) {
    }

    public static function doAgendamento(AgendamentoMarinha $agendamento): self
    {
        $escola = EscolaNautica::query()
            ->where(fn($q) => $q->where('responsavel_id', $agendamento->prestador_id)->orWhere('instrutor_id', $agendamento->prestador_id))
            ->orderBy('id')
            ->first()
            ?? EscolaNautica::query()
                ->orderByDesc(Proposta::query()->selectRaw('count(*)')->whereColumn('escola_nautica_id', (new EscolaNautica())->getTable() . '.id'))
                ->orderBy('id')
                ->first();

        return new self(static::imagem(public_path('images/logo-proa.png')), $escola, static::logoDaEscola($escola));
    }

    private static function logoDaEscola(?EscolaNautica $escola): ?string
    {
        if (!$escola) {
            return null;
        }

        if ($escola->logo_path && Storage::disk('public')->exists($escola->logo_path)) {
            return static::imagem(Storage::disk('public')->path($escola->logo_path));
        }

        foreach (self::LOGOS_DO_SITE as $dominio => $arquivo) {
            if (str_contains((string) $escola->site, $dominio)) {
                return static::imagem(public_path($arquivo));
            }
        }

        return null;
    }

    /** A imagem embutida (data URI): o dompdf não precisa acessar arquivos nem a rede. */
    private static function imagem(string $caminho): ?string
    {
        if (!is_file($caminho)) {
            return null;
        }

        $mime = mime_content_type($caminho) ?: 'image/png';

        return 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($caminho));
    }

    /** Linhas do rodapé: razão social e CNPJ; endereço; contatos. */
    public function rodape(): array
    {
        $e = $this->escola;

        if (!$e) {
            return [];
        }

        $endereco = collect([
            trim(collect([$e->logradouro, $e->numero])->filter()->implode(', ')),
            $e->complemento,
            $e->bairro,
            trim(collect([$e->cidade, $e->uf])->filter()->implode('/')),
            $e->cep ? 'CEP ' . $e->cep : null,
        ])->filter()->implode(' · ');

        $contatos = collect([
            $e->telefone_responsavel,
            $e->telefone_secundario,
            $e->email_contato,
            $e->site ? rtrim(str_ireplace(['https://', 'http://'], '', $e->site), '/') : null,
        ])->filter()->implode(' · ');

        return array_values(array_filter([
            trim($e->razao_social . ($e->cnpj ? ' · CNPJ ' . SolicitacaoAgendamento::formatarDocumento($e->cnpj) : '')),
            $endereco,
            $contatos,
        ]));
    }
}
