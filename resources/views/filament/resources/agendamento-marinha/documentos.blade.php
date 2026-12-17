@php
    use App\Documentos\Conferencia\ConferenciaDoAgendamento;
    use App\Documentos\Conferencia\Situacao;
    use App\Documentos\TipoDocumento;
    use App\Filament\Resources\AgendamentoMarinhaResource\Pages\DocumentosAgendamento as Tela;
    use App\Models\SolicitacaoAgendamento;

    $agendamento = $this->agendamento;
    $servicos = $this->servicos;
    $comprovante = ConferenciaDoAgendamento::comprovanteDoAgendamento($agendamento);
@endphp

{{--
    O painel usa o CSS compilado do Filament: classes utilitárias novas não existem, então a conferência
    tem estilo próprio aqui (com o modo escuro do Filament, classe .dark no <html>).
--}}
<x-filament-panels::page>
    <style>
        .proa-doc-servico { border: 1px solid rgb(229 231 235); border-radius: .75rem; background: #fff; overflow: hidden; }
        .dark .proa-doc-servico { background: rgb(var(--gray-900)); border-color: rgb(255 255 255 / .1); }
        .proa-doc-cabecalho { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: .75rem;
            padding: .85rem 1rem; border-bottom: 1px solid rgb(229 231 235); }
        .dark .proa-doc-cabecalho { border-color: rgb(255 255 255 / .1); }
        .proa-doc-nome { font-weight: 600; font-size: .95rem; color: rgb(var(--gray-950)); }
        .dark .proa-doc-nome { color: #fff; }
        .proa-doc-sub { font-size: .8rem; color: rgb(var(--gray-500)); display: flex; flex-wrap: wrap; gap: .25rem .75rem; align-items: center; margin-top: .15rem; }
        .proa-doc-placar { display: flex; flex-direction: column; align-items: flex-end; gap: .25rem; }
        .proa-doc-lista { width: 100%; border-collapse: collapse; font-size: .82rem; }
        .proa-doc-lista td { padding: .5rem 1rem; border-top: 1px solid rgb(243 244 246); vertical-align: top; }
        .dark .proa-doc-lista td { border-color: rgb(255 255 255 / .06); }
        .proa-doc-lista tr:first-child td { border-top: 0; }
        .proa-doc-icone { width: 1.6rem; padding-right: 0 !important; }
        .proa-doc-icone svg { width: 1.15rem; height: 1.15rem; }
        .proa-doc-cor-success { color: rgb(var(--success-600)); }
        .proa-doc-cor-warning { color: rgb(var(--warning-600)); }
        .proa-doc-cor-danger { color: rgb(var(--danger-600)); }
        .proa-doc-cor-gray { color: rgb(var(--gray-400)); }
        .proa-doc-descricao { color: rgb(var(--gray-800)); line-height: 1.35; }
        .dark .proa-doc-descricao { color: rgb(var(--gray-200)); }
        .proa-doc-detalhe { font-size: .75rem; color: rgb(var(--gray-500)); margin-top: .15rem; }
        .proa-doc-detalhe--alerta { color: rgb(var(--warning-600)); }
        .proa-doc-acoes { white-space: nowrap; text-align: right; }
        .proa-doc-acoes > * + * { margin-left: .75rem; }
        .proa-doc-tag { display: inline-block; font-size: .68rem; padding: 0 .4rem; border-radius: 999px; margin-left: .3rem;
            background: rgb(var(--gray-100)); color: rgb(var(--gray-600)); vertical-align: middle; }
        .dark .proa-doc-tag { background: rgb(255 255 255 / .08); color: rgb(var(--gray-300)); }
        .proa-doc-aviso { padding: .75rem 1rem; font-size: .85rem; color: rgb(var(--warning-700)); }
    </style>

    <div class="flex flex-col gap-y-6">
        {{-- Comprovante do agendamento (SISAP) --}}
        <div class="proa-doc-servico">
            <div class="proa-doc-cabecalho" style="border-bottom: 0">
                <div>
                    <div class="proa-doc-nome">Comprovante de agendamento</div>
                    <div class="proa-doc-sub">
                        @if ($agendamento->numero)
                            <span>Nº {{ $agendamento->numero }}</span><span>Chave {{ $agendamento->chave }}</span>
                        @endif
                        @if ($comprovante)
                            <span class="proa-doc-cor-success">✓ {{ $comprovante->nome_original ?: 'Anexado' }} · {{ $comprovante->created_at->format('d/m/Y H:i') }}</span>
                        @else
                            <span class="proa-doc-cor-danger">✗ Ainda não anexado (baixe o PDF no SISAP)</span>
                        @endif
                    </div>
                </div>
                <div class="proa-doc-acoes">
                    @if ($comprovante)
                        <x-filament::link :href="$comprovante->url()" target="_blank" size="sm" icon="heroicon-m-arrow-top-right-on-square">Abrir</x-filament::link>
                    @endif
                    {{ ($this->anexarAction)(['dono' => 'agendamento', 'id' => $agendamento->id, 'tipo' => TipoDocumento::ComprovanteAgendamento->value]) }}
                </div>
            </div>
        </div>

        @forelse ($servicos as $conferido)
            @php
                $servico = $conferido->servico;
                $obrigatorios = $conferido->obrigatorios()->count();
                $resolvidos = $conferido->resolvidos();
                $pendentes = $conferido->pendentes();
            @endphp

            <div class="proa-doc-servico">
                <div class="proa-doc-cabecalho">
                    <div>
                        <div class="proa-doc-nome">
                            {{ $servico->cliente?->nome ?? $servico->cliente_nome ?? 'Interessado' }}
                            <span style="font-weight: 400; color: rgb(var(--gray-500))">· {{ SolicitacaoAgendamento::formatarDocumento($servico->cliente_documento) }}</span>
                        </div>
                        <div class="proa-doc-sub">
                            <span>{{ $servico->servico?->sigla ?? 'Serviço' }}</span>
                            <span>GRU {{ $servico->gru }}</span>
                        </div>
                        <div class="proa-doc-sub">
                            @if (!$servico->cliente)
                                <span class="proa-doc-cor-danger">Cliente sem cadastro no PROA</span>
                                <x-filament::link :href="\App\Filament\Resources\ClienteResource::getUrl('create')" target="_blank" size="sm" icon="heroicon-m-user-plus">Cadastrar cliente</x-filament::link>
                            @else
                                <x-filament::link :href="Tela::urlCadastro($servico->cliente)" target="_blank" size="sm" icon="heroicon-m-user">Cadastro do cliente</x-filament::link>

                                @if ($servico->embarcacao)
                                    <span>Embarcação: {{ $servico->embarcacao->nome_embarcacao ?: 'sem nome' }}{{ $servico->embarcacao->num_inscricao ? ' · ' . $servico->embarcacao->num_inscricao : '' }}</span>
                                    <x-filament::link :href="Tela::urlCadastro($servico->embarcacao)" target="_blank" size="sm" icon="heroicon-m-arrow-top-right-on-square">Abrir</x-filament::link>
                                    {{ ($this->vincularEmbarcacaoAction)(['servico' => $servico->id, 'trocar' => true]) }}
                                @elseif ($servico->cliente->embarcacoes->isNotEmpty())
                                    <span class="proa-doc-cor-warning">Embarcação não vinculada</span>
                                    {{ ($this->vincularEmbarcacaoAction)(['servico' => $servico->id]) }}
                                @else
                                    <span class="proa-doc-cor-warning">Cliente sem embarcação cadastrada</span>
                                    <x-filament::link :href="\App\Filament\Resources\EmbarcacaoResource::getUrl('create')" target="_blank" size="sm" icon="heroicon-m-plus">Cadastrar embarcação</x-filament::link>
                                @endif
                            @endif
                        </div>
                    </div>

                    @unless ($conferido->semListaDeDocumentos())
                        <div class="proa-doc-placar">
                            <x-filament::badge :color="$pendentes ? 'danger' : 'success'">{{ $resolvidos }}/{{ $obrigatorios }} obrigatórios no sistema</x-filament::badge>
                            @if ($pendentes)
                                <span class="proa-doc-detalhe">{{ $pendentes }} pendente(s)</span>
                            @endif
                        </div>
                    @endunless
                </div>

                @if ($conferido->semListaDeDocumentos())
                    <div class="proa-doc-aviso">
                        A documentação deste serviço ainda não foi cadastrada.
                        <x-filament::link :href="\App\Filament\Resources\SisapServicoResource::getUrl('edit', ['record' => $servico->sisap_servico_id])" target="_blank" size="sm">Cadastrar em Serviços do SISAP</x-filament::link>
                    </div>
                @else
                    <table class="proa-doc-lista">
                        @foreach ($conferido->itens as $item)
                            @php
                                $s = $item->situacao;
                                $argsDono = Tela::argumentosDono($item->donoParaAnexar);
                                // Formulário já gerado para este item: o próprio (gerado), o que substitui ou o que se assina.
                                $jaGerado = match (true) {
                                    $item->exigido->origem === \App\Documentos\OrigemDocumento::Gerado => $item->documento,
                                    $s === Situacao::Substituido => $item->documento,
                                    default => $item->formularioGerado,
                                };
                                $podeGerar = $item->formulario && !$item->formularioImpedido && (!$s->resolvido() || $jaGerado);
                            @endphp
                            <tr>
                                <td class="proa-doc-icone proa-doc-cor-{{ $s->cor() }}" title="{{ $s->rotulo() }}">
                                    <x-filament::icon :icon="$s->icone()" />
                                </td>
                                <td>
                                    <div class="proa-doc-descricao">
                                        {{ $item->exigido->descricao }}
                                        @unless ($item->exigido->obrigatorio)<span class="proa-doc-tag">se aplicável</span>@endunless
                                        @if ($s === Situacao::Entrega)<span class="proa-doc-tag">entregar em mãos</span>@endif
                                    </div>
                                    <div @class(['proa-doc-detalhe', 'proa-doc-detalhe--alerta' => $s->pendente()])>
                                        {{ $item->exigido->origem->rotulo() }}{{ $item->observacao ? ' · ' . $item->observacao : '' }}
                                    </div>
                                </td>
                                <td class="proa-doc-acoes">
                                    @if ($item->documento)
                                        <x-filament::link :href="$item->documento->url()" target="_blank" size="sm" icon="heroicon-m-arrow-top-right-on-square">Abrir</x-filament::link>
                                    @endif
                                    @if ($item->formularioGerado)
                                        <x-filament::link :href="$item->formularioGerado->url()" target="_blank" size="sm" color="gray" icon="heroicon-m-document-text">Formulário</x-filament::link>
                                    @endif
                                    @if ($podeGerar)
                                        {{ ($this->gerarAction)(['servico' => $servico->id, 'formulario' => $item->formulario, 'novamente' => (bool) $jaGerado]) }}
                                    @endif
                                    @if ($argsDono && $item->tipoParaAnexar && $s !== Situacao::Ok)
                                        {{ ($this->anexarAction)($argsDono + ['tipo' => $item->tipoParaAnexar->value]) }}
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </table>
                @endif
            </div>
        @empty
            <x-filament::section>
                <p class="text-sm text-gray-500 dark:text-gray-400">Nenhum serviço neste agendamento.</p>
            </x-filament::section>
        @endforelse
    </div>

</x-filament-panels::page>
