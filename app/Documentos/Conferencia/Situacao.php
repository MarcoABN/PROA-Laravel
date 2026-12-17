<?php

namespace App\Documentos\Conferencia;

enum Situacao: string
{
    case Ok = 'ok';                   // documento no sistema, válido na data do atendimento
    case Substituido = 'substituido'; // faltou o documento, mas o formulário que o substitui foi gerado
    case Vencido = 'vencido';         // existe, mas vence antes do atendimento
    case Faltando = 'faltando';       // obrigatório e não está no sistema
    case Opcional = 'opcional';       // "se aplicável" e não está no sistema
    case Entrega = 'entrega';         // original/mídia entregue em mãos: só se confere

    public function rotulo(): string
    {
        return match ($this) {
            self::Ok => 'No sistema',
            self::Substituido => 'Substituído',
            self::Vencido => 'Vencido',
            self::Faltando => 'Faltando',
            self::Opcional => 'Se aplicável',
            self::Entrega => 'Entregar em mãos',
        };
    }

    public function cor(): string
    {
        return match ($this) {
            self::Ok, self::Substituido => 'success',
            self::Vencido => 'warning',
            self::Faltando => 'danger',
            self::Opcional, self::Entrega => 'gray',
        };
    }

    public function icone(): string
    {
        return match ($this) {
            self::Ok, self::Substituido => 'heroicon-m-check-circle',
            self::Vencido => 'heroicon-m-exclamation-triangle',
            self::Faltando => 'heroicon-m-x-circle',
            self::Opcional => 'heroicon-m-minus-circle',
            self::Entrega => 'heroicon-m-hand-raised',
        };
    }

    /** Já resolvido para o dia do atendimento (o que o sistema tem). */
    public function resolvido(): bool
    {
        return in_array($this, [self::Ok, self::Substituido], true);
    }

    /** Pendência que impede considerar a documentação completa. */
    public function pendente(): bool
    {
        return in_array($this, [self::Faltando, self::Vencido], true);
    }
}
