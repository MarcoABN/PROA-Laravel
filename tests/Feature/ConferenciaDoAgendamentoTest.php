<?php

namespace Tests\Feature;

use App\Anexos\Bsade;
use App\Anexos\DeclaracaoResidencia;
use App\Documentos\Conferencia\ConferenciaDoAgendamento;
use App\Documentos\Conferencia\ItemConferido;
use App\Documentos\Conferencia\ServicoConferido;
use App\Documentos\Conferencia\Situacao;
use App\Documentos\TipoDocumento;
use App\Filament\Resources\AgendamentoMarinhaResource\Pages\DocumentosAgendamento;
use App\Models\AgendamentoMarinha;
use App\Models\Capitania;
use App\Models\Cliente;
use App\Models\Embarcacao;
use App\Models\Prestador;
use App\Models\SisapServico;
use App\Models\SolicitacaoAgendamento;
use App\Models\User;
use App\Services\Agendamento\CadastroDoMes;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Conferência da documentação do agendamento. Requer PostgreSQL (veja DocumentosTest):
 * DB_CONNECTION=pgsql DB_DATABASE=proa php artisan test --filter=ConferenciaDoAgendamentoTest
 */
class ConferenciaDoAgendamentoTest extends TestCase
{
    use DatabaseTransactions;

    private const TRANSF_EMB = 'TIE - TRANSFERENCIA DE PROPRIEDADE DE EMBARCACAO - ESPORTE E RECREIO - INSCRITA NA CP/DL/AG';
    private const INSC_EMB = 'TIE (TITULO DE INSCRICAO DE EMBARCACAO) - EMBARCACAO COM COMPRIMENTO IGUAL OU MENOR QUE 12 METROS - INSCRICAO';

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

    private function cliente(string $documento = '52998224725'): Cliente
    {
        return Cliente::create([
            'nome' => 'CLIENTE TESTE', 'cpfcnpj' => $documento, 'cep' => '74000000',
            'logradouro' => 'Rua 1', 'bairro' => 'Centro', 'cidade' => 'Goiânia', 'uf' => 'GO',
        ]);
    }

    private function embarcacao(Cliente $cliente): Embarcacao
    {
        return Embarcacao::create(['cliente_id' => $cliente->id, 'nome_embarcacao' => 'TESTE', 'tipo_embarcacao' => 'LANCHA', 'tipo_atividade' => 'ESPORTE', 'area_navegacao' => 'INTERIOR']);
    }

    private function servico(string $documento, string $servicoSisap, int $n = 1): SolicitacaoAgendamento
    {
        return SolicitacaoAgendamento::create([
            'agendamento_marinha_id' => $this->agendamento->id,
            'prestador_id' => $this->procurador->id,
            'capitania_id' => $this->agendamento->capitania_id,
            'competencia' => '2030-01-01',
            'cliente_documento' => $documento,
            'gru' => '99900000000000000' . $n,
            'sisap_servico_id' => SisapServico::where('descricao_sisap', $servicoSisap)->value('id'),
        ]);
    }

    private function anexar($dono, TipoDocumento $tipo, array $extra = []): void
    {
        Storage::disk('local')->put($caminho = 'documentos/teste/' . uniqid() . '.pdf', 'pdf');
        $dono->documentos()->create(['tipo' => $tipo, 'arquivo' => $caminho] + $extra);
    }

    private function conferido(): ServicoConferido
    {
        return ConferenciaDoAgendamento::servicos(ConferenciaDoAgendamento::carregar($this->agendamento->fresh()))->first();
    }

    private function item(ServicoConferido $conferido, TipoDocumento|string $chave): ItemConferido
    {
        return $conferido->itens->first(fn(ItemConferido $i) => is_string($chave)
            ? $i->exigido->anexo === $chave && $i->exigido->origem->value === 'gerado'
            : $i->exigido->tipo_documento === $chave);
    }

    public function test_vincula_sozinha_a_unica_embarcacao_do_cliente(): void
    {
        $cliente = $this->cliente();
        $embarcacao = $this->embarcacao($cliente);

        $this->assertSame($embarcacao->id, $this->servico($cliente->cpfcnpj, self::TRANSF_EMB)->embarcacao_id);
    }

