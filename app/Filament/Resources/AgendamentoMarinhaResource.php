<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AgendamentoMarinhaResource\Pages;
use App\Models\AgendamentoMarinha;
use App\Models\Capitania;
use App\Models\Cliente;
use App\Models\Prestador;
use App\Models\SisapServico;
use App\Models\SolicitacaoAgendamento;
use App\Services\Agendamento\CadastroDoMes;
use App\Services\Agendamento\RegistraResultadoAgendamento;
use App\Support\AcessoAgendamento;
use Carbon\Carbon;
use Closure;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Enums\IconPosition;
use Filament\Support\RawJs;
use Filament\Tables;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;

/**
 * Agendamento na Marinha:
 * 1) calendário do ano (Pages\ListMesesAgendamento), com os dias que têm agendamento marcado;
 * 2) o mês aberto (Pages\VerMesAgendamento): um balão por capitania + procurador; a lista de clientes do mês
 *    fica em Pages\ClientesDoMesAgendamento;
 * 3) o balão (Pages\CadastroAgendamentos), onde se preenchem os agendamentos e clientes.
 */
class AgendamentoMarinhaResource extends Resource
{
    protected static ?string $model = SolicitacaoAgendamento::class;

    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';
    protected static ?string $navigationLabel = 'Agendamentos Marinha';
    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'agendamentos-marinha';
    protected static ?string $modelLabel = 'serviço para agendar';
    protected static ?string $pluralModelLabel = 'Agendamentos Marinha';
    protected static bool $hasTitleCaseModelLabel = false;

    public static function canAccess(): bool
    {
        return AcessoAgendamento::permitido();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return AcessoAgendamento::permitido();
    }

