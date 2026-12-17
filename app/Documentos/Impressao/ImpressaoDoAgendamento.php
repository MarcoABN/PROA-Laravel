<?php

namespace App\Documentos\Impressao;

use App\Documentos\Conferencia\ConferenciaDoAgendamento;
use App\Documentos\Conferencia\PastaDoCliente;
use App\Models\AgendamentoMarinha;
use App\Models\Documento;
use Barryvdh\DomPDF\Facade\Pdf as DomPdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use mikehaertl\pdftk\Pdf;
use RuntimeException;

/**
 * A pasta do procurador para o dia do atendimento, num PDF só:
 * comprovante de agendamento (um por agendamento) → para cada cliente que consta no comprovante, a folha de
 * conferência dele e os documentos do sistema na ordem do rodapé. Fotos e itens entregues em mãos não entram.
 * Com um cliente escolhido, só a parte dele (sem o comprovante).
 */
class ImpressaoDoAgendamento
{
    private AgendamentoMarinha $agendamento;

    /** @var Collection<int, PastaDoCliente> */
    private Collection $pastas;

    /** @var list<string> arquivos temporários a apagar no fim */
    private array $temporarios = [];

    public function __construct(AgendamentoMarinha $agendamento, private readonly ?string $cliente = null)
    {
        $this->agendamento = ConferenciaDoAgendamento::carregar($agendamento);
        $this->pastas = ConferenciaDoAgendamento::pastas(ConferenciaDoAgendamento::servicos($this->agendamento), $cliente)
            ->reject(fn(PastaDoCliente $pasta) => $pasta->foraDoComprovante())
            ->values();
    }

    /** @return Collection<int, PastaDoCliente> */
    public function pastas(): Collection
    {
        return $this->pastas;
    }

    public function nomeDoArquivo(string $prefixo = 'documentos'): string
    {
        $nome = $prefixo . '-' . preg_replace('/\W+/', '-', $this->agendamento->numero ?: 'agendamento-' . $this->agendamento->id);

        if ($this->cliente !== null && ($pasta = $this->pastas->first())) {
            $nome .= '-' . $pasta->nomeParaArquivo();
        }

        return $nome . '.pdf';
    }

    /** As folhas de conferência (uma por cliente), num PDF. */
    public function checklist(): string
    {
        if ($this->pastas->isEmpty()) {
            throw new RuntimeException('Nenhum cliente deste agendamento consta no comprovante do SISAP.');
        }

        return $this->folhas($this->pastas);
    }

    /** Níveis de densidade da folha (0 = normal, 4 = mais compacta). */
    private const DENSIDADE_MAXIMA = 4;

    /** @var array<int, int> densidade escolhida por pasta (número do cliente) */
    private array $densidades = [];

    /** @param  Collection<int, PastaDoCliente>  $pastas */
    private function folhas(Collection $pastas): string
    {
        foreach ($pastas as $pasta) {
            $this->densidades[$pasta->numero] ??= $this->densidadeQueCabe($pasta);
        }

        return $this->renderizar($pastas)->output();
    }

    /** A densidade mais confortável em que a folha do cliente cabe numa página só. */
    private function densidadeQueCabe(PastaDoCliente $pasta): int
    {
        for ($d = 0; $d < self::DENSIDADE_MAXIMA; $d++) {
            $pdf = $this->renderizar(collect([$pasta]), [$pasta->numero => $d]);
            $pdf->render();

            if ($pdf->getDomPDF()->getCanvas()->get_page_count() <= 1) {
                return $d;
            }
        }

        return self::DENSIDADE_MAXIMA;
    }

    /** @param  Collection<int, PastaDoCliente>  $pastas */
    private function renderizar(Collection $pastas, ?array $densidades = null): \Barryvdh\DomPDF\PDF
    {
        $this->cabecalho ??= CabecalhoDosDocumentos::doAgendamento($this->agendamento);
        $this->totalDeClientes ??= ConferenciaDoAgendamento::pastas(ConferenciaDoAgendamento::servicos($this->agendamento))
            ->reject(fn(PastaDoCliente $p) => $p->foraDoComprovante())->count();

        return DomPdf::loadView('pdf.checklist-agendamento', [
            'agendamento' => $this->agendamento,
            'pastas' => $pastas,
            'densidades' => $densidades ?? $this->densidades,
            'totalDeClientes' => $this->totalDeClientes,
            'comprovante' => ConferenciaDoAgendamento::comprovanteDoAgendamento($this->agendamento),
            'cabecalho' => $this->cabecalho,
        ])->setPaper('a4');
    }

    private ?CabecalhoDosDocumentos $cabecalho = null;

    private ?int $totalDeClientes = null;

    /**
     * Documentos do sistema que entram na impressão, na ordem: o comprovante (só na pasta completa) e,
     * por cliente, os documentos dele.
     *
     * @return list<Documento>
     */
    public function documentos(): array
    {
        $lista = [];

        if ($this->cliente === null && ($comprovante = ConferenciaDoAgendamento::comprovanteDoAgendamento($this->agendamento))) {
            $lista[] = $comprovante;
        }

        foreach ($this->pastas as $pasta) {
            array_push($lista, ...$pasta->documentos());
        }

        return $lista;
    }

    /**
     * O PDF da pasta. Sem a folha de conferência, só os documentos.
     *
     * @throws RuntimeException quando não há o que imprimir ou um arquivo não pode ser juntado
     */
    public function gerar(bool $comChecklist = true): string
    {
        try {
            $partes = [];

            if ($this->cliente === null && ($comprovante = ConferenciaDoAgendamento::comprovanteDoAgendamento($this->agendamento))) {
                $partes[] = $this->comoPdf($comprovante);
            }

            foreach ($this->pastas as $pasta) {
                if ($comChecklist) {
                    $partes[] = $this->temporario($this->folhas(collect([$pasta])));
                }

                foreach ($pasta->documentos() as $documento) {
                    $partes[] = $this->comoPdf($documento);
                }
            }

            if ($partes === []) {
                throw new RuntimeException($this->pastas->isEmpty()
                    ? 'Nenhum cliente deste agendamento consta no comprovante do SISAP.'
                    : 'Nenhum documento deste agendamento está no sistema para imprimir.');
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
