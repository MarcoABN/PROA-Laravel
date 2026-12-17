<?php

namespace Tests\Feature;

use App\Documentos\Conferencia\ConferenciaDoAgendamento;
use App\Documentos\Impressao\ImpressaoDoAgendamento;
use App\Documentos\TipoDocumento;
use App\Models\AgendamentoMarinha;
use App\Models\Capitania;
use App\Models\Cliente;
use App\Models\Embarcacao;
use App\Models\Prestador;
use App\Models\SisapServico;
use App\Models\SolicitacaoAgendamento;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Impressão da documentação do agendamento. Requer PostgreSQL (veja DocumentosTest):
 * DB_CONNECTION=pgsql DB_DATABASE=proa php artisan test --filter=ImpressaoDoAgendamentoTest
 * A junção de vários PDFs precisa do PDFtk (PDFTK_BINARY); sem ele, esse teste é pulado.
 */
class ImpressaoDoAgendamentoTest extends TestCase
{
    use DatabaseTransactions;

    private AgendamentoMarinha $agendamento;
    private Prestador $procurador;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'pgsql') {
            $this->markTestSkipped('Requer PostgreSQL (DB_CONNECTION=pgsql).');
        }

        Storage::fake('local');

        $this->procurador = Prestador::create(['nome' => 'PROCURADOR TESTE', 'cpfcnpj' => 'teste-' . uniqid(), 'is_procurador' => true]);
        $this->agendamento = AgendamentoMarinha::create([
            'prestador_id' => $this->procurador->id,
            'capitania_id' => Capitania::query()->value('id'),
            'competencia' => '2030-01-01',
            'ordem' => 1,
            'status' => AgendamentoMarinha::STATUS_AGENDADO,
            'data_hora' => '2030-01-20 14:30:00',
            'numero' => '523-000001/2030',
            'chave' => 'TESTE',
        ]);
    }

    private function servico(string $documento, int $n): SolicitacaoAgendamento
    {
        return SolicitacaoAgendamento::create([
            'agendamento_marinha_id' => $this->agendamento->id,
            'prestador_id' => $this->procurador->id,
            'capitania_id' => $this->agendamento->capitania_id,
            'competencia' => '2030-01-01',
            'cliente_documento' => $documento,
            'gru' => '99900000000000000' . $n,
            'sisap_servico_id' => SisapServico::where('descricao_sisap', 'TIE - TRANSFERENCIA DE PROPRIEDADE DE EMBARCACAO - ESPORTE E RECREIO - INSCRITA NA CP/DL/AG')->value('id'),
        ]);
    }

    private function anexar($dono, TipoDocumento $tipo, string $nome, ?string $conteudo = null): void
    {
        $caminho = 'documentos/teste/' . uniqid() . '-' . $nome;
        Storage::disk('local')->put($caminho, $conteudo ?? $this->pdf($nome));
        $dono->documentos()->create(['tipo' => $tipo, 'arquivo' => $caminho, 'nome_original' => $nome]);
    }

    /** PDF mínimo válido com um texto, para conferir a ordem depois de juntar. */
    private function pdf(string $texto): string
    {
        return \Barryvdh\DomPDF\Facade\Pdf::loadHTML('<p>' . e($texto) . '</p>')->output();
    }

    private function png(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8DwHwAFBQIAX8jx0gAAAABJRU5ErkJggg==');
    }

    private function cenario(): array
    {
        $cliente = Cliente::create(['nome' => 'CLIENTE A', 'cpfcnpj' => '52998224725', 'cep' => '74000000', 'logradouro' => 'Rua 1', 'bairro' => 'Centro', 'cidade' => 'Goiânia', 'uf' => 'GO']);
        $embarcacao = Embarcacao::create(['cliente_id' => $cliente->id, 'nome_embarcacao' => 'BARCO', 'tipo_embarcacao' => 'LANCHA', 'tipo_atividade' => 'ESPORTE', 'area_navegacao' => 'INTERIOR']);
        $a = $this->servico('52998224725', 1);
        $b = $this->servico('11222333000181', 2); // sem cadastro

        $this->anexar($this->agendamento, TipoDocumento::ComprovanteAgendamento, 'comprovante.pdf');
        $this->anexar($this->procurador, TipoDocumento::IdentidadeProcurador, 'rg-procurador.pdf');
        $this->anexar($cliente, TipoDocumento::Identidade, 'cnh.png', $this->png());
        $this->anexar($embarcacao, TipoDocumento::Dpem, 'dpem.pdf');
        $this->anexar($embarcacao, TipoDocumento::FotoEmbarcacao, 'foto.png', $this->png());
        $this->anexar($a, TipoDocumento::Gru, 'gru-a.pdf');
        $this->anexar($b, TipoDocumento::Gru, 'gru-b.pdf');

        return [$a, $b];
    }

    public function test_documentos_saem_na_ordem_do_comprovante_sem_fotos(): void
    {
        $this->cenario();

        $nomes = collect((new ImpressaoDoAgendamento($this->agendamento))->documentos())->pluck('nome_original')->all();

        $this->assertSame([
            'comprovante.pdf',
            // Cliente A, na ordem do rodapé: identidade do procurador, identidade, DPEM, GRU (foto fica fora)
            'rg-procurador.pdf', 'cnh.png', 'dpem.pdf', 'gru-a.pdf',
            // Empresa sem cadastro: só o que é do procurador e do serviço
            'rg-procurador.pdf', 'gru-b.pdf',
        ], $nomes);
    }

    /** Um comprovante do SISAP (PDF com texto) com os interessados informados. */
    private function comprovanteSisap(array $interessados): string
    {
        $linhas = collect($interessados)->map(fn($servico, $doc) => '<p>Interessado ' . e("CLIENTE {$doc} - {$doc}") . '</p><p>Serviço(s) Solicitado(s) ' . e($servico) . '</p>')->implode('');

        return \Barryvdh\DomPDF\Facade\Pdf::loadHTML('<p>MARINHA DO BRASIL</p><p>Nº</p><p>523-000001/2030</p><p>Chave</p><p>TESTE</p>'
            . '<p>COMPROVANTE DE AGENDAMENTO ELETRÔNICO</p><p>Data e Hora do Atendimento Domingo, 20 de Janeiro de 2030</p><p>14:30hs</p>'
            . $linhas . '<p>Prezado(a) Usuário(a), será enviada uma pesquisa.</p>')->output();
    }

    public function test_cliente_fora_do_comprovante_nao_vai_na_pasta(): void
    {
        Cache::flush();
        [$a, $b] = $this->cenario();
        $transferencia = $a->servico->descricao_sisap;
        // Só o cliente A foi agendado no SISAP; o comprovante anexado no cenário é trocado pelo lido.
        $this->agendamento->documentos()->delete();
        $this->anexar($this->agendamento, TipoDocumento::ComprovanteAgendamento, 'comprovante.pdf', $this->comprovanteSisap(['529.982.247-25' => $transferencia]));

        $servicos = ConferenciaDoAgendamento::servicos(ConferenciaDoAgendamento::carregar($this->agendamento->fresh()));
        $this->assertTrue($servicos->firstWhere('servico.id', $a->id)->agendado);
        $this->assertTrue($servicos->firstWhere('servico.id', $b->id)->foraDoComprovante());
        $this->assertNull($servicos->firstWhere('servico.id', $a->id)->servicoDiferenteNoComprovante());

        $impressao = new ImpressaoDoAgendamento($this->agendamento->fresh());
        $this->assertSame(['52998224725'], $impressao->pastas()->pluck('documento')->all());
        $this->assertNotContains('gru-b.pdf', collect($impressao->documentos())->pluck('nome_original')->all());
    }

    public function test_anexar_comprovante_confere_clientes_e_preenche_o_agendamento(): void
    {
        Cache::flush();
        [$a, $b] = $this->cenario();
        $this->agendamento->documentos()->delete();
        $this->agendamento->forceFill(['numero' => null, 'chave' => null, 'data_hora' => null])->saveQuietly();
        $user = new User();
        $user->forceFill(['name' => 'Teste', 'email' => uniqid() . '@example.test', 'password' => bcrypt('x'), 'cpf' => 'teste-' . uniqid(), 'pode_acessar_agendamento' => true])->save();
        $this->actingAs($user);

        $arquivo = UploadedFile::fake()->createWithContent('comprovante.pdf', $this->comprovanteSisap(['529.982.247-25' => $a->servico->descricao_sisap]));

        Livewire::test(\App\Filament\Resources\AgendamentoMarinhaResource\Pages\DocumentosAgendamento::class, ['agendamento' => $this->agendamento->id])
            ->callAction('anexar', data: ['arquivo' => [$arquivo]], arguments: ['dono' => 'agendamento', 'id' => $this->agendamento->id, 'tipo' => TipoDocumento::ComprovanteAgendamento->value])
            ->assertHasNoActionErrors()
            ->assertNotified('Comprovante anexado: confira as diferenças')
            ->assertSee('Não consta no comprovante do SISAP')
            ->assertSee('Consta no comprovante');

        $agendamento = $this->agendamento->fresh();
        $this->assertSame('523-000001/2030', $agendamento->numero);
        $this->assertSame('TESTE', $agendamento->chave);
        $this->assertSame('2030-01-20 14:30', $agendamento->data_hora->format('Y-m-d H:i'));
    }

    public function test_le_o_comprovante_do_sisap(): void
    {
        $lido = \App\Documentos\Comprovante\LeitorComprovanteSisap::lerArquivo($this->comprovanteSisap([
            '529.982.247-25' => 'TIE - TRANSFERENCIA DE PROPRIEDADE DE MOTO AQUATICA - INSCRITA NA CP/DL/AG',
            '11.222.333/0001-81' => 'TIE (TITULO DE INSCRICAO DE EMBARCACAO) - MOTO AQUATICA - INSCRICAO',
        ]));

        $this->assertNotNull($lido);
        $this->assertSame('523-000001/2030', $lido->numero);
        $this->assertSame('TESTE', $lido->chave);
        $this->assertSame('2030-01-20 14:30', $lido->dataHora->format('Y-m-d H:i'));
        $this->assertSame(['52998224725', '11222333000181'], array_map(fn($i) => $i->documento, $lido->interessados));
        $this->assertTrue($lido->interessado('11222333000181')->solicitou('TIE (TITULO DE INSCRICAO DE EMBARCACAO) - MOTO AQUATICA - INSCRICAO'));
        $this->assertFalse($lido->interessado('52998224725')->solicitou('TIE (TITULO DE INSCRICAO DE EMBARCACAO) - MOTO AQUATICA - INSCRICAO'));
        $this->assertNull(\App\Documentos\Comprovante\LeitorComprovanteSisap::lerArquivo($this->pdf('outro documento')));
    }

    public function test_imprime_um_cliente_so_sem_o_comprovante(): void
    {
        $this->cenario();

        $impressao = new ImpressaoDoAgendamento($this->agendamento, '529.982.247-25');

        $this->assertSame(['rg-procurador.pdf', 'cnh.png', 'dpem.pdf', 'gru-a.pdf'], collect($impressao->documentos())->pluck('nome_original')->all());
        $this->assertStringContainsString('CLIENTE-A', $impressao->nomeDoArquivo());
    }

    public function test_folha_de_conferencia_tem_uma_pagina_por_cliente(): void
    {
        [$a] = $this->cenario();
        // O cliente A com três serviços: a folha dele fica mais compacta, mas continua numa página.
        foreach (['TIE - ALTERACAO DE CARACTERISTICAS, ALTERACAO DA RAZAO SOCIAL OU MUDANCA DE ENDERECO DO PROPRIETARIO - EMBARCACAO INSCRITA NAS CP/DL/AG',
                  'TIE (TITULO DE INSCRICAO DE EMBARCACAO) - EMBARCACAO COM COMPRIMENTO IGUAL OU MENOR QUE 12 METROS - INSCRICAO'] as $n => $descricao) {
            $outro = $a->replicate();
            $outro->sisap_servico_id = SisapServico::where('descricao_sisap', $descricao)->value('id');
            $outro->gru = '99900000000000009' . $n;
            $outro->saveQuietly();
        }

        $pdf = (new ImpressaoDoAgendamento($this->agendamento))->checklist();

        $this->assertSame(2, preg_match_all('/\/Type\s*\/Page[^s]/', $pdf));
    }

    public function test_checklist_abre_pela_rota(): void
    {
        $this->cenario();
        $user = new User();
        $user->forceFill(['name' => 'Teste', 'email' => uniqid() . '@example.test', 'password' => bcrypt('x'), 'cpf' => 'teste-' . uniqid(), 'pode_acessar_agendamento' => true])->save();

        $resposta = $this->actingAs($user)->get(route('agendamentos.impressao', ['agendamento' => $this->agendamento, 'somente' => 'checklist']));

        $resposta->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $resposta->getContent());
    }

    public function test_sem_permissao_de_agendamento_nao_imprime(): void
    {
        $user = new User();
        $user->forceFill(['name' => 'Teste', 'email' => uniqid() . '@example.test', 'password' => bcrypt('x'), 'cpf' => 'teste-' . uniqid(), 'pode_acessar_agendamento' => false])->save();

        $this->actingAs($user)->get(route('agendamentos.impressao', $this->agendamento))->assertForbidden();
    }

    public function test_imagem_sozinha_vira_pdf_sem_pdftk(): void
    {
        $this->anexar($this->agendamento, TipoDocumento::ComprovanteAgendamento, 'comprovante.png', $this->png());

        $pdf = (new ImpressaoDoAgendamento($this->agendamento))->gerar(comChecklist: false);

        $this->assertStringStartsWith('%PDF', $pdf);
    }

    public function test_junta_checklist_e_documentos_com_pdftk(): void
    {
        exec(escapeshellarg(config('services.pdftk.binary')) . ' --version 2>&1', $saida, $codigo);
        if ($codigo !== 0) {
            $this->markTestSkipped('PDFtk não instalado (informe PDFTK_BINARY).');
        }

        $this->cenario();
        $pdf = (new ImpressaoDoAgendamento($this->agendamento))->gerar();

        $this->assertStringStartsWith('%PDF', $pdf);
        // checklist + 7 documentos, cada um com pelo menos uma página
        $this->assertGreaterThanOrEqual(8, preg_match_all('/\/Type\s*\/Page[^s]/', $pdf));
    }
}
