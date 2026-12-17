<?php

namespace App\Documentos\Conferencia;

use App\Documentos\Comprovante\InteressadoLido;
use App\Models\SolicitacaoAgendamento;
use Illuminate\Support\Collection;

/**
 * A documentação conferida de um serviço (um interessado) do agendamento.
 */
final class ServicoConferido
{
    /**
     * @param  Collection<int, ItemConferido>  $itens
     * @param  bool|null  $agendado  consta no comprovante do SISAP (null: comprovante não anexado ou ilegível)
     * @param  InteressadoLido|null  $noComprovante  o interessado como está no comprovante
     */
    public function __construct(
        public readonly SolicitacaoAgendamento $servico,
        public readonly Collection $itens,
        public readonly ?bool $agendado = null,
        public readonly ?InteressadoLido $noComprovante = null,
    ) {
    }

    /** Documento do interessado, só dígitos. */
    public function documentoDoCliente(): string
    {
        return preg_replace('/\D/', '', (string) $this->servico->cliente_documento);
    }

    /** O interessado não aparece no comprovante: o SISAP não agendou e a documentação não vai na pasta. */
    public function foraDoComprovante(): bool
    {
        return $this->agendado === false;
    }

    /** O interessado está no comprovante, mas com outro serviço: devolve o texto do comprovante. */
    public function servicoDiferenteNoComprovante(): ?string
    {
        if (!$this->noComprovante || $this->noComprovante->solicitou($this->servico->servico?->descricao_sisap)) {
            return null;
        }

        return $this->noComprovante->servicos;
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
