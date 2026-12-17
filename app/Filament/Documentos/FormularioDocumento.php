<?php

namespace App\Filament\Documentos;

use App\Documentos\TipoDocumento;
use App\Models\Documento;
use Filament\Forms;
use Filament\Forms\Get;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Campos para anexar um documento a um cadastro. Usado na aba Documentos dos cadastros e na
 * conferência do agendamento (onde o tipo já vem definido pelo item).
 */
class FormularioDocumento
{
    public static function pasta(Model $dono): string
    {
        return 'documentos/' . Str::kebab(class_basename($dono)) . '/' . $dono->getKey();
    }

    public static function campos(Model $dono, ?TipoDocumento $tipoFixo = null): array
    {
        $tipo = fn(Get $get) => $tipoFixo ?? TipoDocumento::tryFrom((string) $get('tipo'));

        return [
            Forms\Components\Select::make('tipo')
                ->label('Tipo')
                ->options(TipoDocumento::opcoesPara($dono::class))
                ->default($tipoFixo?->value)
                ->disabled($tipoFixo !== null)
                ->dehydrated()
                ->required()
                ->native(false)
                ->live(),

            Forms\Components\TextInput::make('descricao')
                ->label('Descrição')
                ->placeholder(fn(Get $get) => match ($tipo($get)) {
                    TipoDocumento::FotoEmbarcacao => 'Popa, través...',
                    TipoDocumento::Identidade => 'CNH, RG...',
                    default => 'Opcional',
                })
                ->maxLength(255),

            Forms\Components\DatePicker::make('emitido_em')
                ->label('Data de emissão')
                ->required(fn(Get $get) => $tipo($get)?->exigeDataDeEmissao() ?? false)
                ->helperText(fn(Get $get) => ($dias = $tipo($get)?->prazoEmDias()) ? "Vale por {$dias} dias a partir da emissão." : null)
                ->maxDate(now()),

            Forms\Components\DatePicker::make('valido_ate')
                ->label('Válido até')
                ->visible(fn(Get $get) => $tipo($get)?->temValidade() ?? false),

            Forms\Components\FileUpload::make('arquivo')
                ->label('Arquivo')
                ->disk(Documento::DISCO)
                ->directory(static::pasta($dono))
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
        ];
    }
}
