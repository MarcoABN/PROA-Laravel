@php
    use App\Documentos\Conferencia\Situacao;
    use App\Models\SolicitacaoAgendamento;

    $p = $agendamento->prestador;
    $escola = $cabecalho->escola;
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Conferência da documentação · {{ $agendamento->numero }}</title>
    <style>
        @page { margin: 26mm 12mm 19mm; }
        * { font-family: "DejaVu Sans", sans-serif; }
        body { font-size: 7.8pt; color: #1f2937; }

        /* Cabeçalho e rodapé fixos, repetidos em cada página */
        header { position: fixed; top: -21mm; left: 0; right: 0; height: 18mm; }
        footer { position: fixed; bottom: -15mm; left: 0; right: 0; height: 13mm; }
        .cab { width: 100%; border-collapse: collapse; border-bottom: 1.2pt solid #0b3b6f; }
        .cab td { vertical-align: middle; padding-bottom: 2mm; }
        .cab .logo-proa img { height: 12mm; }
        .cab .logo-escola { text-align: right; }
        .cab .logo-escola img { height: 15mm; }
        .cab .titulo { text-align: center; }
        .cab .titulo .t1 { font-size: 11pt; font-weight: bold; color: #0b3b6f; letter-spacing: .2pt; }
        .cab .titulo .t2 { font-size: 7.6pt; color: #6b7280; margin-top: .8mm; }
        .rod { width: 100%; border-collapse: collapse; border-top: .8pt solid #0b3b6f; font-size: 6.8pt; color: #4b5563; }
        .rod td { padding-top: 1.5mm; vertical-align: top; }
        .rod .esc { font-weight: bold; color: #0b3b6f; }
        .rod .dir { text-align: right; white-space: nowrap; }

        .pasta { page-break-after: always; }
        .pasta:last-child { page-break-after: auto; }

        .faixa { background: #0b3b6f; color: #fff; padding: 2mm 3mm; font-size: 10pt; font-weight: bold; }
        .faixa .doc { font-weight: normal; font-size: 8.5pt; }
        .faixa .num { float: right; font-weight: normal; font-size: 7.8pt; margin-top: .6mm; }

        table { width: 100%; border-collapse: collapse; }
        .dados td { border: .6pt solid #cbd5e1; padding: 1mm 2mm; vertical-align: top; }
        .dados td.rotulo { width: 22%; background: #f1f5f9; font-weight: bold; color: #334155; font-size: 7.6pt; }

        .servico { margin-top: 3mm; }
        .servico-cab { background: #e8eef6; border: .6pt solid #cbd5e1; border-bottom: 0; padding: 1.6mm 2mm; }
        .servico-cab .nome { font-weight: bold; font-size: 8.4pt; color: #0b3b6f; }
        .servico-cab .info { font-size: 7.5pt; color: #374151; margin-top: .6mm; }
        .alerta { color: #b45309; font-weight: bold; }
        .itens th { background: #f8fafc; border: .6pt solid #cbd5e1; padding: 1mm 2mm; font-size: 6.8pt; color: #64748b;
            text-transform: uppercase; text-align: left; }
        .itens td { border: .6pt solid #cbd5e1; padding: .8mm 2mm; vertical-align: top; line-height: 1.25; }
        .itens tr { page-break-inside: avoid; }
        .caixa { width: 6mm; text-align: center; }
        .caixa span { display: inline-block; width: 3.8mm; height: 3.8mm; border: .9pt solid #1f2937; line-height: 3.8mm;
            font-size: 9.5pt; font-weight: bold; text-align: center; color: #0b3b6f; }
        .caixa span b { position: relative; top: -.35mm; }

        /* Densidade: a folha de cada cliente cabe numa página; quanto mais itens, mais compacta (d1..d4). */
        .d1 { font-size: 7.2pt; } .d1 .itens td { padding: .55mm 1.8mm; } .d1 .situacao { font-size: 6.5pt; }
        .d1 .servico { margin-top: 2.2mm; } .d1 .fecho .obs { height: 9mm; }
        .d2 { font-size: 6.6pt; } .d2 .itens td { padding: .35mm 1.6mm; line-height: 1.15; } .d2 .situacao { font-size: 6pt; }
        .d2 .servico { margin-top: 1.8mm; } .d2 .fecho .obs { height: 8mm; } .d2 .tag { font-size: 5.6pt; }
        .d2 .caixa span { width: 3mm; height: 3mm; line-height: 3mm; font-size: 8pt; }
        .d3 { font-size: 6pt; } .d3 .itens td { padding: .2mm 1.4mm; line-height: 1.1; } .d3 .situacao { font-size: 5.5pt; }
        .d3 .servico { margin-top: 1.4mm; } .d3 .fecho .obs { height: 7mm; } .d3 .tag { font-size: 5.2pt; }
        .d3 .caixa span { width: 2.7mm; height: 2.7mm; line-height: 2.7mm; font-size: 7pt; } .d3 .legenda { display: none; }
        .d3 .dados td { padding: .5mm 1.6mm; }
        .d4 { font-size: 5.4pt; } .d4 .itens td { padding: .1mm 1.2mm; line-height: 1.05; } .d4 .situacao { font-size: 5pt; }
        .d4 .servico { margin-top: 1mm; } .d4 .fecho .obs { height: 6mm; } .d4 .tag { font-size: 4.8pt; }
        .d4 .caixa span { width: 2.4mm; height: 2.4mm; line-height: 2.4mm; font-size: 6.5pt; } .d4 .legenda { display: none; }
        .d4 .dados td { padding: .3mm 1.4mm; } .d4 .faixa { padding: 1.2mm 2.5mm; font-size: 8.5pt; }
        .d2 .servico-cab, .d3 .servico-cab, .d4 .servico-cab { padding: .9mm 2mm; }
        .d2 .servico-cab .nome { font-size: 7.6pt; } .d2 .servico-cab .info { font-size: 6.8pt; }
        .d3 .servico-cab .nome { font-size: 6.8pt; } .d3 .servico-cab .info { font-size: 6pt; margin-top: .2mm; }
        .d4 .servico-cab .nome { font-size: 6.2pt; } .d4 .servico-cab .info { font-size: 5.4pt; margin-top: 0; }
        .d3 .itens th, .d4 .itens th { padding: .2mm 1.4mm; font-size: 5.4pt; }
        .d3 .dados td.rotulo, .d4 .dados td.rotulo { font-size: 6pt; }
        .d4 .itens td { line-height: 1; } .d4 .fecho { margin-top: 1.5mm; }
        .situacao { width: 38mm; font-size: 6.9pt; color: #4b5563; }
        .tag { font-size: 6.4pt; color: #64748b; border: .5pt solid #94a3b8; border-radius: 1mm; padding: 0 1mm; }
        .pendente { color: #b91c1c; font-weight: bold; }
        .anexo { display: block; font-size: .88em; font-weight: bold; color: #0b3b6f; margin-top: .2mm; }
        .d2 .anexo, .d3 .anexo, .d4 .anexo { display: inline; margin: 0 0 0 1mm; }
        .ok { color: #047857; font-weight: bold; }

        .fecho { margin-top: 3mm; page-break-inside: avoid; }
        .fecho td { vertical-align: bottom; font-size: 7pt; color: #4b5563; }
        .fecho .obs { border: .6pt solid #cbd5e1; height: 11mm; vertical-align: top; padding: 1mm 2mm; color: #64748b; }
        .fecho .linha { border-top: .7pt solid #1f2937; padding-top: .8mm; text-align: center; }
        .legenda { margin-top: 2.5mm; font-size: 6.6pt; color: #64748b; }
    </style>
</head>
<body>
    <header>
        <table class="cab">
            <tr>
                <td class="logo-proa" style="width: 22%">
                    @if ($cabecalho->logoProa)<img src="{{ $cabecalho->logoProa }}" alt="PROA">@endif
                </td>
                <td class="titulo">
                    <div class="t1">CONFERÊNCIA DA DOCUMENTAÇÃO</div>
                    <div class="t2">Agendamento eletrônico SISAP · Marinha do Brasil</div>
                </td>
                <td class="logo-escola" style="width: 22%">
                    @if ($cabecalho->logoEscola)
                        <img src="{{ $cabecalho->logoEscola }}" alt="{{ $escola?->razao_social }}">
                    @elseif ($escola)
                        <strong style="color: #0b3b6f">{{ $escola->razao_social }}</strong>
                    @endif
                </td>
            </tr>
        </table>
    </header>

    <footer>
        <table class="rod">
            <tr>
                <td>
                    @foreach ($cabecalho->rodape() as $i => $linha)
                        <div @class(['esc' => $i === 0])>{{ $linha }}</div>
                    @endforeach
                </td>
                <td class="dir">
                    Emitido pelo PROA em {{ now()->format('d/m/Y \à\s H:i') }}<br>
                    Agendamento nº {{ $agendamento->numero ?? '—' }}
                </td>
            </tr>
        </table>
    </footer>

    @foreach ($pastas as $pasta)
        <div class="pasta d{{ $densidades[$pasta->numero] ?? 0 }}">
            <div class="faixa">
                <span class="num">Cliente {{ $pasta->numero }} de {{ $totalDeClientes }}</span>
                {{ $pasta->nome() }} <span class="doc">· {{ $pasta->documentoFormatado() }}</span>
            </div>

            <table class="dados">
                <tr>
                    <td class="rotulo">Agendamento</td>
                    <td>Nº <strong>{{ $agendamento->numero ?? '—' }}</strong> · Chave <strong>{{ $agendamento->chave ?? '—' }}</strong></td>
                    <td class="rotulo">Comprovante</td>
                    <td>{{ $comprovante ? 'Anexado no PROA' : 'Não anexado' }}</td>
                </tr>
                <tr>
                    <td class="rotulo">Atendimento</td>
                    <td colspan="3">
                        {{ $agendamento->data_hora ? $agendamento->data_hora->locale('pt_BR')->translatedFormat('l, d \d\e F \d\e Y \à\s H:i') : 'Ainda não marcado' }}
                        · {{ $agendamento->capitania?->nome ?? $agendamento->capitania?->sigla }}
                    </td>
                </tr>
                <tr>
                    <td class="rotulo">Representante legal</td>
                    <td colspan="3">{{ $p?->nome }}{{ $p?->cpfcnpj ? ' · CPF ' . SolicitacaoAgendamento::formatarDocumento($p->cpfcnpj) : '' }}</td>
                </tr>
            </table>

            @foreach ($pasta->servicos as $conferido)
                @php $servico = $conferido->servico; @endphp
                <div class="servico">
                    <div class="servico-cab">
                        <div class="nome">{{ $servico->servico?->descricao_sisap ?? 'Serviço' }}</div>
                        <div class="info">
                            GRU {{ $servico->gru }}
                            @if ($servico->embarcacao) · Embarcação {{ $servico->embarcacao->nome_embarcacao ?: 'sem nome' }}{{ $servico->embarcacao->num_inscricao ? ' (' . $servico->embarcacao->num_inscricao . ')' : '' }}@endif
                            @unless ($conferido->semListaDeDocumentos()) · <span class="{{ $conferido->pendentes() ? 'pendente' : 'ok' }}">{{ $conferido->resolvidos() }}/{{ $conferido->obrigatorios()->count() }} obrigatórios no sistema</span> @endunless
                        </div>
                        @if ($diferente = $conferido->servicoDiferenteNoComprovante())
                            <div class="info alerta">No comprovante: {{ $diferente }}</div>
                        @endif
                    </div>

                    <table class="itens">
                        <tr><th class="caixa">OK</th><th>Documento exigido</th><th class="situacao">Situação</th></tr>
                        @forelse ($conferido->itens as $item)
                            @php $s = $item->situacao; @endphp
                            <tr>
                                <td class="caixa"><span>@if ($s->resolvido())<b>X</b>@endif</span></td>
                                <td>
                                    {{ $item->exigido->descricao }}
                                    @unless ($item->exigido->obrigatorio) <span class="tag">se aplicável</span> @endunless
                                    @php $anexo = \App\Documentos\FormulariosNormam::titulo($item->exigido->anexo); @endphp
                                    @if ($anexo && str_starts_with($anexo, 'Anexo'))
                                        <span class="anexo">{{ $item->exigido->anexo_substitui ? 'ou ' : '' }}{{ $anexo }}</span>
                                    @endif
                                </td>
                                {{-- Pendente fica em branco: depois de providenciado, o item é marcado à mão. --}}
                                <td class="situacao">
                                    @unless ($s->pendente())
                                        {{ $s->rotulo() }}
                                        @if ($item->observacao)<br>{{ $item->observacao }}@endif
                                    @endunless
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3">Documentação deste serviço não cadastrada no PROA.</td></tr>
                        @endforelse
                    </table>
                </div>
            @endforeach

            <table class="fecho">
                <tr>
                    <td class="obs" style="width: 52%">Observações:</td>
                    <td style="width: 3%"></td>
                    <td style="width: 28%"><div class="linha">Conferido por</div></td>
                    <td style="width: 2%"></td>
                    <td style="width: 15%"><div class="linha">Data</div></td>
                </tr>
            </table>
            <div class="legenda">X: já no sistema e impresso nesta pasta. Itens em branco: providenciar e marcar à mão. "Entregar em mãos": originais e mídias levados à Capitania.</div>
        </div>
    @endforeach
</body>
</html>
