<?php

namespace App\Filament\Resources;

use App\Filament\Resources\EmbarcacaoResource\Pages;
use App\Models\Embarcacao;
use App\Models\Cliente;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Facades\Http;

class EmbarcacaoResource extends Resource
{
    protected static ?string $model = Embarcacao::class;

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'Embarcação';
    protected static ?string $pluralModelLabel = 'Embarcações';
    protected static ?string $navigationLabel = 'Embarcações';
    protected static ?string $navigationIcon = 'heroicon-o-lifebuoy';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                // --- SEÇÃO 1: VÍNCULO COM CLIENTE ---
                Forms\Components\Section::make('Proprietário')
                    ->schema([
                        Forms\Components\Select::make('cliente_id')
                            ->label('Cliente')
                            ->relationship('cliente', 'nome')
                            ->searchable()
                            ->preload()
                            ->required()
                            ->live()
                            // 1. Pega o ID da URL se vier do botão "Salvar e Cadastrar Embarcação"
                            ->default(request()->query('cliente_id'))
                            // 2. Garante que os dados de endereço sejam preenchidos ao carregar a página
                            ->afterStateHydrated(function ($component, $state, Set $set) {
                                // Se não tiver state (edição), tenta pegar da URL (criação via redirecionamento)
                                $clienteId = $state ?? request()->query('cliente_id');

                                if ($clienteId && $cliente = Cliente::find($clienteId)) {
                                    $component->state($clienteId); // Define visualmente o select
                    
                                    // Preenche os campos de endereço
                                    $set('cep', $cliente->cep);
                                    $set('logradouro', $cliente->logradouro);
                                    $set('numero', $cliente->numero);
                                    $set('bairro', $cliente->bairro);
                                    $set('cidade', $cliente->cidade);
                                    $set('uf', $cliente->uf);
                                    $set('complemento', $cliente->complemento);
                                }
                            })
                            // 3. Atualiza os dados se o usuário trocar o cliente manualmente
                            ->afterStateUpdated(function ($state, Set $set) {
                                if ($cliente = Cliente::find($state)) {
                                    $set('cep', $cliente->cep);
                                    $set('logradouro', $cliente->logradouro);
                                    $set('numero', $cliente->numero);
                                    $set('bairro', $cliente->bairro);
                                    $set('cidade', $cliente->cidade);
                                    $set('uf', $cliente->uf);
                                    $set('complemento', $cliente->complemento);
                                }
                            }),
                    ]),

                // --- SEÇÃO 2: DADOS DA EMBARCAÇÃO ---
                Forms\Components\Section::make('Detalhes da Embarcação')
                    ->columns(2)
                    ->schema([
                        Forms\Components\TextInput::make('nome_embarcacao')
                            ->label('Nome da Embarcação')
                            ->placeholder('Caso não tenha nome, deixe em branco'),

                        Forms\Components\TextInput::make('num_casco')->label('Número do Casco'),
                        Forms\Components\TextInput::make('num_inscricao')->label('Inscrição'),

                        Forms\Components\TextInput::make('tipo_embarcacao')
                            ->label('Tipo de Embarcação')
                            ->placeholder('Selecione ou digite...')
                            ->datalist([
                                'MOTOAQUÁTICA',
                                'CANOA',
                                'CHATA',
                                'SEMI-CHATA',
                                'FLUTUANTE',
                                'LANCHA',
                                'VELEIRO',
                                'CATAMARÃ',
                            ])
                            ->required(),

                        Forms\Components\TextInput::make('tipo_atividade')
                            ->label('Tipo de Atividade')
                            ->placeholder('Selecione ou digite a atividade...')
                            // Define o valor padrão para novos cadastros
                            ->default('ESPORTE / RECREIO')
                            // Lista de sugestões que aparecerão ao clicar/digitar
                            ->datalist([
                                'ESPORTE / RECREIO',
                                'COMERCIAL',
                                'TRANSPORTE DE PASSAGEIROS',
                            ])
                            ->required()
                            ->maxLength(255),

                        Forms\Components\Select::make('area_navegacao')
                            ->options(['INTERIOR' => 'INTERIOR', 'MAR ABERTO' => 'MAR ABERTO'])
                            ->required(),

                        Forms\Components\DatePicker::make('dt_construcao'),
                        Forms\Components\DatePicker::make('dt_inscricao'),
                        Forms\Components\TextInput::make('valor')->numeric()->prefix('R$'),
                    ]),

                // --- SEÇÃO 3: CARACTERÍSTICAS TÉCNICAS ---
                Forms\Components\Section::make('Características e Medidas')
                    ->collapsible()
                    ->columns(3)
                    ->schema([
                        Forms\Components\TextInput::make('comp_total')->numeric()->label('Comp. Total'),
                        Forms\Components\TextInput::make('boca_moldada')->numeric(),
                        Forms\Components\TextInput::make('pontal_moldado')->numeric(),
                        Forms\Components\TextInput::make('calado')->numeric(),
                        Forms\Components\TextInput::make('arqueacao_bruta')->numeric(),
                        Forms\Components\TextInput::make('mat_casco')->label('Material do Casco'),
                        Forms\Components\TextInput::make('qtd_tripulantes')->numeric(),
                        Forms\Components\TextInput::make('lotacao')->numeric(),
                        Forms\Components\TextInput::make('potencia_motor')
                            ->label('Potência Máx. (HP)')
                            ->numeric()
                            ->suffix('HP'),
                    ]),

