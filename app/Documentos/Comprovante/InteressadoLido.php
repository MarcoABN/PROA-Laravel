<?php

namespace App\Documentos\Comprovante;

final class InteressadoLido
{
    public function __construct(
        public readonly string $nome,
        /** Só dígitos (CPF ou CNPJ). */
        public readonly string $documento,
        /** Texto do(s) serviço(s) solicitado(s), numa linha. */
        public readonly string $servicos,
    ) {
    }

    /** O serviço do SISAP (texto da opção) aparece entre os solicitados para este interessado. */
    public function solicitou(?string $descricaoSisap): bool
    {
        $servico = LeitorComprovanteSisap::normalizar($descricaoSisap);

        return $servico !== '' && str_contains(LeitorComprovanteSisap::normalizar($this->servicos), $servico);
    }
}
