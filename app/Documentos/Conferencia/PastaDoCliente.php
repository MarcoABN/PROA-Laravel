<?php

namespace App\Documentos\Conferencia;

use App\Models\Cliente;
use App\Models\Documento;
use App\Models\SolicitacaoAgendamento;
use Illuminate\Support\Collection;

/**
 * Um cliente do agendamento com seus serviços: na pasta do procurador, cada cliente tem a sua
 * folha de conferência e, em seguida, os documentos dele.
 */
final class PastaDoCliente
{
    /** @param  Collection<int, ServicoConferido>  $servicos */
    public function __construct(
        public readonly int $numero,
        public readonly string $documento,
        public readonly Collection $servicos,
    ) {
    }

    public function primeiro(): SolicitacaoAgendamento
    {
        return $this->servicos->first()->servico;
    }

    public function cliente(): ?Cliente
    {
        return $this->primeiro()->cliente;
    }

    public function nome(): string
    {
        return $this->cliente()?->nome ?? $this->primeiro()->cliente_nome ?? $this->servicos->first()->noComprovante?->nome ?? 'Interessado';
    }

    public function documentoFormatado(): string
    {
        return SolicitacaoAgendamento::formatarDocumento($this->documento);
    }

    public function foraDoComprovante(): bool
    {
        return $this->servicos->every(fn(ServicoConferido $s) => $s->foraDoComprovante());
    }

    public function obrigatorios(): int
    {
        return $this->servicos->sum(fn(ServicoConferido $s) => $s->obrigatorios()->count());
    }

    public function resolvidos(): int
    {
        return $this->servicos->sum(fn(ServicoConferido $s) => $s->resolvidos());
    }

    public function pendentes(): int
    {
        return $this->servicos->sum(fn(ServicoConferido $s) => $s->pendentes());
    }

    /**
     * Documentos do sistema que vão na pasta, na ordem do rodapé de cada serviço, sem repetir
     * (a identidade do procurador vai uma vez por cliente). Serviços fora do comprovante não entram.
     *
     * @return list<Documento>
     */
    public function documentos(): array
    {
        return $this->servicos
            ->reject(fn(ServicoConferido $s) => $s->foraDoComprovante())
            ->flatMap(fn(ServicoConferido $s) => $s->itens)
            ->filter(fn(ItemConferido $item) => $item->situacao->resolvido() && $item->imprimivel())
            ->map(fn(ItemConferido $item) => $item->documento)
            ->unique('id')
            ->values()
            ->all();
    }

    /** Nome curto para o arquivo: "NOSSA-AGRO-MAQUINAS". */
    public function nomeParaArquivo(): string
    {
        return trim(preg_replace('/[^A-Z0-9]+/', '-', \Illuminate\Support\Str::upper(\Illuminate\Support\Str::ascii(
            \Illuminate\Support\Str::words($this->nome(), 3, '')
        ))), '-');
    }
}
