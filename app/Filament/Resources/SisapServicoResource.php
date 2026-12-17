<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SisapServicoResource\Pages;
use App\Models\SisapServico;
use App\Documentos\FormulariosNormam;
use App\Documentos\OrigemDocumento;
use App\Documentos\TipoDocumento;
use Filament\Forms\Get;
use Illuminate\Support\Str;
use App\Support\AcessoAgendamento;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class SisapServicoResource extends Resource
{
    protected static ?string $model = SisapServico::class;

    protected static ?string $navigationIcon = 'heroicon-o-list-bullet';
    protected static ?string $navigationGroup = 'Cadastros Auxiliares';
    protected static ?string $navigationLabel = 'Serviços do SISAP';
    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'sisap-servicos';
    protected static ?string $modelLabel = 'Serviço do SISAP';
    protected static ?string $pluralModelLabel = 'Serviços do SISAP';
    protected static bool $hasTitleCaseModelLabel = false;

    public static function canAccess(): bool
    {
        return AcessoAgendamento::permitido();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return AcessoAgendamento::permitido();
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Serviço')
                    ->schema([
                        Forms\Components\TextInput::make('sigla')
                            ->label('Nome nas listas')
                            ->required()
                            ->maxLength(50)
                            ->helperText('Tipo · serviço, para a lista ficar agrupada. Ex.: Embarcação · Inscrição, Moto Aquática · Renovação.'),

                        Forms\Components\Toggle::make('ativo')
                            ->label('Ativo')
                            ->default(true),

                        Forms\Components\Textarea::make('descricao_sisap')
                            ->label('Opção no SISAP')
                            ->required()
                            ->rows(2)
                            ->maxLength(255)
                            ->columnSpanFull()
                            ->helperText('Copie o texto exato da opção exibida no SISAP depois de informar a GRU. A extensão escolhe o serviço por este texto.'),
                    ])->columns(2),

                Forms\Components\Section::make('Documentação exigida')
                    ->description('Rodapé do comprovante de agendamento ("Documentação necessária"), na mesma ordem. Diz onde o sistema procura cada documento para a conferência e a impressão do agendamento.')
                    ->collapsible()
                    ->schema([
                        Forms\Components\Repeater::make('documentosExigidos')
                            ->hiddenLabel()
                            ->relationship('documentosExigidos')
                            ->orderColumn('ordem')
                            ->reorderableWithButtons()
                            ->collapsible()
                            ->collapsed()
                            ->cloneable()
                            ->itemLabel(fn(array $state) => Str::limit((string) ($state['descricao'] ?? 'Novo documento'), 110)
                                . (($state['obrigatorio'] ?? true) ? '' : ' (se aplicável)'))
                            ->addActionLabel('Adicionar documento')
                            ->defaultItems(0)
                            ->columns(2)
                            ->schema([
                                Forms\Components\Textarea::make('descricao')
                                    ->label('Documento')
                                    ->required()
                                    ->rows(2)
                                    ->columnSpanFull(),

                                Forms\Components\Select::make('origem')
                                    ->label('Onde o sistema procura')
                                    ->options(OrigemDocumento::opcoes())
                                    ->required()
                                    ->native(false)
                                    ->live(),

                                Forms\Components\Toggle::make('obrigatorio')
                                    ->label('Obrigatório')
                                    ->helperText('Desligado: "se aplicável" / "conforme o caso".')
                                    ->default(true)
                                    ->inline(false),

                                Forms\Components\Select::make('tipo_documento')
                                    ->label('Tipo de documento')
                                    ->options(fn(Get $get) => static::tiposDaOrigem($get('origem')))
                                    ->native(false)
                                    ->required(fn(Get $get) => static::tiposDaOrigem($get('origem')) !== [])
                                    ->visible(fn(Get $get) => static::tiposDaOrigem($get('origem')) !== []),

                                Forms\Components\Select::make('tipo_documento_pj')
                                    ->label('Tipo quando o interessado é CNPJ')
                                    ->options(fn(Get $get) => static::tiposDaOrigem($get('origem')))
                                    ->native(false)
                                    ->placeholder('O mesmo')
                                    ->visible(fn(Get $get) => $get('origem') === OrigemDocumento::Cliente->value),

                                Forms\Components\Select::make('anexo')
                                    ->label('Formulário gerado pelo sistema')
                                    ->options(fn() => FormulariosNormam::opcoes())
                                    ->native(false)
                                    ->searchable()
                                    ->live()
                                    ->required(fn(Get $get) => $get('origem') === OrigemDocumento::Gerado->value)
                                    ->visible(fn(Get $get) => filled($get('origem')) && $get('origem') !== OrigemDocumento::Entrega->value),

                                Forms\Components\Toggle::make('anexo_substitui')
                                    ->label('O formulário substitui o documento que faltar')
                                    ->helperText('Ex.: declaração de residência no lugar do comprovante. Desligado: é só o formulário para assinar.')
                                    ->inline(false)
                                    ->visible(fn(Get $get) => filled($get('anexo')) && !in_array($get('origem'), [OrigemDocumento::Gerado->value, OrigemDocumento::Entrega->value], true)),
                            ]),
                    ]),
            ]);
    }

    /** Tipos de documento anexáveis no cadastro da origem (vazio para gerado/entregue). */
    private static function tiposDaOrigem(?string $origem): array
    {
        $dono = OrigemDocumento::tryFrom((string) $origem)?->classeDono();

        return $dono ? TipoDocumento::opcoesPara($dono) : [];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sigla')
            ->columns([
                Tables\Columns\TextColumn::make('sigla')
                    ->label('Nome nas listas')
                    ->badge()
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('descricao_sisap')
                    ->label('Opção no SISAP')
                    ->wrap()
                    ->searchable(),

                Tables\Columns\TextColumn::make('documentos_exigidos_count')
                    ->label('Documentos')
                    ->counts('documentosExigidos')
                    ->alignCenter()
                    ->color(fn($state) => $state ? null : 'gray')
                    ->tooltip(fn($state) => $state ? null : 'Documentação ainda não cadastrada'),

                Tables\Columns\TextColumn::make('solicitacoes_count')
                    ->label('Solicitações')
                    ->counts('solicitacoes')
                    ->alignCenter(),

                Tables\Columns\IconColumn::make('ativo')
                    ->label('Ativo')
                    ->boolean(),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('ativo')->label('Ativo'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSisapServicos::route('/'),
            'create' => Pages\CreateSisapServico::route('/create'),
            'edit' => Pages\EditSisapServico::route('/{record}/edit'),
        ];
    }
}
