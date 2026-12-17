<?php

namespace App\Documentos\Conferencia;

use App\Models\SolicitacaoAgendamento;
use Illuminate\Support\Collection;

/**
 * A documentação conferida de um serviço (um interessado) do agendamento.
 */
final class ServicoConferido
{
    /** @param  Collection<int, ItemConferido>  $itens */
    public function __construct(
        public readonly SolicitacaoAgendamento $servico,
        public readonly Collection $itens,
    ) {
    }

    /** Itens obrigatórios que o sistema pode ter (sem os entregues em mãos). */
    public function obrigatorios(): Collection
    {
        return $this->itens->filter(fn(ItemConferido $i) => $i->exigido->obrigatorio && $i->situacao !== Situacao::Entrega);
    }

    public function resolvidos(): int
    {
        return $this->obrigatorios()->filter(fn(ItemConferido $i) => $i->situacao->resolvido())->count();
    }

    public function pendentes(): int
    {
        return $this->itens->filter(fn(ItemConferido $i) => $i->situacao->pendente())->count();
    }

    public function semListaDeDocumentos(): bool
    {
        return $this->itens->isEmpty();
    }
}