    public function test_confere_documentos_dos_cadastros_na_data_do_atendimento(): void
    {
        $cliente = $this->cliente();
        $embarcacao = $this->embarcacao($cliente);
        $servico = $this->servico($cliente->cpfcnpj, self::TRANSF_EMB);

        $this->anexar($cliente, TipoDocumento::Identidade, ['valido_ate' => '2031-01-01']);
        $this->anexar($this->procurador, TipoDocumento::IdentidadeProcurador);
        // Emitido em 01/09/2029: vence em 30/12/2029, antes do atendimento (20/01/2030).
        $this->anexar($cliente, TipoDocumento::ComprovanteResidencia, ['emitido_em' => '2029-09-01']);
        $this->anexar($embarcacao, TipoDocumento::Dpem);
        $this->anexar($servico, TipoDocumento::Gru);

        $conferido = $this->conferido();

        $this->assertSame(Situacao::Ok, $this->item($conferido, TipoDocumento::Identidade)->situacao);
        $this->assertSame(Situacao::Ok, $this->item($conferido, TipoDocumento::IdentidadeProcurador)->situacao);
        $this->assertSame(Situacao::Ok, $this->item($conferido, TipoDocumento::Dpem)->situacao);
        $this->assertSame(Situacao::Ok, $this->item($conferido, TipoDocumento::Gru)->situacao);
        $this->assertSame(Situacao::Vencido, $this->item($conferido, TipoDocumento::ComprovanteResidencia)->situacao);
        $this->assertSame(Situacao::Faltando, $this->item($conferido, TipoDocumento::CpfCnpj)->situacao);
        $this->assertSame(Situacao::Faltando, $this->item($conferido, Bsade::class)->situacao);
        $this->assertSame(Situacao::Opcional, $this->item($conferido, TipoDocumento::Csn)->situacao);
        // Fotos vão em mídia: a falta não é pendência.
        $this->assertSame(Situacao::Entrega, $this->item($conferido, TipoDocumento::FotoEmbarcacao)->situacao);

        // Comprovante de residência vencido: a declaração de residência gerada entra no lugar.
        $servico->documentos()->create(['tipo' => TipoDocumento::FormularioPreenchido, 'anexo' => DeclaracaoResidencia::class, 'arquivo' => 'x.pdf']);
        $servico->documentos()->create(['tipo' => TipoDocumento::FormularioPreenchido, 'anexo' => Bsade::class, 'arquivo' => 'y.pdf']);

        $conferido = $this->conferido();
        $this->assertSame(Situacao::Substituido, $this->item($conferido, TipoDocumento::ComprovanteResidencia)->situacao);
        $this->assertSame(Situacao::Ok, $this->item($conferido, Bsade::class)->situacao);
    }

    public function test_procuracao_e_procurador_sao_obrigatorios(): void
    {
        $this->servico($this->cliente()->cpfcnpj, self::TRANSF_EMB);

        $conferido = $this->conferido();
        $this->assertSame(Situacao::Faltando, $this->item($conferido, TipoDocumento::IdentidadeProcurador)->situacao);
        $this->assertSame(Situacao::Faltando, $this->item($conferido, \App\Anexos\Procuracao::class)->situacao);
    }

    public function test_pessoa_juridica_pede_contrato_social_e_avisa_documento_de_outro_tipo(): void
    {
        $empresa = $this->cliente('11222333000181');
        $this->servico($empresa->cpfcnpj, self::INSC_EMB);
        $this->anexar($empresa, TipoDocumento::CpfCnpj);

        $item = $this->item($this->conferido(), TipoDocumento::Identidade);
        $this->assertSame(Situacao::Faltando, $item->situacao);
        $this->assertSame(TipoDocumento::AtoConstitutivo, $item->tipoParaAnexar);
        $this->assertStringContainsString('Pessoa jurídica: anexe contrato social', $item->observacao);
        $this->assertStringContainsString('CPF / cartão CNPJ', $item->observacao);

        $this->anexar($empresa, TipoDocumento::AtoConstitutivo);
        $this->assertSame(Situacao::Ok, $this->item($this->conferido(), TipoDocumento::Identidade)->situacao);
    }

    public function test_cliente_sem_cadastro_e_pessoa_juridica(): void
    {
        $this->servico('11222333000181', self::INSC_EMB);

        $conferido = $this->conferido();
        $identidade = $this->item($conferido, TipoDocumento::Identidade);

        $this->assertSame(TipoDocumento::AtoConstitutivo, $identidade->tipoParaAnexar);
        $this->assertSame(Situacao::Faltando, $identidade->situacao);
        $this->assertSame('Cliente sem cadastro no PROA', $identidade->observacao);
        $this->assertNull($identidade->donoParaAnexar);
        $this->assertSame('Cadastre o cliente para gerar.', $this->item($conferido, Bsade::class)->formularioImpedido);
    }

