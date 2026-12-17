@php
    use App\Documentos\Conferencia\Situacao;
    use App\Models\SolicitacaoAgendamento;
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Checklist do agendamento {{ $agendamento->numero }}</title>
    <style>
        @page { margin: 14mm 12mm 16mm; }
        * { font-family: "DejaVu Sans", sans-serif; }
        body { font-size: 8.5pt; color: #111; }
        h1 { font-size: 12.5pt; margin: 0 0 2mm; }
        .sub { color: #555; font-size: 8pt; margin-bottom: 3mm; }
        table { width: 100%; border-collapse: collapse; }
        .dados td { border: 0.6pt solid #999; padding: 1.4mm 2mm; vertical-align: top; }
        .dados td.rotulo { width: 27%; background: #f1f1f1; font-weight: bold; }
        .servico { margin-top: 5mm; page-break-inside: auto; }
        .servico-cab { background: #e6e6e6; border: 0.6pt solid #999; padding: 1.6mm 2mm; }
        .servico-cab .nome { font-weight: bold; font-size: 9.5pt; }
        .servico-cab .info { font-size: 7.8pt; color: #333; margin-top: .6mm; }
        .itens td { border: 0.6pt solid #bbb; border-top: 0; padding: 1.2mm 2mm; vertical-align: top; }
        .itens tr { page-break-inside: avoid; }
        .caixa { width: 7mm; text-align: center; }
        .caixa span { display: inline-block; width: 3.6mm; height: 3.6mm; border: 0.8pt solid #222; line-height: 3.6mm;
            font-size: 8pt; font-weight: bold; text-align: center; }
        .situacao { width: 30mm; font-size: 7.5pt; color: #444; }
        .tag { font-size: 6.8pt; color: #555; border: 0.5pt solid #999; border-radius: 1mm; padding: 0 1mm; }
        .pendente { color: #b91c1c; font-weight: bold; }
        .rodape { margin-top: 7mm; font-size: 8pt; }
        .rodape td { padding: 3mm 0 0; }
        .linha { border-bottom: 0.6pt solid #222; display: inline-block; width: 70mm; }
        .legenda { margin-top: 3mm; font-size: 7pt; color: #555; }
    </style>
</head>
<body>
    <h1>Checklist de documentos do agendamento</h1>
    <div class="sub">Gerado pelo PROA em {{ now()->format('d/m/Y H:i') }}. Itens marcados já estão no sistema e foram impressos; marque à mão os demais ao separar a documentação.</div>

    <table class="dados">
        <tr><td class="rotulo">Agendamento</td><td>Nº {{ $agendamento->numero ?? '—' }} · Chave {{ $agendamento->chave ?? '—' }} · {{ $agendamento->ordem }}º do procurador no mês</td></tr>
        <tr><td class="rotulo">Local</td><td>{{ $agendamento->capitania?->nome ?? $agendamento->capitania?->sigla }}</td></tr>
        <tr><td class="rotulo">Data e hora do atendimento</td><td>{{ $agendamento->data_hora ? $agendamento->data_hora->locale('pt_BR')->translatedFormat('l, d \d\e F \d\e Y \à\s H:i') : 'Ainda não marcado' }}</td></tr>
        <tr><td class="rotulo">Representante legal</td><td>{{ $agendamento->prestador?->nome }}{{ $agendamento->prestador?->cpfcnpj ? ' · ' . SolicitacaoAgendamento::formatarDocumento($agendamento->prestador->cpfcnpj) : '' }}</td></tr>
        <tr>
            <td class="rotulo">Comprovante de agendamento</td>
            <td><span class="caixa"><span>{{ $comprovante ? '✓' : '' }}</span></span> {{ $comprovante ? 'No sistema (impresso)' : 'Não anexado' }}</td>
        </tr>
    </table>

    @foreach ($servicos as $i => $conferido)
        @php $servico = $conferido->servico; @endphp
        <div class="servico">
            <div class="servico-cab">
                <div class="nome">{{ $i + 1 }}. {{ $servico->cliente?->nome ?? $servico->cliente_nome ?? 'Interessado' }} · {{ SolicitacaoAgendamento::formatarDocumento($servico->cliente_documento) }}</div>
                <div class="info">{{ $servico->servico?->descricao_sisap }}</div>
                <div class="info">
                    GRU {{ $servico->gru }}
                    @if ($servico->embarcacao) · Embarcação {{ $servico->embarcacao->nome_embarcacao ?: 'sem nome' }}{{ $servico->embarcacao->num_inscricao ? ' (' . $servico->embarcacao->num_inscricao . ')' : '' }}@endif
                    @unless ($conferido->semListaDeDocumentos()) · {{ $conferido->resolvidos() }}/{{ $conferido->obrigatorios()->count() }} obrigatórios no sistema @endunless
                </div>
            </div>

            <table class="itens">
                @forelse ($conferido->itens as $item)
                    @php $s = $item->situacao; @endphp
                    <tr>
                        <td class="caixa"><span>{{ $s->resolvido() ? '✓' : '' }}</span></td>
                        <td>
                            {{ $item->exigido->descricao }}
                            @unless ($item->exigido->obrigatorio) <span class="tag">se aplicável</span> @endunless
                        </td>
                        <td class="situacao">
                            <span @class(['pendente' => $s->pendente()])>{{ $s->rotulo() }}</span>
                            @if ($item->observacao)<br>{{ $item->observacao }}@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="3">Documentação deste serviço não cadastrada no PROA.</td></tr>
                @endforelse
            </table>
        </div>
    @endforeach

    <table class="rodape">
        <tr><td>Conferido por: <span class="linha"></span></td><td>Data: ____/____/________</td></tr>
    </table>
    <div class="legenda">✓ no sistema (impresso neste conjunto). Vencido e faltando precisam ser providenciados; "entregar em mãos" são originais e mídias levados à Capitania.</div>
</body>
</html>
