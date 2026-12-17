<?php

namespace App\Models;

use App\Documentos\OrigemDocumento;
use App\Documentos\TipoDocumento;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Um item da documentação exigida por um serviço do SISAP (rodapé do comprovante de agendamento).
 *
 * - origem: onde o sistema procura o documento (cadastro do cliente, embarcação, procurador, serviço,
 *   formulário gerado ou entrega em mãos).
 * - tipo_documento / tipo_documento_pj: o tipo anexado no cadastro (o de PJ, quando o interessado é CNPJ).
 * - anexo: formulário da NORMAM gerado pelo sistema. Na origem "gerado" é o próprio documento; nas outras,
 *   se anexo_substitui, entra no lugar do documento que faltar (ex.: declaração de residência no lugar do
 *   comprovante); senão é só o formulário a ser assinado (ex.: autorização de transferência).
 */
class SisapServicoDocumento extends Model
{
    protected $table = 'sisap_servico_documentos';

    protected $guarded = [];

    protected $casts = [
        'origem' => OrigemDocumento::class,
        'tipo_documento' => TipoDocumento::class,
        'tipo_documento_pj' => TipoDocumento::class,
        'obrigatorio' => 'boolean',
        'anexo_substitui' => 'boolean',
    ];

    public function servico(): BelongsTo
    {
        return $this->belongsTo(SisapServico::class, 'sisap_servico_id');
    }

    /** Tipo a procurar conforme o interessado seja pessoa física (CPF) ou jurídica (CNPJ). */
    public function tipoPara(?string $documentoDoInteressado): ?TipoDocumento
    {
        $pj = strlen(preg_replace('/\D/', '', (string) $documentoDoInteressado)) === 14;

        return ($pj && $this->tipo_documento_pj) ? $this->tipo_documento_pj : $this->tipo_documento;
    }
}