    public function test_tela_mostra_a_conferencia_e_anexa_no_cadastro_certo(): void
    {
        $user = new User();
        $user->forceFill(['name' => 'Teste', 'email' => uniqid() . '@example.test', 'password' => bcrypt('x'), 'cpf' => 'teste-' . uniqid(), 'pode_acessar_agendamento' => true])->save();
        $this->actingAs($user);

        $this->agendamento->update(['data_hora' => now()->addDays(10)]);
        $cliente = $this->cliente();
        $this->embarcacao($cliente);
        $outra = $this->embarcacao($cliente); // duas embarcações: não vincula sozinha
        $servico = $this->servico($cliente->cpfcnpj, self::TRANSF_EMB);
        $this->assertNull($servico->embarcacao_id);

        Livewire::test(DocumentosAgendamento::class, ['agendamento' => $this->agendamento->id])
            ->assertOk()
            ->assertSee('CLIENTE TESTE')
            ->assertSee('Embarcação não vinculada')
            ->assertSee('Comprovante de agendamento')
            ->callAction('vincularEmbarcacao', data: ['embarcacao_id' => $outra->id], arguments: ['servico' => $servico->id])
            ->assertHasNoActionErrors()
            ->callAction('anexar', data: [
                'emitido_em' => now()->subDays(5)->toDateString(),
                'arquivo' => [UploadedFile::fake()->create('conta.pdf', 10, 'application/pdf')],
            ], arguments: ['dono' => 'cliente', 'id' => $cliente->id, 'tipo' => TipoDocumento::ComprovanteResidencia->value])
            ->assertHasNoActionErrors()
            ->callAction('anexar', data: [
                'arquivo' => [UploadedFile::fake()->create('comprovante.pdf', 10, 'application/pdf')],
            ], arguments: ['dono' => 'agendamento', 'id' => $this->agendamento->id, 'tipo' => TipoDocumento::ComprovanteAgendamento->value])
            ->assertHasNoActionErrors();

        $this->assertSame($outra->id, $servico->fresh()->embarcacao_id);
        $this->assertSame(TipoDocumento::ComprovanteResidencia, $cliente->documentos()->sole()->tipo);
        $this->assertNotNull(ConferenciaDoAgendamento::comprovanteDoAgendamento($this->agendamento->fresh()->load('documentos')));
        $this->assertSame(Situacao::Ok, $this->item($this->conferido(), TipoDocumento::ComprovanteResidencia)->situacao);
    }

    public function test_nao_anexa_em_cadastro_de_fora_do_agendamento(): void
    {
        $user = new User();
        $user->forceFill(['name' => 'Teste', 'email' => uniqid() . '@example.test', 'password' => bcrypt('x'), 'cpf' => 'teste-' . uniqid(), 'pode_acessar_agendamento' => true])->save();
        $this->actingAs($user);

        $estranho = $this->cliente('11144477735');

        Livewire::test(DocumentosAgendamento::class, ['agendamento' => $this->agendamento->id])
            ->callAction('anexar', data: [
                'arquivo' => [UploadedFile::fake()->create('rg.pdf', 10, 'application/pdf')],
            ], arguments: ['dono' => 'cliente', 'id' => $estranho->id, 'tipo' => TipoDocumento::Identidade->value]);

        $this->assertSame(0, $estranho->documentos()->count());
    }

    public function test_servico_removido_do_cadastro_do_mes_leva_os_documentos(): void
    {
        $this->agendamento->update(['status' => AgendamentoMarinha::STATUS_PENDENTE, 'data_hora' => null]);
        $servico = $this->servico('52998224725', self::TRANSF_EMB);
        $this->anexar($servico, TipoDocumento::Gru);
        $arquivo = $servico->documentos()->value('arquivo');

        CadastroDoMes::excluirAgendamento($this->agendamento);

        $this->assertSame(0, \App\Models\Documento::where('documentavel_type', SolicitacaoAgendamento::class)->where('documentavel_id', $servico->id)->count());
        Storage::disk('local')->assertMissing($arquivo);
    }
}
