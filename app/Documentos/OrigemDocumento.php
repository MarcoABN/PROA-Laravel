<?php

namespace App\Documentos;

use App\Models\Cliente;
use App\Models\Embarcacao;
use App\Models\Prestador;
use App\Models\SolicitacaoAgendamento;

/**
 * Onde o sistema procura cada documento exigido por um serviço do SISAP.
 */
enum OrigemDocumento: string
{
    case Cliente = 'cliente';         // cadastro do interessado
    case Embarcacao = 'embarcacao';   // cadastro da embarcação
    case Procurador = 'procurador';   // cadastro do procurador (representante legal)
    case Servico = 'servico';         // anexado no serviço do agendamento (GRU, autorização assinada...)
    case Gerado = 'gerado';           // formulário da NORMAM gerado pelo sistema
    case Entrega = 'entrega';         // entregue em mãos (original, mídia): só se confere

    public function rotulo(): string
    {
        return match ($this) {
            self::Cliente => 'Cadastro do cliente',
            self::Embarcacao => 'Cadastro da embarcação',
            self::Procurador => 'Cadastro do procurador',
            self::Servico => 'Anexado no serviço do agendamento',
            self::Gerado => 'Gerado pelo sistema',
            self::Entrega => 'Entregue em mãos (só conferência)',
        };
    }

    /** Cadastro onde o documento é anexado; null quando não há arquivo anexado (gerado, entregue). */
    public function classeDono(): ?string
    {
        return match ($this) {
            self::Cliente => Cliente::class,
            self::Embarcacao => Embarcacao::class,
            self::Procurador => Prestador::class,
            self::Servico => SolicitacaoAgendamento::class,
            self::Gerado, self::Entrega => null,
        };
    }

    public static function opcoes(): array
    {
        return collect(self::cases())->mapWithKeys(fn(self $o) => [$o->value => $o->rotulo()])->all();
    }
}
