<?php

namespace App\Models;

use App\Models\Concerns\TemTokenSisap;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Prestador extends Model
{
    use HasFactory, TemTokenSisap, Concerns\TemDocumentos;

    // AVISA O LARAVEL QUE O NOME DA TABELA É EM PORTUGUÊS
    protected $table = 'prestadores';

    protected $guarded = [];

    protected $casts = [
        'dt_emissao' => 'date',
        'cha_dtemissao' => 'date',
        'sisap_extensao_vista_em' => 'datetime',
        // ... outros campos
    ];

    public function agendamentosMarinha(): HasMany
    {
        return $this->hasMany(AgendamentoMarinha::class);
    }

    /** Token individual da extensão: só atende este procurador. */
    public static function porTokenSisap(string $token): ?self
    {
        return static::where('is_procurador', true)
            ->comTokenSisap($token)
            ->first();
    }

    /**
     * Procurador cadastrado com este CPF ou CNPJ (cpfcnpj é gravado só com dígitos). CNPJ é o login
     * com certificado digital da própria empresa no SISAP.
     */
    public static function procuradorPorCpf(?string $cpf): ?self
    {
        $digitos = preg_replace('/\D/', '', (string) $cpf);

        return in_array(strlen($digitos), [11, 14], true)
            ? static::where('is_procurador', true)->where('cpfcnpj', $digitos)->first()
            : null;
    }
}