    /** Inclusão e alteração de clientes acontecem só no cadastro da capitania/mês. */
    public static function form(Form $form): Form
    {
        return $form->schema([]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn(Builder $query) => $query->with(['agendamento', 'prestador', 'capitania', 'servico']))
            // Ag. 1 antes do Ag. 2 dentro de cada procurador.
            ->defaultSort('agendamento_marinha_id')
            // Hierarquia: mês (a página) → capitania + procurador (o grupo) → serviços.
            ->defaultGroup(
                Group::make('capitania_id')
                    ->titlePrefixedWithLabel(false)
                    ->getKeyFromRecordUsing(fn(SolicitacaoAgendamento $record) => "{$record->capitania_id}-{$record->prestador_id}")
                    ->orderQueryUsing(fn(Builder $query, string $direction) => $query
                        ->orderBy('capitania_id', $direction)
                        ->orderBy('prestador_id', $direction))
                    ->scopeQueryByKeyUsing(function (Builder $query, string $chave) {
                        [$capitaniaId, $prestadorId] = array_pad(explode('-', $chave, 2), 2, null);

                        return $query->where('capitania_id', $capitaniaId)->where('prestador_id', $prestadorId);
                    })
                    ->getTitleFromRecordUsing(fn(SolicitacaoAgendamento $record) => static::tituloProcurador($record))
                    ->getDescriptionFromRecordUsing(fn(SolicitacaoAgendamento $record) => static::resumoProcurador($record))
                    ->collapsible()
            )
            ->groupingSettingsHidden()
            // Clique na linha não abre nada: o clique em CPF/CNPJ e GRU é para copiar.
            ->recordAction(null)
            ->recordUrl(null)
            ->paginated(false)
            ->columns([
                Tables\Columns\TextColumn::make('agendamento.ordem')
                    ->label('Agendamento')
                    ->formatStateUsing(fn($state) => AgendamentoMarinha::etiquetaDaOrdem((int) $state))
                    ->html(),

                Tables\Columns\TextColumn::make('cliente_nome')
                    ->label('Cliente')
                    ->placeholder('—')
                    ->description(fn(SolicitacaoAgendamento $record) => static::avisoClienteEmOutroAgendamento($record))
                    ->searchable(query: function (Builder $query, string $search) {
                        $digitos = SolicitacaoAgendamento::somenteDigitos($search);

                        $query->where(fn(Builder $q) => $q
                            ->where('cliente_nome', 'ilike', "%{$search}%")
                            ->when($digitos !== '', fn(Builder $q) => $q
                                ->orWhere('cliente_documento', 'like', "%{$digitos}%")
                                ->orWhere('gru', 'like', "%{$digitos}%")));
                    }),

                Tables\Columns\TextColumn::make('cliente_documento')
                    ->label('CPF/CNPJ')
                    ->formatStateUsing(fn(string $state) => SolicitacaoAgendamento::formatarDocumento($state))
                    ->copyable()
                    ->copyableState(fn(SolicitacaoAgendamento $record) => $record->cliente_documento)
                    ->copyMessage('Documento copiado')
                    ->icon('heroicon-m-document-duplicate')
                    ->iconPosition(IconPosition::After)
                    ->fontFamily('mono'),

                Tables\Columns\TextColumn::make('gru')
                    ->label('GRU')
                    ->description(fn(SolicitacaoAgendamento $record) => static::avisoGruReaproveitada($record))
                    ->copyable()
                    ->copyMessage('GRU copiada')
                    ->icon('heroicon-m-document-duplicate')
                    ->iconPosition(IconPosition::After)
                    ->fontFamily('mono'),

                Tables\Columns\TextColumn::make('servico.sigla')
                    ->label('Serviço')
                    ->badge()
                    ->tooltip(fn(SolicitacaoAgendamento $record) => $record->servico?->descricao_sisap),

                // O descarte é do cliente (o SISAP recusou); os demais status são do agendamento.
                Tables\Columns\TextColumn::make('agendamento.status')
                    ->label('Status')
                    ->badge()
                    ->state(fn(SolicitacaoAgendamento $record) => $record->descartada() ? 'descartado' : $record->agendamento?->status)
                    ->formatStateUsing(fn(string $state) => $state === 'descartado' ? 'Descartado' : (AgendamentoMarinha::statuses()[$state] ?? $state))
                    ->color(fn(string $state) => $state === 'descartado' ? 'danger' : (AgendamentoMarinha::coresStatus()[$state] ?? 'gray'))
                    ->description(fn(SolicitacaoAgendamento $record) => $record->descartada()
                        ? $record->motivo_descarte . ' Corrija no cadastro (GRU, CPF/CNPJ ou serviço) para enviar de novo, ou exclua o cliente.'
                        : static::detalheAgendamento($record->agendamento)),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('capitania_id')
                    ->label('Capitania')
                    ->relationship('capitania', 'sigla'),

                Tables\Filters\SelectFilter::make('prestador_id')
                    ->label('Procurador')
                    ->relationship('prestador', 'nome', fn(Builder $query) => $query->where('is_procurador', true)),

                // Clientes que ainda não foram para o SISAP: agendamento aguardando ou que falhou, e descartados.
                Tables\Filters\Filter::make('nao_realizados')
                    ->label('Só os não agendados')
                    ->toggle()
                    ->query(fn(Builder $query) => $query->where(fn(Builder $q) => $q
                        ->whereNotNull('descartada_em')
                        ->orWhereHas('agendamento', fn(Builder $a) => $a->whereIn('status', [
                            AgendamentoMarinha::STATUS_PENDENTE, AgendamentoMarinha::STATUS_FALHOU,
                        ])))),

                Tables\Filters\SelectFilter::make('status')
                    ->label('Status')
                    ->options(AgendamentoMarinha::statuses())
                    ->query(fn(Builder $query, array $data) => $query->when(
                        $data['value'] ?? null,
                        fn(Builder $q, string $valor) => $q->whereHas('agendamento', fn(Builder $a) => $a->where('status', $valor)),
                    )),
            ])
            ->actions([
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('editarCadastro')
                        ->label('Editar')
                        ->icon('heroicon-o-pencil-square')
                        ->url(fn(SolicitacaoAgendamento $record) => static::urlCadastro($record->capitania_id, $record->competencia, $record->prestador_id)),

                    Tables\Actions\Action::make('registrarResultado')
                        ->label('Registrar agendamento')
                        ->icon('heroicon-o-clipboard-document-check')
                        ->color('success')
                        ->modalDescription(fn(SolicitacaoAgendamento $record) => "Vale para todos os clientes do {$record->agendamento?->ordem}º agendamento de {$record->prestador?->nome}.")
                        ->visible(fn(SolicitacaoAgendamento $record) => in_array($record->agendamento?->status, [
                            AgendamentoMarinha::STATUS_PENDENTE, AgendamentoMarinha::STATUS_FALHOU,
                        ]))
                        ->form([
                            Forms\Components\DateTimePicker::make('data_hora')
                                ->label('Data e hora')
                                ->seconds(false)
                                ->required(),
                            Forms\Components\TextInput::make('numero')
                                ->label('Nº do agendamento')
                                ->placeholder('483-000836/2026')
                                ->required(),
                            Forms\Components\TextInput::make('chave')
                                ->label('Chave de confirmação')
                                ->required(),
                        ])
                        ->action(fn(SolicitacaoAgendamento $record, array $data) => RegistraResultadoAgendamento::registrar(
                            $record->agendamento,
                            numero: $data['numero'],
                            chave: $data['chave'],
                            dataHora: Carbon::parse($data['data_hora']),
                        )),

                    // Só este cliente. O agendamento inteiro se exclui pelo botão no cabeçalho do procurador.
                    Tables\Actions\Action::make('excluirCliente')
                        ->label('Excluir cliente')
                        ->icon('heroicon-o-trash')
                        ->color('danger')
                        ->visible(fn(SolicitacaoAgendamento $record) => $record->editavel())
                        ->requiresConfirmation()
                        ->modalHeading(fn(SolicitacaoAgendamento $record) => 'Excluir ' . ($record->cliente_nome ?: SolicitacaoAgendamento::formatarDocumento($record->cliente_documento))
                            . " do {$record->agendamento?->ordem}º agendamento?")
                        ->modalDescription(function (SolicitacaoAgendamento $record) {
                            // Descartado de agendamento já marcado sai sozinho (CadastroDoMes::excluirCliente).
                            $ultimo = $record->agendamento?->status !== AgendamentoMarinha::STATUS_AGENDADO
                                && $record->agendamento?->solicitacoes()->whereKeyNot($record->id)->doesntExist();

                            return "O cliente é apagado do PROA e a GRU {$record->gru} pode ser usada de novo."
                                . ($ultimo ? " Ele é o único cliente: o {$record->agendamento?->ordem}º agendamento de {$record->prestador?->nome} também é excluído e a cota é liberada." : '');
                        })
                        ->modalSubmitActionLabel('Excluir')
                        ->action(function (SolicitacaoAgendamento $record) {
                            try {
                                $agendamentoExcluido = CadastroDoMes::excluirCliente($record);
                            } catch (\InvalidArgumentException $e) {
                                Notification::make()->title('Cliente não excluído')->body($e->getMessage())->danger()->send();

                                return;
                            }

                            Notification::make()
                                ->title($agendamentoExcluido ? 'Cliente excluído. O agendamento ficou vazio e também foi excluído.' : 'Cliente excluído.')
                                ->success()
                                ->send();
                        }),
                ]),
            ]);
    }

    /** O "balão" de um procurador numa capitania, no mês. */
    public static function urlCadastro(int $capitaniaId, mixed $competencia, int $prestadorId): string
    {
        return static::getUrl('cadastro', [
            'competencia' => Carbon::parse($competencia)->format('Y-m'),
            'capitania' => $capitaniaId,
            'procurador' => $prestadorId,
        ]);
    }

    // --- Campos dos clientes, usados no cadastro (Pages\CadastroAgendamentos) ---

    /**
     * O cadastro abre com todas as linhas de cliente: uma linha só é obrigatória quando começou a ser preenchida.
     */
    public static function linhaPreenchida(Get $get): bool
    {
        return filled($get('cliente_documento')) || filled($get('gru')) || filled($get('sisap_servico_id'));
    }

    public static function campoServico(): Forms\Components\Select
    {
        return Forms\Components\Select::make('sisap_servico_id')
            ->label('Serviço')
            ->options(fn() => SisapServico::ativos()->orderBy('sigla')->pluck('sigla', 'id'))
            ->searchable()
            ->required(fn(Get $get) => static::linhaPreenchida($get));
    }

    public static function campoDocumento(): Forms\Components\TextInput
    {
        return Forms\Components\TextInput::make('cliente_documento')
            ->label('CPF/CNPJ do cliente')
            // Máscara dinâmica: CNPJ quando há mais de 11 dígitos (conta só dígitos, para colar número sem pontuação)
            ->mask(RawJs::make(<<<'JS'
        $input.replace(/\D/g, '').length > 11 ? '99.999.999/9999-99' : '999.999.999-99'
    JS))
            ->stripCharacters(['.', '-', '/'])
            ->formatStateUsing(fn(?string $state) => $state ? SolicitacaoAgendamento::formatarDocumento($state) : null)
            // Documento completo e válido: o cursor pula para a GRU (proaPularParaGru, em cadastro.blade.php).
            ->extraInputAttributes(['x-on:input' => 'proaPularParaGru($event)'])
            ->required(fn(Get $get) => static::linhaPreenchida($get))
            ->rule(fn() => function (string $attribute, $value, Closure $fail) {
                if (!SolicitacaoAgendamento::documentoValido($value)) {
                    $fail(match (SolicitacaoAgendamento::tipoDocumento($value)) {
                        'CPF' => 'CPF inválido.',
                        'CNPJ' => 'CNPJ inválido.',
                        default => 'Informe um CPF (11 dígitos) ou CNPJ (14 dígitos).',
                    });
                }
            })
            ->live(onBlur: true)
            // O nome vem sempre do cadastro de clientes; sem cadastro, fica em branco.
            ->afterStateUpdated(fn(?string $state, Set $set) => $set('cliente_nome', static::nomeDoCliente($state)));
    }

    public static function nomeDoCliente(?string $documento): ?string
    {
        $digitos = SolicitacaoAgendamento::somenteDigitos($documento);

        if ($digitos === '') {
            return null;
        }

        // Alguns clientes antigos têm o CPF/CNPJ gravado com pontuação.
        return Cliente::query()
            ->where(fn(Builder $q) => $q
                ->where('cpfcnpj', $digitos)
                ->orWhereRaw("regexp_replace(cpfcnpj, '[^0-9]', '', 'g') = ?", [$digitos]))
            ->value('nome');
    }

    /** Só leitura: preenchido pelo CPF/CNPJ. Fora da ordem do Tab, para o Tab ir do documento à GRU. */
    public static function campoNome(): Forms\Components\TextInput
    {
        return Forms\Components\TextInput::make('cliente_nome')
            ->label('Nome do cliente')
            ->readOnly()
            ->placeholder('Sem cadastro de cliente')
            ->extraInputAttributes(['tabindex' => '-1'])
            ->maxLength(255);
    }

    public static function campoGru(): Forms\Components\TextInput
    {
        return Forms\Components\TextInput::make('gru')
            ->label('Número da GRU')
            ->mask('999999999999999999')
            ->extraInputAttributes(['data-campo' => 'gru'])
            ->required(fn(Get $get) => static::linhaPreenchida($get))
            ->length(18)
            ->validationMessages([
                'size' => 'A GRU deve ter 18 dígitos.',
            ]);
    }

    /**
     * Documento antes do nome: o mesmo procurador pode ter dois cadastros (CPF e CNPJ/MEI).
     * Ordenado pelo nome, para os dois ficarem lado a lado.
     */
    public static function opcoesProcuradores(): array
    {
        return Prestador::where('is_procurador', true)
            ->orderBy('nome')
            ->orderBy('cpfcnpj')
            ->get(['id', 'nome', 'cpfcnpj'])
            ->mapWithKeys(function (Prestador $p) {
                $digitos = SolicitacaoAgendamento::somenteDigitos($p->cpfcnpj);
                $documento = match (strlen($digitos)) {
                    11 => 'CPF ' . SolicitacaoAgendamento::formatarDocumento($digitos),
                    14 => 'CNPJ ' . SolicitacaoAgendamento::formatarDocumento($digitos),
                    default => null,
                };

                return [$p->id => $documento ? "{$documento} — {$p->nome}" : $p->nome];
            })
            ->all();
    }

    public static function opcoesCapitanias(): array
    {
        return Capitania::orderByDesc('padrao')->orderBy('nome')->pluck('nome', 'id')->all();
    }

    public static function opcoesCompetencia(?Carbon $atual = null): array
    {
        $opcoes = AgendamentoMarinha::competenciasDisponiveis();

        if ($atual) {
            $opcoes = [$atual->toDateString() => $atual->format('m/Y')] + $opcoes;
        }

        return $opcoes;
    }

    /**
     * Título do grupo em texto puro: o Filament o usa também como chave para recolher o grupo e como
     * rótulo do botão (atributos HTML), então não pode ter marcação. Na tela ele fica oculto
     * (CSS em AdminPanelProvider) e a versão formatada abre a descrição (resumoProcurador).
     */
    private static function tituloProcurador(SolicitacaoAgendamento $record): string
    {
        return ($record->prestador?->nome ?? 'Procurador') . ' · ' . ($record->capitania?->nome ?? 'Capitania');
    }

    /**
     * "PROCURADOR · CAPITANIA POR EXTENSO" (capitania em vermelho) e, abaixo, um resumo de cada agendamento
     * dele no mês, com o botão que exclui o agendamento inteiro (ação excluirAgendamento da página do mês),
     * exceto nos já marcados no SISAP.
     */
    private static function resumoProcurador(SolicitacaoAgendamento $record): HtmlString
    {
        $agendamentos = AgendamentoMarinha::withCount(['solicitacoes' => fn(Builder $q) => $q->whereNull('descartada_em')])
            ->with('capitania')
            ->where('prestador_id', $record->prestador_id)
            ->where('capitania_id', $record->capitania_id)
            ->whereDate('competencia', $record->competencia->toDateString())
            ->where('status', '!=', AgendamentoMarinha::STATUS_CANCELADO)
            ->orderBy('ordem')
            ->get();

        $resumo = $agendamentos
            ->values()
            ->map(fn(AgendamentoMarinha $a, int $i) => AgendamentoMarinha::etiquetaDaOrdem($i + 1)
                . e(" {$a->solicitacoes_count}/{$a->vagasTotais()} · " . (AgendamentoMarinha::statuses()[$a->status] ?? $a->status))
                // Marcado no SISAP não se exclui: sem o botão.
                . ($a->status === AgendamentoMarinha::STATUS_AGENDADO ? '' : ' ' . static::botaoExcluirAgendamento($a, $i + 1)))
            ->implode('  |  ');

        $preferencia = $agendamentos->first()?->rotuloPreferencia();

        $titulo = '<span class="proa-grupo-titulo text-gray-950 dark:text-white font-medium">' . e($record->prestador?->nome ?? 'Procurador') . '</span>'
            . ' · <span class="text-danger-600 dark:text-danger-400 font-medium">' . e($record->capitania?->nome ?? 'Capitania') . '</span><br>';

        return new HtmlString($titulo . ($preferencia ? "{$resumo}  —  " . e($preferencia) : $resumo));
    }

    private static function botaoExcluirAgendamento(AgendamentoMarinha $agendamento, int $posicao): string
    {
        // .stop: o clique no botão não recolhe o grupo.
        return Blade::render(
            '<x-filament::link tag="button" color="danger" size="sm" icon="heroicon-m-trash" x-on:click.stop="null" wire:click="mountAction(\'excluirAgendamento\', { agendamento: {{ $id }} })">Excluir {{ $posicao }}º</x-filament::link>',
            ['id' => $agendamento->id, 'posicao' => $posicao],
        );
    }

    /** @var array<string, array> clientes em mais de um agendamento, por capitania + mês da grade */
    private static array $clientesRepetidos = [];

    /** "Também no 2º de FULANO (12/11 14:30)", em laranja, quando o cliente está em outro agendamento da capitania no mês. */
    private static function avisoClienteEmOutroAgendamento(SolicitacaoAgendamento $record): ?HtmlString
    {
        if ($record->descartada()) {
            return null;
        }

        $chave = $record->capitania_id . '-' . $record->competencia->format('Y-m');
        static::$clientesRepetidos[$chave] ??= SolicitacaoAgendamento::clientesEmVariosAgendamentos($record->capitania_id, $record->competencia);

        $outros = collect(static::$clientesRepetidos[$chave][$record->cliente_documento]['agendamentos'] ?? [])
            ->except($record->agendamento_marinha_id);

        return $outros->isNotEmpty()
            ? new HtmlString('<span class="text-warning-600 dark:text-warning-400" title="Cliente em mais de um agendamento no mês">⚠ Também no ' . e($outros->implode(' e no ')) . '</span>')
            : null;
    }

    /** @var array<string, array<string, list<string>>> usos das GRUs em outros meses, por mês da grade */
    private static array $usosDeGru = [];

    /** "Também em 10/2026 · CFGO · Agendado", em laranja, quando a GRU já foi usada em outro mês. */
    private static function avisoGruReaproveitada(SolicitacaoAgendamento $record): ?HtmlString
    {
        $mes = $record->competencia->format('Y-m');

        // Uma consulta para todas as GRUs do mês, não uma por linha.
        static::$usosDeGru[$mes] ??= SolicitacaoAgendamento::usosEmOutrosMeses(
            SolicitacaoAgendamento::whereDate('competencia', $record->competencia->toDateString())->pluck('gru'),
            $record->competencia,
        );

        $usos = static::$usosDeGru[$mes][$record->gru] ?? [];

        return $usos
            ? new HtmlString('<span class="text-warning-600 dark:text-warning-400" title="GRU reaproveitada de outro mês">⚠ Também em ' . e(implode('; ', $usos)) . '</span>')
            : null;
    }

    private static function detalheAgendamento(?AgendamentoMarinha $agendamento): ?string
    {
        if (!$agendamento) {
            return null;
        }

        $partes = [];

        if ($agendamento->data_hora) {
            $partes[] = $agendamento->data_hora->format('d/m/Y H:i');
        }

        if ($agendamento->numero) {
            $partes[] = "nº {$agendamento->numero} · chave {$agendamento->chave}";
        }

        if ($agendamento->status === AgendamentoMarinha::STATUS_FALHOU && $agendamento->erro) {
            $partes[] = $agendamento->erro;
        }

        return $partes ? implode(' — ', $partes) : null;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMesesAgendamento::route('/'),
            // Antes de "mes": senão "/cadastro" seria lido como um mês.
            'cadastro' => Pages\CadastroAgendamentos::route('/cadastro/{competencia}/{capitania}/{procurador}'),
            'documentos' => Pages\DocumentosAgendamento::route('/documentos/{agendamento}'),
            'clientes' => Pages\ClientesDoMesAgendamento::route('/{competencia}/clientes'),
            'mes' => Pages\VerMesAgendamento::route('/{competencia}'),
        ];
    }
}
