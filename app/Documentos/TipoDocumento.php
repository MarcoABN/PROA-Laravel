<?php

namespace App\Documentos;

use App\Models\AgendamentoMarinha;
use App\Models\Cliente;
use App\Models\Embarcacao;
use App\Models\Prestador;
use App\Models\SolicitacaoAgendamento;
use Carbon\CarbonInterface;

/**
 * Tipos de documento anexados aos cadastros, conforme a documentação exigida pela NORMAM-211/212 e
 * listada no comprovante de agendamento do SISAP. Cada tipo pertence a um cadastro (onde é anexado).
 */
enum TipoDocumento: string
{
    // Cliente (interessado)
    case Identidade = 'identidade';
    case CpfCnpj = 'cpf_cnpj';
    case ComprovanteResidencia = 'comprovante_residencia';
    case AtoConstitutivo = 'ato_constitutivo';
    case ProvaNacionalidade = 'prova_nacionalidade';

    // Embarcação
    case Tie = 'tie';
    case ProvaPropriedade = 'prova_propriedade';
    case ProvaAquisicaoMotor = 'prova_aquisicao_motor';
    case CatalogoFabricante = 'catalogo_fabricante';
    case RegularizacaoRfb = 'regularizacao_rfb';
    case Dpem = 'dpem';
    case Csn = 'csn';
    case FotoEmbarcacao = 'foto_embarcacao';

    // Procurador
    case IdentidadeProcurador = 'identidade_procurador';

    // Agendamento (SISAP)
    case ComprovanteAgendamento = 'comprovante_agendamento';

    // Serviço do agendamento (um interessado + serviço)
    case Gru = 'gru';
    case ComprovantePagamentoGru = 'comprovante_pagamento_gru';
    case AutorizacaoTransferenciaAssinada = 'autorizacao_transferencia_assinada';
    case FormularioPreenchido = 'formulario_preenchido';
    case ComprovacaoAlteracao = 'comprovacao_alteracao';

    case Outro = 'outro';

    /** Comprovante de residência só vale se emitido há menos de 120 dias. */
    public const PRAZO_COMPROVANTE_RESIDENCIA = 120;

    public function rotulo(): string
    {
        return match ($this) {
            self::Identidade => 'Documento de identificação com foto (RG, CNH...)',
            self::CpfCnpj => 'CPF / cartão CNPJ',
            self::ComprovanteResidencia => 'Comprovante de residência',
            self::AtoConstitutivo => 'Contrato social / estatuto / registro na junta',
            self::ProvaNacionalidade => 'Prova de nacionalidade (estrangeiro)',
            self::Tie => 'TIE / TIEM (cópia)',
            self::ProvaPropriedade => 'Prova de propriedade (nota fiscal, recibo...)',
            self::ProvaAquisicaoMotor => 'Prova de aquisição do motor',
            self::CatalogoFabricante => 'Catálogo / manual / declaração do fabricante',
            self::RegularizacaoRfb => 'Regularização na Receita Federal (importada)',
            self::Dpem => 'DPEM quitado',
            self::Csn => 'Certificado de Segurança da Navegação (CSN)',
            self::FotoEmbarcacao => 'Foto da embarcação',
            self::IdentidadeProcurador => 'Documento de identificação do procurador',
            self::ComprovanteAgendamento => 'Comprovante de agendamento (SISAP)',
            self::Gru => 'GRU',
            self::ComprovantePagamentoGru => 'Comprovante de pagamento da GRU',
            self::AutorizacaoTransferenciaAssinada => 'Autorização de transferência com firmas reconhecidas',
            self::FormularioPreenchido => 'Formulário preenchido (anexo da NORMAM)',
            self::ComprovacaoAlteracao => 'Documentos que comprovam a alteração',
            self::Outro => 'Outro',
        };
    }

    /** Cadastros em que o tipo pode ser anexado. */
    public function donos(): array
    {
        return match ($this) {
            self::Identidade, self::CpfCnpj, self::ComprovanteResidencia, self::AtoConstitutivo,
            self::ProvaNacionalidade => [Cliente::class],
            self::Tie, self::ProvaPropriedade, self::ProvaAquisicaoMotor, self::CatalogoFabricante,
            self::RegularizacaoRfb, self::Dpem, self::Csn, self::FotoEmbarcacao => [Embarcacao::class],
            self::IdentidadeProcurador => [Prestador::class],
            self::ComprovanteAgendamento => [AgendamentoMarinha::class],
            self::Gru, self::ComprovantePagamentoGru, self::AutorizacaoTransferenciaAssinada,
            self::FormularioPreenchido, self::ComprovacaoAlteracao => [SolicitacaoAgendamento::class],
            self::Outro => [Cliente::class, Embarcacao::class, Prestador::class, AgendamentoMarinha::class, SolicitacaoAgendamento::class],
        };
    }

    /** @return array<string, string> valor => rótulo, só os tipos do cadastro informado */
    public static function opcoesPara(string $classeDono): array
    {
        return collect(self::cases())
            ->filter(fn(self $tipo) => in_array($classeDono, $tipo->donos(), true))
            ->mapWithKeys(fn(self $tipo) => [$tipo->value => $tipo->rotulo()])
            ->all();
    }

    public function exigeDataDeEmissao(): bool
    {
        return $this === self::ComprovanteResidencia;
    }

    /** Dias de validade contados da emissão (null: sem prazo pela emissão). */
    public function prazoEmDias(): ?int
    {
        return $this === self::ComprovanteResidencia ? self::PRAZO_COMPROVANTE_RESIDENCIA : null;
    }

    /** Tipos em que faz sentido informar "válido até" (CNH, DPEM, CSN...). */
    public function temValidade(): bool
    {
        return in_array($this, [self::Identidade, self::IdentidadeProcurador, self::Tie, self::Dpem, self::Csn, self::Outro], true);
    }

    /**
     * Entra na impressão da documentação do agendamento. Fotos são entregues em mídia ao órgão:
     * ficam guardadas para uso futuro, mas não vão para o papel.
     */
    public function imprimivel(): bool
    {
        return $this !== self::FotoEmbarcacao;
    }

    /** Até quando o documento vale, pelo prazo da emissão ou pela validade informada (o que vencer antes). */
    public function vencimento(?CarbonInterface $emitidoEm, ?CarbonInterface $validoAte): ?CarbonInterface
    {
        $pelaEmissao = ($emitidoEm && $this->prazoEmDias()) ? $emitidoEm->copy()->addDays($this->prazoEmDias()) : null;

        return collect([$pelaEmissao, $validoAte])->filter()->sortBy(fn($data) => $data->timestamp)->first();
    }
}
