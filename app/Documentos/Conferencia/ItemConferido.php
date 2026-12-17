<?php

namespace App\Documentos\Conferencia;

use App\Documentos\TipoDocumento;
use App\Models\Documento;
use App\Models\SisapServicoDocumento;
use Illuminate\Database\Eloquent\Model;

/**
 * Um item da documentação de um serviço, conferido contra o que o sistema tem.
 */
final class ItemConferido
{
    public function __construct(
        public readonly SisapServicoDocumento $exigido,
        public readonly Situacao $situacao,
        /** O documento usado (o próprio, ou o formulário que o substitui). */
        public readonly ?Documento $documento = null,
        /** Explicação curta: "vence em 10/01", "cliente sem cadastro"... */
        public readonly ?string $observacao = null,
        /** Onde anexar o documento que falta (null: não se anexa, ou falta o cadastro). */
        public readonly ?Model $donoParaAnexar = null,
        public readonly ?TipoDocumento $tipoParaAnexar = null,
        /** Formulário que pode ser gerado para este item (o próprio ou o substituto / o que se assina). */
        public readonly ?string $formulario = null,
        /** Por que o formulário não pode ser gerado agora (sem embarcação, sem cliente...). */
        public readonly ?string $formularioImpedido = null,
        /** O formulário já gerado para assinar (ex.: autorização de transferência sem as firmas ainda). */
        public readonly ?Documento $formularioGerado = null,
    ) {
    }

    public function imprimivel(): bool
    {
        return $this->documento !== null && ($this->documento->tipo?->imprimivel() ?? false);
    }
}
