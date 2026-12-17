<?php

namespace Tests\Feature;

use App\Documentos\FormulariosNormam;
use App\Documentos\OrigemDocumento;
use App\Documentos\TipoDocumento;
use App\Filament\Resources\SisapServicoResource\Pages\EditSisapServico;
use App\Models\SisapServico;
use App\Models\SisapServicoDocumento;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Lista de documentos por serviço do SISAP. Requer PostgreSQL (veja DocumentosTest):
 * DB_CONNECTION=pgsql DB_DATABASE=proa php artisan test --filter=DocumentacaoDosServicosSisapTest
 */
class DocumentacaoDosServicosSisapTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'pgsql') {
            $this->markTestSkipped('Requer PostgreSQL (DB_CONNECTION=pgsql).');
        }
    }

    public function test_servicos_dos_comprovantes_tem_a_documentacao_preenchida(): void
    {
        $esperado = [
            'TIE - TRANSFERENCIA DE PROPRIEDADE DE EMBARCACAO - ESPORTE E RECREIO - INSCRITA NA CP/DL/AG' => 16,
            'TIE - TRANSFERENCIA DE PROPRIEDADE DE MOTO AQUATICA - INSCRITA NA CP/DL/AG' => 12,
            'TIE (TITULO DE INSCRICAO DE EMBARCACAO) - EMBARCACAO COM COMPRIMENTO IGUAL OU MENOR QUE 12 METROS - INSCRICAO' => 14,
        ];

        foreach ($esperado as $descricao => $total) {
            $servico = SisapServico::where('descricao_sisap', $descricao)->first();
            $this->assertNotNull($servico, $descricao);
            $this->assertSame($total, $servico->documentosExigidos()->count(), $descricao);
        }
    }

    public function test_cada_item_aponta_para_tipo_e_formulario_que_existem_no_cadastro_certo(): void
    {
        $itens = SisapServicoDocumento::all();
        $this->assertNotEmpty($itens);

        foreach ($itens as $item) {
            $rotulo = "#{$item->id} {$item->descricao}";
            $dono = $item->origem->classeDono();

            if ($dono) {
                $this->assertNotNull($item->tipo_documento, $rotulo);
                $this->assertContains($dono, $item->tipo_documento->donos(), $rotulo);
                if ($item->tipo_documento_pj) {
                    $this->assertContains($dono, $item->tipo_documento_pj->donos(), $rotulo);
                }
            } else {
                $this->assertNull($item->tipo_documento, $rotulo);
            }

            if ($item->origem === OrigemDocumento::Gerado) {
                $this->assertTrue(FormulariosNormam::existe($item->anexo), $rotulo);
            } elseif ($item->anexo) {
                $this->assertTrue(FormulariosNormam::existe($item->anexo), $rotulo);
            }
        }
    }

    public function test_comprovante_de_residencia_e_substituido_pela_declaracao_da_normam_do_servico(): void
    {
        $residencia = fn(string $descricao) => SisapServico::where('descricao_sisap', $descricao)->first()
            ->documentosExigidos->firstWhere('tipo_documento', TipoDocumento::ComprovanteResidencia);

        $embarcacao = $residencia('TIE - TRANSFERENCIA DE PROPRIEDADE DE EMBARCACAO - ESPORTE E RECREIO - INSCRITA NA CP/DL/AG');
        $moto = $residencia('TIE - TRANSFERENCIA DE PROPRIEDADE DE MOTO AQUATICA - INSCRITA NA CP/DL/AG');

        $this->assertSame(\App\Anexos\DeclaracaoResidencia::class, $embarcacao->anexo); // 2-G, NORMAM-211
        $this->assertTrue($embarcacao->anexo_substitui);
        $this->assertSame(\App\Anexos\Anexo1C::class, $moto->anexo);                   // 1-C, NORMAM-212
        $this->assertTrue($moto->anexo_substitui);
    }

    public function test_identificacao_de_pessoa_juridica_usa_o_ato_constitutivo(): void
    {
        $item = SisapServicoDocumento::where('tipo_documento', TipoDocumento::Identidade->value)->firstOrFail();

        $this->assertSame(TipoDocumento::Identidade, $item->tipoPara('529.982.247-25'));
        $this->assertSame(TipoDocumento::AtoConstitutivo, $item->tipoPara('62.670.829/0001-59'));
    }

    public function test_tela_abre_servico_com_a_lista_preenchida(): void
    {
        $user = new User();
        $user->forceFill(['name' => 'Teste', 'email' => uniqid() . '@example.test', 'password' => bcrypt('x'), 'cpf' => 'teste-' . uniqid(), 'pode_acessar_agendamento' => true])->save();
        $this->actingAs($user);

        $servico = SisapServico::where('descricao_sisap', 'TIE - TRANSFERENCIA DE PROPRIEDADE DE EMBARCACAO - ESPORTE E RECREIO - INSCRITA NA CP/DL/AG')->firstOrFail();

        Livewire::test(EditSisapServico::class, ['record' => $servico->getKey()])
            ->assertOk()
            ->assertSee('Autorização para transferência de propriedade')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(16, $servico->documentosExigidos()->count());
    }

    public function test_tela_do_servico_edita_a_lista(): void
    {
        $user = new User();
        $user->forceFill(['name' => 'Teste', 'email' => uniqid() . '@example.test', 'password' => bcrypt('x'), 'cpf' => 'teste-' . uniqid(), 'pode_acessar_agendamento' => true])->save();
        $this->actingAs($user);

        $servico = SisapServico::create(['sigla' => 'Teste · Serviço', 'descricao_sisap' => 'SERVICO DE TESTE']);

        Livewire::test(EditSisapServico::class, ['record' => $servico->getKey()])
            ->assertOk()
            ->set('data.documentosExigidos', [
                'item-1' => ['descricao' => 'DPEM', 'origem' => 'embarcacao', 'obrigatorio' => true, 'tipo_documento' => 'dpem', 'tipo_documento_pj' => null, 'anexo' => null, 'anexo_substitui' => false],
                'item-2' => ['descricao' => 'Requerimento', 'origem' => 'gerado', 'obrigatorio' => true, 'tipo_documento' => null, 'tipo_documento_pj' => null, 'anexo' => \App\Anexos\RequerimentoServico::class, 'anexo_substitui' => false],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $itens = $servico->documentosExigidos()->get();
        $this->assertSame(['DPEM', 'Requerimento'], $itens->pluck('descricao')->all());
        $this->assertSame(TipoDocumento::Dpem, $itens[0]->tipo_documento);
        $this->assertSame([1, 2], $itens->pluck('ordem')->all());
    }
}
