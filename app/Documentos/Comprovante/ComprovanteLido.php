<?php

namespace App\Documentos\Comprovante;

use Carbon\Carbon;

final class ComprovanteLido
{
    /** @param  list<InteressadoLido>  $interessados */
    public function __construct(
        public readonly ?string $numero,
        public readonly ?string $chave,
        public readonly ?Carbon $dataHora,
        public readonly array $interessados,
    ) {
    }

    /** O interessado com este CPF/CNPJ (com ou sem pontuação). */
    public function interessado(?string $documento): ?InteressadoLido
    {
        $documento = preg_replace('/\D/', '', (string) $documento);

        foreach ($this->interessados as $interessado) {
            if ($interessado->documento === $documento) {
                return $interessado;
            }
        }

        return null;
    }
}
