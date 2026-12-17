<?php

namespace App\Filament\RelationManagers;

use App\Documentos\TipoDocumento;
use App\Models\Documento;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Aba "Documentos" dos cadastros. Os tipos oferecidos dependem do cadastro (cliente, embarcação...).
 */
class DocumentosRelationManager extends RelationManager
{
    protected static string $relationship = 'documentos';

    protected static ?string $title = 'Documentos';

    protected static ?string $modelLabel = 'documento';

    protected static ?string $pluralModelLabel = 'documentos';

    protected static ?string $icon = 'heroicon-o-paper-clip';

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        $total = $ownerRecord->documentos()->count();

        return $total ? (string) $total : null;
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Form $form): Form
    {
        $dono = $this->getOwnerRecord();
        $pasta = 'documentos/' . Str::kebab(class_basename($dono)) . '/' . $dono->getKey();

        return $form->schema([
            Forms\Components\Select::make('tipo')
                ->label('Tipo')
                ->options(TipoDocumento::opcoesPara($dono::class))
                ->required()
                ->native(false)
                ->live(),

            Forms\Components\TextInput::make('descricao')
                ->label('Descrição')
                ->placeholder(fn(Get $get) => match ($get('tipo')) {
                    TipoDocumento::FotoEmbarcacao->value => 'Popa, través...',
                    TipoDocumento::Identidade->value => 'CNH, RG...',
                    default => 'Opcional',
                })
                ->maxLength(255),

            Forms\Components\DatePicker::make('emitido_em')
                ->label('Data de emissão')
                ->required(fn(Get $get) => TipoDocumento::tryFrom((string) $get('tipo'))?->exigeDataDeEmissao() ?? false)
                ->helperText(fn(Get $get) => TipoDocumento::tryFrom((string) $get('tipo'))?->prazoEmDias()
                    ? 'Vale por ' . TipoDocumento::tryFrom((string) $get('tipo'))->prazoEmDias() . ' dias a partir da emissão.'
                    : null)
                ->maxDate(now()),

            Forms\Components\DatePicker::make('valido_ate')
                ->label('Válido até')
                ->visible(fn(Get $get) => TipoDocumento::tryFrom((string) $get('tipo'))?->temValidade() ?? false),

            Forms\Components\FileUpload::make('arquivo')
                ->label('Arquivo')
                ->disk(Documento::DISCO)
                ->directory($pasta)
                ->visibility('private')
                ->storeFileNamesIn('nome_original')
                ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])
                ->maxSize(15360)
                ->helperText('PDF, JPG, PNG ou WEBP até 15 MB.')
                ->required()
                ->columnSpanFull(),

            Forms\Components\Textarea::make('observacoes')
                ->label('Observações')
                ->rows(2)
                ->columnSpanFull(),
        ])->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitle(fn(Documento $documento) => $documento->rotulo())
            ->columns([
                Tables\Columns\TextColumn::make('tipo')
                    ->label('Tipo')
                    ->formatStateUsing(fn(TipoDocumento $state) => $state->rotulo())
                    ->description(fn(Documento $documento) => $documento->descricao)
                    ->wrap(),

                Tables\Columns\TextColumn::make('emitido_em')
                    ->label('Emissão')
                    ->date('d/m/Y')
                    ->placeholder('—'),

                Tables\Columns\TextColumn::make('vencimento')
                    ->label('Vale até')
                    ->state(fn(Documento $documento) => $documento->vencimento()?->format('d/m/Y'))
                    ->badge()
                    ->color(fn(Documento $documento) => $documento->validoEm() ? 'success' : 'danger')
                    ->description(fn(Documento $documento) => $documento->validoEm() ? null : 'Vencido')
                    ->placeholder('Sem validade'),

                Tables\Columns\IconColumn::make('impressao')
                    ->label('Imprime')
                    ->state(fn(Documento $documento) => $documento->tipo->imprimivel())
                    ->boolean()
                    ->tooltip(fn(Documento $documento) => $documento->tipo->imprimivel()
                        ? 'Entra na impressão da documentação do agendamento'
                        : 'Guardado para uso futuro; entregue em mídia ao órgão'),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('Anexado em')
                    ->dateTime('d/m/Y H:i')
                    ->description(fn(Documento $documento) => $documento->user?->name)
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('tipo')
                    ->label('Tipo')
                    ->options(fn() => TipoDocumento::opcoesPara($this->getOwnerRecord()::class)),
            ])
            ->headerActions([
                Tables\Actions\CreateAction::make()->label('Anexar documento'),
            ])
            ->actions([
                Tables\Actions\Action::make('abrir')
                    ->label('Abrir')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn(Documento $documento) => $documento->url())
                    ->openUrlInNewTab(),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->emptyStateHeading('Nenhum documento anexado')
            ->emptyStateDescription('Anexe aqui os documentos exigidos pela Capitania para este cadastro.');
    }
}
