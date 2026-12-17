<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\HtmlString;
use LogicException;

/**
 * Um agendamento do procurador no SISAP: agrupa até N solicitações (vagas) numa data/hora.
 * É criado e descartado pelo cadastro da Capitania + Mês (App\Services\Agendamento\CadastroDoMes).
 */
class AgendamentoMarinha extends Model
{
    use Concerns\TemDocumentos;

    protected $table = 'agendamentos_marinha';

    protected $guarded = [];

    // pendente → agendado | falhou (a extensão tenta de novo); cancelado libera a cota.
    const STATUS_PENDENTE  = 'pendente';
    const STATUS_AGENDADO  = 'agendado';
    const STATUS_FALHOU    = 'falhou';
    const STATUS_CANCELADO = 'cancelado';

    const PERIODO_MANHA = 'manha';
    const PERIODO_TARDE = 'tarde';

    protected $casts = [
        'competencia' => 'date',
        'data_hora' => 'datetime',
        'data_sugerida' => 'date',
    ];

    protected static function booted()
    {
        // Capitania + mês é a chave do cadastro: uma vez gravada, não muda.
        static::updating(function (AgendamentoMarinha $agendamento) {
            if ($agendamento->isDirty(['capitania_id', 'competencia'])) {
                throw new LogicException('A capitania e o mês de um agendamento não podem ser alterados.');
            }
        });
    }

    public static function periodos(): array
    {
        return [
            self::PERIODO_MANHA => 'Matutino',
            self::PERIODO_TARDE => 'Vespertino',
        ];
    }

    public function rotuloPreferencia(): ?string
    {
        $partes = array_filter([
            $this->data_sugerida?->format('d/m'),
            static::periodos()[$this->periodo] ?? null,
        ]);

        return $partes ? 'Preferência: ' . implode(' · ', $partes) : null;
    }

    /**
     * Cor fixa de cada agendamento do procurador (1º azul, 2º laranja, 3º roxo, 4º verde-água), igual no
     * PROA e na extensão (CORES_DA_ORDEM em content.js), para identificar o mesmo agendamento nos dois lados.
     */
    public const CORES_DA_ORDEM = ['#2563eb', '#ea580c', '#7c3aed', '#0d9488'];

    public static function corDaOrdem(?int $ordem): string
    {
        return self::CORES_DA_ORDEM[(max(1, (int) $ordem) - 1) % count(self::CORES_DA_ORDEM)];
    }

    /** "1º" numa etiqueta com a cor do agendamento. */
    public static function etiquetaDaOrdem(?int $ordem): HtmlString
    {
        return new HtmlString('<span style="display:inline-block;background:' . static::corDaOrdem($ordem)
            . ';color:#fff;border-radius:999px;padding:0 .55rem;font-weight:600;font-size:.8rem;line-height:1.5rem">' . (int) $ordem . 'º</span>');
    }


    public static function statuses(): array
    {
        return [
            self::STATUS_PENDENTE  => 'Aguardando agendamento',
            self::STATUS_AGENDADO  => 'Agendado',
            self::STATUS_FALHOU    => 'Falhou',
            self::STATUS_CANCELADO => 'Cancelado',
        ];
    }

    public static function coresStatus(): array
    {
        return [
            self::STATUS_PENDENTE  => 'info',
            self::STATUS_AGENDADO  => 'success',
            self::STATUS_FALHOU    => 'danger',
            self::STATUS_CANCELADO => 'warning',
        ];
    }

    /**
     * Mês corrente e os dois seguintes, no formato usado pela coluna competencia (dia 1º).
     */
    public static function competenciasDisponiveis(): array
    {
        $inicio = now()->startOfMonth();

        return collect(range(0, 2))
            ->mapWithKeys(fn(int $i) => [
                $inicio->copy()->addMonths($i)->toDateString() => $inicio->copy()->addMonths($i)->format('m/Y'),
            ])
            ->all();
    }

    public function prestador(): BelongsTo
    {
        return $this->belongsTo(Prestador::class);
    }

    public function capitania(): BelongsTo
    {
        return $this->belongsTo(Capitania::class);
    }

    public function solicitacoes(): HasMany
    {
        return $this->hasMany(SolicitacaoAgendamento::class, 'agendamento_marinha_id');
    }

    public function vagasTotais(): int
    {
        return (int) ($this->capitania?->sisap_vagas_por_agendamento ?? 3);
    }

    /**
     * Horário que este agendamento deve tentar acompanhar (mesma data, horário vizinho): o outro
     * agendamento já marcado do mesmo procurador na capitania e mês, em qualquer ordem (1º ou 2º).
     *
     * Só o procurador comparece (o cliente não vai), então o que importa é ele ter os dois no mesmo
     * dia; em que datas estão os clientes não pesa.
     */
    public function referenciaDeHorario(): ?Carbon
    {
        $referencia = static::query()
            ->whereKeyNot($this->getKey())
            ->where('status', self::STATUS_AGENDADO)
            ->whereNotNull('data_hora')
            ->where('prestador_id', $this->prestador_id)
            ->where('capitania_id', $this->capitania_id)
            ->whereDate('competencia', $this->competencia->toDateString())
            ->orderBy('data_hora')
            ->value('data_hora');

        return $referencia ? Carbon::parse($referencia) : null;
    }
}