                // --- SEÇÃO 4: ENDEREÇO ONDE FICA A EMBARCAÇÃO ---
                Forms\Components\Section::make('Localização da Embarcação')
                    ->columns(3)
                    ->schema([
                        Forms\Components\TextInput::make('cep')
                            ->mask('99999-999')
                            ->live(onBlur: true)
                            ->helperText(new HtmlString('
                                <div wire:loading wire:target="data.cep" class="text-primary-500 text-sm font-bold flex items-center gap-2 mt-1">
                                    <svg class="animate-spin h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                    </svg>
                                    Buscando endereço...
                                </div>
                            '))
                            ->afterStateUpdated(function ($state, Set $set) {
                                if (!$state)
                                    return;
                                $cep = preg_replace('/[^0-9]/', '', $state);
                                if (strlen($cep) !== 8)
                                    return;
                                $response = Http::get("https://viacep.com.br/ws/{$cep}/json/")->json();
                                if (!isset($response['erro'])) {
                                    $set('logradouro', $response['logradouro'] ?? null);
                                    $set('bairro', $response['bairro'] ?? null);
                                    $set('cidade', $response['localidade'] ?? null);
                                    $set('uf', $response['uf'] ?? null);
                                    $set('complemento', $response['complemento'] ?? null);
                                }
                            }),

                        Forms\Components\TextInput::make('logradouro'),
                        Forms\Components\TextInput::make('numero'),
                        Forms\Components\TextInput::make('bairro'),
                        Forms\Components\TextInput::make('cidade'),
                        Forms\Components\TextInput::make('uf'),
                    ]),

                // --- SEÇÃO 5: MOTORES ---
                Forms\Components\Section::make('Motorização')
                    ->schema([
                        Forms\Components\Repeater::make('motores')
                            ->relationship()
                            ->schema([
                                Forms\Components\TextInput::make('marca')->required(),
                                Forms\Components\TextInput::make('num_serie')->required()->label('Nº Série'),
                                Forms\Components\TextInput::make('potencia')->numeric()->label('Potência (HP)'),
                            ])
                            ->columns(3)
                            ->addActionLabel('Adicionar Motor')
                            ->defaultItems(0),
                    ]),

                // --- SEÇÃO 6: NOTA FISCAL ---
                Forms\Components\Section::make('Nota Fiscal')
                    ->relationship('notaFiscal')
                    ->schema([
                        Forms\Components\Grid::make(2)
                            ->schema([
                                Forms\Components\TextInput::make('cnpj_vendedor')->label('CNPJ Vendedor')->mask('99.999.999/9999-99'),
                                Forms\Components\TextInput::make('razao_social')->label('Razão Social'),
                                Forms\Components\TextInput::make('numero_nota')->label('Número da Nota'),
                                Forms\Components\DatePicker::make('dt_venda')->label('Data da Venda'),
                            ]),

                        Forms\Components\FileUpload::make('pdf_path')
                            ->label('Arquivo PDF')
                            ->disk('public')
                            ->directory('notas-fiscais')
                            ->acceptedFileTypes(['application/pdf'])
                            ->downloadable(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            // Abre mostrando os cadastros mais recentes. O desempate por id é necessário
            // porque a carga inicial gravou centenas de registros com o mesmo created_at,
            // e sem ele a paginação pode repetir ou pular linhas.
            ->defaultSort(fn(Builder $query) => $query
                ->orderByDesc('embarcacoes.created_at')
                ->orderByDesc('embarcacoes.id'))
            ->columns([
                Tables\Columns\TextColumn::make('nome_embarcacao')
                    ->searchable()
                    ->sortable()
                    ->placeholder('Nome não informado'),

                Tables\Columns\TextColumn::make('cliente.nome')
                    ->label('Proprietário')
                    ->searchable(query: function ($query, string $search) {
                        $searchNumeros = preg_replace('/[^0-9]/', '', $search);
                        $query->whereHas('cliente', function ($q) use ($search, $searchNumeros) {
                            $q->where('nome', 'ilike', "%{$search}%")
                                ->orWhere('cpfcnpj', 'like', "%{$search}%")
                                ->orWhere('cpfcnpj', 'like', "%{$searchNumeros}%");
                        });
                    }),
                Tables\Columns\TextColumn::make('tipo_embarcacao'),
                Tables\Columns\TextColumn::make('num_inscricao'),
                Tables\Columns\TextColumn::make('motores_count')->counts('motores')->label('Qtd Motores'),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('Cadastrado em')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            \App\Filament\RelationManagers\DocumentosRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEmbarcacaos::route('/'),
            'create' => Pages\CreateEmbarcacao::route('/create'),
            'edit' => Pages\EditEmbarcacao::route('/{record}/edit'),
        ];
    }
}