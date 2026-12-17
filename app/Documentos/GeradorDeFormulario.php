<?php

namespace App\Documentos;

use App\Anexos\Contracts\AnexoInterface;
use App\Anexos\DeclaracaoResidencia;
use App\Anexos\Procuracao;
use App\Models\Cliente;
use App\Models\Documento;
use App\Models\Embarcacao;
use App\Models\SolicitacaoAgendamento;
use App\Services\AnexoDocService;
use App\Services\AnexoService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Gera um formulário da NORMAM para um serviço do agendamento e guarda o PDF no serviço, para a
 * conferência e a impressão usarem o documento já preenchido.
 */
class GeradorDeFormulario
{
    /** Formulários que também saem só com o cliente (os demais precisam da embarcação). */
    private const ACEITAM_CLIENTE = [Procuracao::class, DeclaracaoResidencia::class];

    public static function aceitaCliente(string $classe): bool
    {
        return in_array($classe, self::ACEITAM_CLIENTE, true);
    }

    /** O cadastro de onde o formulário tira os dados; null quando falta o que ele precisa. */
    public static function registroPara(SolicitacaoAgendamento $servico, string $classe): Embarcacao|Cliente|null
    {
        if ($servico->embarcacao) {
            return $servico->embarcacao;
        }

        return static::aceitaCliente($classe) ? $servico->cliente : null;
    }

    /** Por que o formulário ainda não pode ser gerado (null: pode). */
    public static function impedimento(SolicitacaoAgendamento $servico, string $classe): ?string
    {
        if (!FormulariosNormam::existe($classe)) {
            return 'Formulário não encontrado no sistema.';
        }

        if (static::registroPara($servico, $classe)) {
            return null;
        }

        if (!$servico->cliente) {
            return 'Cadastre o cliente para gerar.';
        }

        return 'Vincule a embarcação para gerar.';
    }

    /** @throws InvalidArgumentException */
    public static function gerarNoServico(SolicitacaoAgendamento $servico, string $classe, array $input): Documento
    {
        if ($motivo = static::impedimento($servico, $classe)) {
            throw new InvalidArgumentException($motivo);
        }

        /** @var AnexoInterface $anexo */
        $anexo = new $classe();
        $pdf = static::pdf($anexo, static::registroPara($servico, $classe), $input);

        $caminho = 'documentos/solicitacao-agendamento/' . $servico->getKey() . '/'
            . Str::slug($anexo->getTitulo()) . '-' . now()->format('YmdHis') . '.pdf';
        Storage::disk(Documento::DISCO)->put($caminho, $pdf);

        // Gerou de novo: a versão anterior sai (o arquivo vai junto, pelo evento do Documento).
        $servico->documentos()->where('anexo', $classe)->get()->each->delete();

        return $servico->documentos()->create([
            'tipo' => TipoDocumento::FormularioPreenchido,
            'anexo' => $classe,
            'descricao' => $anexo->getTitulo(),
            'arquivo' => $caminho,
            'nome_original' => Str::slug($anexo->getTitulo()) . '.pdf',
            'emitido_em' => now()->toDateString(),
        ]);
    }

    /** Conteúdo do PDF preenchido: modelo PDF pelo PDFtk, modelo Word pelo LibreOffice. */
    private static function pdf(AnexoInterface $anexo, Embarcacao|Cliente $registro, array $input): string
    {
        if (strtolower(pathinfo($anexo->getTemplatePath(), PATHINFO_EXTENSION)) === 'docx') {
            $caminho = (new AnexoDocService())->gerarAnexoDocx($registro, $anexo, $input);
            $conteudo = file_get_contents($caminho);
            @unlink($caminho);

            return $conteudo;
        }

        return (new AnexoService())->gerarPdf($anexo, $registro, $input);
    }
}
