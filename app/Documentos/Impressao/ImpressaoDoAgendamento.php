<?php

namespace App\Documentos\Impressao;

use App\Documentos\Conferencia\ConferenciaDoAgendamento;
use App\Documentos\Conferencia\ItemConferido;
use App\Documentos\Conferencia\ServicoConferido;
use App\Models\AgendamentoMarinha;
use App\Models\Documento;
use Barryvdh\DomPDF\Facade\Pdf as DomPdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use mikehaertl\pdftk\Pdf;
use RuntimeException;

/**
 * Um PDF só com a documentação do agendamento, na ordem de entrega:
 * checklist (opcional) → comprovante de agendamento → para cada interessado, os documentos do sistema
 * na ordem do rodapé do comprovante. Fotos e itens entregues em mãos não entram.
 */
class ImpressaoDoAgendamento
{
    private AgendamentoMarinha $agendamento;

    /** @var Collection<int, ServicoConferido> */
    private Collection $servicos;

    /** @var list<string> arquivos temporários a apagar no fim */
    private array $temporarios = [];

    public function __construct(AgendamentoMarinha $agendamento)
    {
        $this->agendamento = ConferenciaDoAgendamento::carregar($agendamento);
        $this->servicos = ConferenciaDoAgendamento::servicos($this->agendamento);
    }

    public function nomeDoArquivo(string $prefixo = 'documentos'): string
    {
        return $prefixo . '-agendamento-' . preg_replace('/\W+/', '-', $this->agendamento->numero ?: (string) $this->agendamento->id) . '.pdf';
    }

    /** A página de conferência: dados do agendamento e checklist por interessado. */
    public function checklist(): string
    {
        return DomPdf::loadView('pdf.checklist-agendamento', [
            'agendamento' => $this->agendamento,
            'servicos' => $this->servicos,
            'comprovante' => ConferenciaDoAgendamento::comprovanteDoAgendamento($this->agendamento),
        ])->setPaper('a4')->output();
    }

    /**
     * Documentos que entram na impressão, na ordem. O mesmo documento não se repete dentro de um
     * interessado (ex.: a identidade do procurador vai uma vez por processo).
     *
     * @return list<Documento>
     */
    public function documentos(): array
    {
        $lista = [];

        if ($comprovante = ConferenciaDoAgendamento::comprovanteDoAgendamento($this->agendamento)) {
            $lista[] = $comprovante;
        }

        foreach ($this->servicos as $conferido) {
            $conferido->itens
                ->filter(fn(ItemConferido $item) => $item->situacao->resolvido() && $item->imprimivel())
                ->map(fn(ItemConferido $item) => $item->documento)
                ->unique('id')
                ->each(function (Documento $documento) use (&$lista) {
                    $lista[] = $documento;
                });
        }

        return $lista;
    }

    /**
     * O PDF completo.
     *
     * @throws RuntimeException quando um arquivo não pode ser juntado
     */
    public function gerar(bool $comChecklist = true): string
    {
        try {
            $partes = [];

            if ($comChecklist) {
                $partes[] = $this->temporario($this->checklist());
            }

            foreach ($this->documentos() as $documento) {
                $partes[] = $this->comoPdf($documento);
            }

            if ($partes === []) {
                throw new RuntimeException('Nenhum documento do agendamento está no sistema para imprimir.');
            }

            return count($partes) === 1 ? file_get_contents($partes[0]) : $this->juntar($partes);
        } finally {
            foreach ($this->temporarios as $arquivo) {
                @unlink($arquivo);
            }
        }
    }

    /** Caminho de um PDF do documento: o próprio arquivo, ou a imagem numa página A4. */
    private function comoPdf(Documento $documento): string
    {
        $disco = Storage::disk(Documento::DISCO);

        if (!$disco->exists($documento->arquivo)) {
            throw new RuntimeException("Arquivo não encontrado: {$documento->rotulo()}.");
        }

        $mime = $disco->mimeType($documento->arquivo) ?: '';

        if ($mime === 'application/pdf') {
            return $disco->path($documento->arquivo);
        }

        if (str_starts_with($mime, 'image/')) {
            $html = '<html><head><style>@page{margin:10mm}body{margin:0;text-align:center}'
                . 'img{max-width:190mm;max-height:270mm}</style></head><body>'
                . '<img src="data:' . $mime . ';base64,' . base64_encode($disco->get($documento->arquivo)) . '">'
                . '</body></html>';

            return $this->temporario(DomPdf::loadHTML($html)->setPaper('a4')->output());
        }

        throw new RuntimeException("Formato não suportado na impressão: {$documento->rotulo()}.");
    }

    /** Junta os PDFs na ordem com o PDFtk. */
    private function juntar(array $partes): string
    {
        $arquivos = [];
        foreach (array_values($partes) as $i => $parte) {
            $arquivos[$this->alca($i)] = $parte;
        }

        $pdf = new Pdf($arquivos, ['command' => config('services.pdftk.binary', 'pdftk')]);

        foreach (array_keys($arquivos) as $alca) {
            $pdf->cat(1, 'end', $alca);
        }

        $saida = $this->temporario('');

        if (!$pdf->saveAs($saida)) {
            throw new RuntimeException('Não foi possível juntar os PDFs: ' . ($pdf->getError() ?: 'PDFtk indisponível.')
                . ' Verifique se algum arquivo anexado é um PDF protegido por senha.');
        }

        return file_get_contents($saida);
    }

    /** Alça do PDFtk para o i-ésimo arquivo: A..Z, AA, AB... (só letras maiúsculas). */
    private function alca(int $i): string
    {
        $alca = '';
        for ($n = $i + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $alca = chr(65 + ($n - 1) % 26) . $alca;
        }

        return $alca;
    }

    private function temporario(string $conteudo): string
    {
        $pasta = storage_path('app/private/temp');
        File::ensureDirectoryExists($pasta);

        $arquivo = $pasta . DIRECTORY_SEPARATOR . 'impressao_' . uniqid('', true) . '.pdf';
        file_put_contents($arquivo, $conteudo);

        return $this->temporarios[] = $arquivo;
    }
}
