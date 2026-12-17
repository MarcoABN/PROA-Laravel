<?php

namespace App\Models\Concerns;

use App\Documentos\TipoDocumento;
use App\Models\Documento;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\MorphMany;

trait TemDocumentos
{
    public static function bootTemDocumentos(): void
    {
        // Os arquivos saem do disco junto com o cadastro (o evento deleted de cada documento apaga o arquivo).
        static::deleting(function ($model) {
            $model->documentos()->get()->each->delete();
        });
    }

    public function documentos(): MorphMany
    {
        return $this->morphMany(Documento::class, 'documentavel')->latest('id');
    }

    /** O documento mais recente do tipo que ainda vale na data (por padrão, hoje). */
    public function documentoValido(TipoDocumento $tipo, ?CarbonInterface $data = null): ?Documento
    {
        return $this->documentos
            ->filter(fn(Documento $documento) => $documento->tipo === $tipo && $documento->validoEm($data))
            ->first();
    }
}
