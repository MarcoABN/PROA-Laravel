<?php

namespace App\Http\Controllers;

use App\Documentos\Impressao\ImpressaoDoAgendamento;
use App\Models\AgendamentoMarinha;
use App\Support\AcessoAgendamento;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RuntimeException;

class ImpressaoAgendamentoController extends Controller
{
    /**
     * PDF da documentação do agendamento (aberto no navegador para imprimir).
     * ?checklist=0 tira a página de conferência; ?somente=checklist imprime só ela.
     */
    public function __invoke(Request $request, AgendamentoMarinha $agendamento): Response
    {
        abort_unless(AcessoAgendamento::permitido(), 403);

        $impressao = new ImpressaoDoAgendamento($agendamento);
        $somenteChecklist = $request->query('somente') === 'checklist';

        try {
            $pdf = $somenteChecklist ? $impressao->checklist() : $impressao->gerar($request->boolean('checklist', true));
        } catch (RuntimeException $e) {
            report($e);
            abort(422, $e->getMessage());
        }

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $impressao->nomeDoArquivo($somenteChecklist ? 'checklist' : 'documentos') . '"',
        ]);
    }
}
