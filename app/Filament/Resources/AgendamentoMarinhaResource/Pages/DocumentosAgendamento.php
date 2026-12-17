<?php

namespace App\Filament\Resources\AgendamentoMarinhaResource\Pages;

use App\Documentos\Conferencia\ConferenciaDoAgendamento;
use App\Documentos\FormulariosNormam;
use App\Documentos\GeradorDeFormulario;
use App\Documentos\TipoDocumento;
use App\Filament\Documentos\FormularioDocumento;
use App\Filament\Resources\AgendamentoMarinhaResource;
use App\Filament\Resources\ClienteResource;
use App\Filament\Resources\EmbarcacaoResource;
use App\Filament\Resources\PrestadorResource;
use App\Models\AgendamentoMarinha;
use App\Models\Embarcacao;
use App\Models\SolicitacaoAgendamento;
use App\Support\AcessoAgendamento;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Actions\Action as NotificationAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * Conferência da documentação de um agendamento: para cada interessado/serviço, o que o sistema já tem
 * (cadastros, anexos do serviço, formulários gerados), o que está vencido e o que falta.
 */
class DocumentosAgendamento extends Page
{
    protected static string $resource = AgendamentoMarinhaResource::class;

    protected static string $view = 'filament.resources.agendamento-marinha.documentos';

    public int $agendamentoId = 0;

    public static function canAccess(array $parameters = []): bool
    {
        return AcessoAgendamento::permitido();
    }

    public function mount(int|string $agendamento): void
    {
        abort_unless(static::canAccess(), 403);

        $this->agendamentoId = AgendamentoMarinha::findOrFail($agendamento)->id;
    }

    public function getAgendamentoProperty(): AgendamentoMarinha
    {
        return ConferenciaDoAgendamento::carregar(AgendamentoMarinha::findOrFail($this->agendamentoId));
    }

    /** @return Collection<int, \App\Documentos\Conferencia\ServicoConferido> */
    public function getServicosProperty(): Collection
    {
        return ConferenciaDoAgendamento::servicos($this->agendamento);
    }

    public function getTitle(): string
    {
        $a = AgendamentoMarinha::with('prestador')->find($this->agendamentoId);

        return "Documentos do {$a->ordem}º agendamento" . ($a->numero ? " · nº {$a->numero}" : '');
    }

    public function getSubheading(): ?string
    {
        $a = AgendamentoMarinha::with(['prestador', 'capitania'])->find($this->agendamentoId);

        return collect([
            $a->capitania?->sigla,
            $a->prestador?->nome,
            $a->data_hora ? 'Atendimento em ' . $a->data_hora->format('d/m/Y \à\s H:i') : 'Ainda não marcado no SISAP: validade conferida para hoje',
        ])->filter()->implode(' · ');
    }

    public function getBreadcrumbs(): array
    {
        $a = AgendamentoMarinha::with(['prestador', 'capitania'])->find($this->agendamentoId);

        return [
            AgendamentoMarinhaResource::getUrl() => 'Agendamentos Marinha',
            AgendamentoMarinhaResource::getUrl('mes', ['competencia' => $a->competencia->format('Y-m')]) => $a->competencia->format('m/Y'),
            AgendamentoMarinhaResource::urlCadastro($a->capitania_id, $a->competencia, $a->prestador_id) => collect([$a->prestador?->nome, $a->capitania?->sigla])->filter()->implode(' · '),
            'Documentos',
        ];
    }

    protected function getHeaderActions(): array
    {
        $a = AgendamentoMarinha::find($this->agendamentoId);

        $impressao = fn(array $query) => route('agendamentos.impressao', ['agendamento' => $a->id] + $query);

        return [
            Actions\ActionGroup::make([
                Actions\Action::make('imprimirPasta')
                    ->label('Pasta completa')
                    ->icon('heroicon-o-folder')
                    ->url($impressao([]), shouldOpenInNewTab: true),
                Actions\Action::make('imprimirChecklist')
                    ->label('Só as folhas de conferência')
                    ->icon('heroicon-o-clipboard-document-check')
                    ->url($impressao(['somente' => 'checklist']), shouldOpenInNewTab: true),
                Actions\Action::make('imprimirSemChecklist')
                    ->label('Só os documentos')
                    ->icon('heroicon-o-document-duplicate')
                    ->url($impressao(['checklist' => 0]), shouldOpenInNewTab: true),
            ])
                ->label('Imprimir')
                ->icon('heroicon-o-printer')
                ->button()
                ->color('primary'),

            Actions\Action::make('voltar')
                ->label('Voltar aos agendamentos')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->url(AgendamentoMarinhaResource::urlCadastro($a->capitania_id, $a->competencia, $a->prestador_id)),
        ];
    }

