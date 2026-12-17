<?php

use App\Anexos\Anexo1C;
use App\Anexos\Anexo2A;
use App\Anexos\Anexo2B;
use App\Anexos\AutorizacaoTransferencia;
use App\Anexos\AutorizacaoTransferenciaMotoaquatica;
use App\Anexos\Bsade;
use App\Anexos\DeclaracaoResidencia;
use App\Anexos\Procuracao;
use App\Anexos\RequerimentoServico;
use App\Anexos\TermoResponsabilidade;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration {
    /**
     * Documentação dos serviços dos comprovantes de agendamento da CFGO (rodapé "Documentação necessária"),
     * na mesma ordem. Os demais serviços são preenchidos depois, pela tela de Serviços do SISAP.
     *
     * O rodapé do SISAP usa a numeração antiga dos anexos da NORMAM-211 (ex.: "termo de construção 3-D");
     * o formulário apontado é o vigente (3-C, construção/alteração).
     *
     * Linha: [descrição, obrigatório, origem, tipo, tipo PJ, formulário gerado, formulário substitui o documento]
     */
    public function up(): void
    {
        $servicos = DB::table('sisap_servicos')->get()->keyBy(fn($s) => $this->chave($s->descricao_sisap));
        $agora = now();

        foreach ($this->listas() as $descricaoSisap => $itens) {
            $servico = $servicos->get($this->chave($descricaoSisap));

            // Serviço não cadastrado neste banco, ou lista já preenchida à mão: não mexe.
            if (!$servico || DB::table('sisap_servico_documentos')->where('sisap_servico_id', $servico->id)->exists()) {
                continue;
            }

            foreach (array_values($itens) as $i => [$descricao, $obrigatorio, $origem, $tipo, $tipoPj, $anexo, $substitui]) {
                DB::table('sisap_servico_documentos')->insert([
                    'sisap_servico_id' => $servico->id,
                    'ordem' => ($i + 1) * 10,
                    'descricao' => $descricao,
                    'obrigatorio' => $obrigatorio,
                    'origem' => $origem,
                    'tipo_documento' => $tipo,
                    'tipo_documento_pj' => $tipoPj,
                    'anexo' => $anexo,
                    'anexo_substitui' => $substitui,
                    'created_at' => $agora,
                    'updated_at' => $agora,
                ]);
            }
        }
    }

    public function down(): void
    {
        $servicos = DB::table('sisap_servicos')->get()->keyBy(fn($s) => $this->chave($s->descricao_sisap));
        $ids = collect(array_keys($this->listas()))->map(fn($d) => $servicos->get($this->chave($d))?->id)->filter();

        DB::table('sisap_servico_documentos')->whereIn('sisap_servico_id', $ids)->delete();
    }

    private function listas(): array
    {
        $item = fn(string $descricao, bool $obrigatorio, string $origem, ?string $tipo = null, ?string $tipoPj = null, ?string $anexo = null, bool $substitui = false)
            => [$descricao, $obrigatorio, $origem, $tipo, $tipoPj, $anexo, $substitui];

        // Itens comuns aos serviços da NORMAM-211.
        $requerimento211 = fn(string $texto = 'Requerimento do interessado (Anexo 2-C da NORMAM-211)')
            => $item($texto, true, 'gerado', null, null, RequerimentoServico::class);
        $procuracao = $item('Procuração', false, 'gerado', null, null, Procuracao::class);
        $identidadeProcurador = $item('Documento oficial de identificação do procurador, com foto e dentro da validade (cópia simples)', false, 'procurador', 'identidade_procurador');
        $identidade211 = $item('Documento oficial de identificação com foto, dentro da validade (pessoa física) ou registro na junta comercial, estatuto ou contrato social (pessoa jurídica) (cópia simples)', true, 'cliente', 'identidade', 'ato_constitutivo');
        $residencia211 = $item('Comprovante de residência com CEP, em nome do interessado, emitido há menos de 120 dias (ou contrato de locação), ou declaração de residência assinada', true, 'cliente', 'comprovante_residencia', null, DeclaracaoResidencia::class, true);
        $tieOriginal = $item('TIE/TIEM original', true, 'entrega');
        $dpemComAnteriores = $item('DPEM quitado (cópia simples) do ano corrente e dos anos anteriores dentro da validade do TIE', true, 'embarcacao', 'dpem');
        $fotos = $item('Duas fotos coloridas da embarcação gravadas em mídia: popa e través, uma mostrando o número de inscrição', true, 'embarcacao', 'foto_embarcacao');
        $gru = fn(string $servico) => [
            $item("GRU referente ao serviço de {$servico}, exceto órgãos públicos (cópia simples)", true, 'servico', 'gru'),
            $item('Comprovante de pagamento da GRU', true, 'servico', 'comprovante_pagamento_gru'),
        ];

        return [
            'TIE - TRANSFERENCIA DE PROPRIEDADE DE EMBARCACAO - ESPORTE E RECREIO - INSCRITA NA CP/DL/AG' => [
                $requerimento211(),
                $procuracao,
                $identidadeProcurador,
                $identidade211,
                $item('CPF (pessoa física) ou CNPJ (pessoa jurídica) (cópia autenticada ou simples com apresentação do original)', true, 'cliente', 'cpf_cnpj'),
                $residencia211,
                $item('BADE/BSADE preenchido (conforme o caso)', true, 'gerado', null, null, Bsade::class),
                $tieOriginal,
                $item('Termo de responsabilidade para transferência de propriedade, em duas vias (embarcações maiores que 12 m e menores que 24 m)', false, 'servico', 'formulario_preenchido'),
                $item('Prova de nacionalidade do proprietário (estrangeiro)', false, 'cliente', 'prova_nacionalidade'),
                $item('Autorização para transferência de propriedade, constante do TIE/TIEM, com firmas do comprador e do vendedor reconhecidas por autenticidade', true, 'servico', 'autorizacao_transferencia_assinada', null, AutorizacaoTransferencia::class),
                $item('Certificado de Segurança da Navegação (CSN), só para embarcações maiores que 24 m', false, 'embarcacao', 'csn'),
                $fotos,
                $dpemComAnteriores,
                ...$gru('transferência de propriedade'),
            ],

            'TIE - TRANSFERENCIA DE PROPRIEDADE DE MOTO AQUATICA - INSCRITA NA CP/DL/AG' => [
                $item('Requerimento do interessado (Anexo 2-A da NORMAM-212)', true, 'gerado', null, null, Anexo2A::class),
                $item('TIE original', true, 'entrega'),
                $item('Autorização para transferência de propriedade, constante do TIE, com firmas do comprador e do vendedor reconhecidas por autenticidade', true, 'servico', 'autorizacao_transferencia_assinada', null, AutorizacaoTransferenciaMotoaquatica::class),
                $item('Boletim de Dados de Moto Aquática (BDMOTO), em duas vias (Anexo 2-B da NORMAM-212)', true, 'gerado', null, null, Anexo2B::class),
                $item('Procuração', false, 'gerado', null, null, Procuracao::class),
                $item('Documento oficial de identificação do procurador, com foto, dentro da validade', false, 'procurador', 'identidade_procurador'),
                $item('Comprovante de residência com CEP, em nome do interessado, emitido há menos de 120 dias (ou contrato de locação), ou declaração de residência assinada (Anexo 1-C da NORMAM-212)', true, 'cliente', 'comprovante_residencia', null, Anexo1C::class, true),
                $item('Documento oficial de identificação com foto, dentro da validade (cópia simples)', true, 'cliente', 'identidade', 'ato_constitutivo'),
                $item('Duas fotografias coloridas da moto aquática gravadas em mídia: popa e través', true, 'embarcacao', 'foto_embarcacao'),
                $dpemComAnteriores,
                ...$gru('transferência de propriedade de moto aquática'),
            ],

            'TIE (TITULO DE INSCRICAO DE EMBARCACAO) - EMBARCACAO COM COMPRIMENTO IGUAL OU MENOR QUE 12 METROS - INSCRICAO' => [
                $requerimento211('Requerimento do interessado'),
                $procuracao,
                $identidadeProcurador,
                $identidade211,
                $residencia211,
                $item('Boletim Simplificado de Atualização de Embarcações (BSADE), em duas vias (Anexo 2-B da NORMAM-211)', true, 'gerado', null, null, Bsade::class),
                $item('Prova de propriedade, conforme a forma de aquisição (item 0208 da NORMAM-211)', true, 'embarcacao', 'prova_propriedade'),
                $item('Prova de aquisição do motor (só quando a potência for acima de 50 HP)', false, 'embarcacao', 'prova_aquisicao_motor'),
                $item('Título de aquisição e comprovante de regularização na Receita Federal (embarcação importada)', false, 'embarcacao', 'regularizacao_rfb'),
                $item('DPEM quitado (cópia simples)', true, 'embarcacao', 'dpem'),
                $item('Catálogo/manual ou declaração do fabricante ou do responsável técnico com as principais características (lotação, motorização, comprimento, boca...); se construída pelo interessado, termo de responsabilidade de construção/alteração', true, 'embarcacao', 'catalogo_fabricante', null, TermoResponsabilidade::class, true),
                $item('Duas fotos coloridas da embarcação gravadas em mídia: popa e través', true, 'embarcacao', 'foto_embarcacao'),
                ...$gru('inscrição de embarcação e emissão do TIE'),
            ],

            // No comprovante: "EMBARCACOES INSCRITAS NAS CP/DL/AG - ALTERACAO DE CARACTERISTICAS DA EMBARCACAO..."
            'TIE - ALTERACAO DE CARACTERISTICAS, ALTERACAO DA RAZAO SOCIAL OU MUDANCA DE ENDERECO DO PROPRIETARIO - EMBARCACAO INSCRITA NAS CP/DL/AG' => [
                $requerimento211('Requerimento do interessado'),
                $procuracao,
                $identidadeProcurador,
                $identidade211,
                $residencia211,
                $item('BADE/BSADE com as devidas alterações', true, 'gerado', null, null, Bsade::class),
                $tieOriginal,
                $item('Certificado de Segurança da Navegação (CSN) ou termo de responsabilidade (conforme o caso)', true, 'embarcacao', 'csn', null, TermoResponsabilidade::class, true),
                $item('Prova de alteração do ato constitutivo, do registro na junta comercial ou ata da assembleia com a alteração da razão social (conforme o caso)', false, 'cliente', 'ato_constitutivo'),
                $item('Documentos que comprovem a alteração', true, 'servico', 'comprovacao_alteracao'),
                $dpemComAnteriores,
                $fotos,
                ...$gru('alteração de dados cadastrais'),
            ],
        ];
    }

    /** Mesma comparação da extensão (lib.js normalizar). */
    private function chave(string $texto): string
    {
        $texto = preg_replace('/[\x{2010}-\x{2015}\x{2212}]/u', '-', $texto);

        return Str::upper(Str::squish(Str::ascii($texto)));
    }
};
