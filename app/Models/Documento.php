<?php

namespace App\Models;

use App\Documentos\TipoDocumento;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/**
 * Arquivo anexado a um cadastro (cliente, embarcação, procurador) ou ao agendamento/serviço do SISAP.
 * Fica no disco privado: só abre pela rota documentos.arquivo, para usuários do painel.
 */
class Documento extends Model
{
    public const DISCO = 'local';

    protected $guarded = [];

    protected $casts = [
        'tipo' => TipoDocumento::class,
        'emitido_em' => 'date',
        'valido_ate' => 'date',
    ];

    protected static function booted()
    {
        static::creating(function (Documento $documento) {
            $documento->user_id ??= Auth::id();
        });

        // Trocou o arquivo ou excluiu o documento: o arquivo antigo não fica perdido no disco.
        static::updated(function (Documento $documento) {
            if ($documento->wasChanged('arquivo') && $documento->getOriginal('arquivo')) {
                Storage::disk(self::DISCO)->delete($documento->getOriginal('arquivo'));
            }
        });

        static::deleted(function (Documento $documento) {
            Storage::disk(self::DISCO)->delete($documento->arquivo);
        });
    }

    public function documentavel(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function vencimento(): ?CarbonInterface
    {
        return $this->tipo?->vencimento($this->emitido_em, $this->valido_ate);
    }

    /** Vale na data informada (por padrão, hoje). Sem prazo nem validade, vale sempre. */
    public function validoEm(?CarbonInterface $data = null): bool
    {
        $vencimento = $this->vencimento();

        return $vencimento === null || $vencimento->endOfDay()->gte(($data ?? now())->copy()->startOfDay());
    }

    public function rotulo(): string
    {
        return $this->descricao ?: ($this->tipo?->rotulo() ?? 'Documento');
    }

    public function url(): string
    {
        return route('documentos.arquivo', $this);
    }
}