    // ---- Ações (abertas pelos botões da conferência, com argumentos) ----

    /** Anexa um documento no cadastro certo (cliente, embarcação, procurador, serviço ou agendamento). */
    public function anexarAction(): Actions\Action
    {
        return Actions\Action::make('anexar')
            ->label('Anexar')
            ->icon('heroicon-m-paper-clip')
            ->link()
            ->size('sm')
            ->modalHeading(fn(array $arguments) => 'Anexar: ' . (TipoDocumento::tryFrom($arguments['tipo'] ?? '')?->rotulo() ?? 'documento'))
            ->modalDescription(fn(array $arguments) => ($dono = $this->dono($arguments)) ? 'Fica no ' . $this->rotuloDono($dono) . '.' : null)
            ->form(fn(array $arguments) => ($dono = $this->dono($arguments))
                ? FormularioDocumento::campos($dono, TipoDocumento::tryFrom($arguments['tipo'] ?? ''))
                : [])
            ->modalSubmitActionLabel('Anexar')
            ->action(function (array $data, array $arguments) {
                $dono = $this->dono($arguments);
                $tipo = TipoDocumento::tryFrom($arguments['tipo'] ?? '');

                if (!$dono || !$tipo) {
                    Notification::make()->title('Não foi possível anexar: atualize a página.')->danger()->send();

                    return;
                }

                $dono->documentos()->create(['tipo' => $tipo] + collect($data)->except('tipo')->all());

                if ($tipo === TipoDocumento::ComprovanteAgendamento && $dono instanceof AgendamentoMarinha) {
                    $this->conferirComprovante($dono);

                    return;
                }

                Notification::make()->title('Documento anexado.')->success()->send();
            });
    }

    /** Gera o formulário da NORMAM e guarda o PDF no serviço. */
    public function gerarAction(): Actions\Action
    {
        return Actions\Action::make('gerar')
            ->label(fn(array $arguments) => ($arguments['novamente'] ?? false) ? 'Gerar de novo' : 'Gerar')
            ->icon('heroicon-m-document-plus')
            ->link()
            ->size('sm')
            ->color('info')
            ->modalHeading(fn(array $arguments) => FormulariosNormam::titulo($arguments['formulario'] ?? null) ?? 'Formulário')
            ->modalDescription('O PDF preenchido fica guardado no serviço e entra na impressão do agendamento.')
            ->form(fn(array $arguments) => FormulariosNormam::existe($arguments['formulario'] ?? null)
                ? (new $arguments['formulario']())->getFormSchema()
                : [])
            ->modalSubmitActionLabel('Gerar e guardar')
            ->action(function (array $data, array $arguments) {
                $servico = $this->servico($arguments['servico'] ?? null);
                $formulario = $arguments['formulario'] ?? null;

                if (!$servico || !FormulariosNormam::existe($formulario)) {
                    Notification::make()->title('Não foi possível gerar: atualize a página.')->danger()->send();

                    return;
                }

                try {
                    $documento = GeradorDeFormulario::gerarNoServico($servico, $formulario, $data);
                } catch (Throwable $e) {
                    report($e);
                    Notification::make()->title('Formulário não gerado')->body($e->getMessage())->danger()->persistent()->send();

                    return;
                }

                Notification::make()
                    ->title($documento->rotulo() . ' gerado.')
                    ->success()
                    ->actions([NotificationAction::make('abrir')->label('Abrir')->url($documento->url(), shouldOpenInNewTab: true)])
                    ->send();
            });
    }

    public function vincularEmbarcacaoAction(): Actions\Action
    {
        return Actions\Action::make('vincularEmbarcacao')
            ->label(fn(array $arguments) => ($arguments['trocar'] ?? false) ? 'Trocar' : 'Vincular embarcação')
            ->icon('heroicon-m-link')
            ->link()
            ->size('sm')
            ->modalHeading('Embarcação do serviço')
            ->modalDescription('Os documentos e formulários da embarcação passam a valer para este serviço.')
            ->fillForm(fn(array $arguments) => ['embarcacao_id' => $this->servico($arguments['servico'] ?? null)?->embarcacao_id])
            ->form(fn(array $arguments) => [
                Forms\Components\Select::make('embarcacao_id')
                    ->label('Embarcação')
                    ->options(fn() => Embarcacao::where('cliente_id', $this->servico($arguments['servico'] ?? null)?->cliente_id ?? 0)
                        ->get()
                        ->mapWithKeys(fn(Embarcacao $e) => [$e->id => collect([$e->nome_embarcacao ?: 'Sem nome', $e->num_inscricao, $e->tipo_embarcacao])->filter()->implode(' · ')]))
                    ->native(false)
                    ->required(),
            ])
            ->action(function (array $data, array $arguments) {
                $servico = $this->servico($arguments['servico'] ?? null);
                $embarcacao = Embarcacao::where('cliente_id', $servico?->cliente_id ?? 0)->find($data['embarcacao_id'] ?? null);

                if (!$servico || !$embarcacao) {
                    Notification::make()->title('Embarcação não encontrada para este cliente.')->danger()->send();

                    return;
                }

                // Direto no banco: o serviço pode estar num agendamento já marcado (que não se edita pelo cadastro do mês).
                $servico->forceFill(['embarcacao_id' => $embarcacao->id])->saveQuietly();

                Notification::make()->title('Embarcação vinculada.')->success()->send();
            });
    }

    // ---- Apoio ----

    /**
     * Lê o comprovante recém-anexado: completa número, chave e data do agendamento que estiverem em branco
     * e avisa quem ficou de fora (no PROA e não no comprovante, ou o contrário).
     */
    private function conferirComprovante(AgendamentoMarinha $agendamento): void
    {
        $agendamento = ConferenciaDoAgendamento::carregar($agendamento->fresh());
        $lido = ConferenciaDoAgendamento::comprovanteLido($agendamento);

        if (!$lido) {
            Notification::make()
                ->title('Comprovante anexado, mas não consegui ler o PDF.')
                ->body('Anexe o PDF baixado do SISAP (não escaneado) para o PROA conferir os clientes agendados.')
                ->warning()->persistent()->send();

            return;
        }

        $preencher = array_filter([
            'numero' => $agendamento->numero ? null : $lido->numero,
            'chave' => $agendamento->chave ? null : $lido->chave,
            'data_hora' => $agendamento->data_hora ? null : $lido->dataHora,
        ]);
        if ($preencher) {
            // Direto no banco: o agendamento pode já estar marcado (não se edita pelo cadastro do mês).
            $agendamento->forceFill($preencher)->saveQuietly();
        }

        $diferencas = collect([
            $agendamento->numero && $lido->numero && $agendamento->numero !== $lido->numero ? "Número no PROA {$agendamento->numero}, no comprovante {$lido->numero}." : null,
            $agendamento->data_hora && $lido->dataHora && !$agendamento->data_hora->equalTo($lido->dataHora)
                ? 'Atendimento no PROA ' . $agendamento->data_hora->format('d/m/Y H:i') . ', no comprovante ' . $lido->dataHora->format('d/m/Y H:i') . '.' : null,
        ]);

        $servicos = ConferenciaDoAgendamento::servicos($agendamento);
        $fora = $servicos->filter(fn($s) => $s->foraDoComprovante());
        $diferentes = $servicos->filter(fn($s) => $s->servicoDiferenteNoComprovante() !== null);
        $semCadastro = ConferenciaDoAgendamento::interessadosForaDoSistema($agendamento);

        $avisos = $diferencas
            ->merge($fora->map(fn($s) => 'Não agendado: ' . ($s->servico->cliente?->nome ?? $s->servico->cliente_nome) . ' (' . SolicitacaoAgendamento::formatarDocumento($s->servico->cliente_documento) . ').'))
            ->merge($diferentes->map(fn($s) => 'Serviço diferente no comprovante: ' . ($s->servico->cliente?->nome ?? $s->servico->cliente_nome) . '.'))
            ->merge(collect($semCadastro)->map(fn($i) => "No comprovante e não neste agendamento do PROA: {$i->nome}."))
            ->filter();

        if ($avisos->isEmpty()) {
            Notification::make()
                ->title('Comprovante conferido: ' . count($lido->interessados) . ' cliente(s) agendado(s), todos batem com o PROA.')
                ->body($preencher ? 'Número, chave e data do atendimento preenchidos pelo comprovante.' : null)
                ->success()->send();

            return;
        }

        Notification::make()
            ->title('Comprovante anexado: confira as diferenças')
            ->body(new HtmlString($avisos->map(fn($a) => e($a))->implode('<br>')
                . ($fora->isNotEmpty() ? '<br><strong>Quem não foi agendado fica fora da pasta de impressão.</strong>' : '')))
            ->danger()->persistent()->send();
    }

    /** O serviço, se for deste agendamento. */
    private function servico(mixed $id): ?SolicitacaoAgendamento
    {
        return SolicitacaoAgendamento::where('agendamento_marinha_id', $this->agendamentoId)->find($id);
    }

    /**
     * O cadastro onde anexar, só entre os ligados a este agendamento (cliente/embarcação de um serviço dele,
     * o procurador, o próprio serviço ou o agendamento).
     */
    private function dono(array $arguments): ?Model
    {
        $id = (int) ($arguments['id'] ?? 0);
        $servicos = SolicitacaoAgendamento::where('agendamento_marinha_id', $this->agendamentoId)->get();
        $agendamento = AgendamentoMarinha::find($this->agendamentoId);

        return match ($arguments['dono'] ?? null) {
            'cliente' => $servicos->firstWhere('cliente_id', $id)?->cliente,
            'embarcacao' => $servicos->firstWhere('embarcacao_id', $id)?->embarcacao,
            'procurador' => $agendamento->prestador_id === $id ? $agendamento->prestador : null,
            'servico' => $servicos->find($id),
            'agendamento' => $agendamento->id === $id ? $agendamento : null,
            default => null,
        };
    }

    private function rotuloDono(Model $dono): string
    {
        return match (true) {
            $dono instanceof \App\Models\Cliente => "cadastro do cliente {$dono->nome}",
            $dono instanceof Embarcacao => 'cadastro da embarcação ' . ($dono->nome_embarcacao ?: '#' . $dono->id),
            $dono instanceof \App\Models\Prestador => "cadastro do procurador {$dono->nome}",
            $dono instanceof SolicitacaoAgendamento => 'serviço deste agendamento',
            default => 'agendamento',
        };
    }

    /** Argumentos do botão Anexar para o dono de um item. */
    public static function argumentosDono(?Model $dono): ?array
    {
        $chave = match (true) {
            $dono instanceof \App\Models\Cliente => 'cliente',
            $dono instanceof Embarcacao => 'embarcacao',
            $dono instanceof \App\Models\Prestador => 'procurador',
            $dono instanceof SolicitacaoAgendamento => 'servico',
            $dono instanceof AgendamentoMarinha => 'agendamento',
            default => null,
        };

        return $chave ? ['dono' => $chave, 'id' => $dono->getKey()] : null;
    }

    public static function urlCadastro(?Model $dono): ?string
    {
        return match (true) {
            $dono instanceof \App\Models\Cliente => ClienteResource::getUrl('edit', ['record' => $dono]),
            $dono instanceof Embarcacao => EmbarcacaoResource::getUrl('edit', ['record' => $dono]),
            $dono instanceof \App\Models\Prestador => PrestadorResource::getUrl('edit', ['record' => $dono]),
            default => null,
        };
    }
}
