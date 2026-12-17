<?php

namespace Tests\Unit;

use App\Documentos\TipoDocumento;
use App\Models\Cliente;
use App\Models\Documento;
use App\Models\Embarcacao;
use App\Models\Prestador;
use Carbon\Carbon;
use Tests\TestCase;

class DocumentoTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function documento(TipoDocumento $tipo, ?string $emitidoEm = null, ?string $validoAte = null): Documento
    {
        return new Documento(['tipo' => $tipo, 'emitido_em' => $emitidoEm, 'valido_ate' => $validoAte]);
    }

    public function test_comprovante_de_residencia_vale_120_dias_da_emissao(): void
    {
        Carbon::setTestNow('2026-12-17');
        $doc = $this->documento(TipoDocumento::ComprovanteResidencia, '2026-09-01');

        $this->assertSame('2026-12-30', $doc->vencimento()->toDateString());
        $this->assertTrue($doc->validoEm());
        $this->assertTrue($doc->validoEm(Carbon::parse('2026-12-30')));
        $this->assertFalse($doc->validoEm(Carbon::parse('2026-12-31')));
    }

    public function test_validade_informada_vence_antes_do_prazo_da_emissao(): void
    {
        $doc = $this->documento(TipoDocumento::ComprovanteResidencia, '2026-09-01', '2026-10-01');

        $this->assertSame('2026-10-01', $doc->vencimento()->toDateString());
    }

    public function test_documento_sem_prazo_nem_validade_vale_sempre(): void
    {
        $doc = $this->documento(TipoDocumento::CpfCnpj);

        $this->assertNull($doc->vencimento());
        $this->assertTrue($doc->validoEm(Carbon::parse('2099-01-01')));
    }

    public function test_cnh_vencida(): void
    {
        Carbon::setTestNow('2026-12-17');

        $this->assertFalse($this->documento(TipoDocumento::Identidade, null, '2026-12-16')->validoEm());
        $this->assertTrue($this->documento(TipoDocumento::Identidade, null, '2026-12-17')->validoEm());
    }

    public function test_tipos_oferecidos_conforme_o_cadastro(): void
    {
        $cliente = TipoDocumento::opcoesPara(Cliente::class);
        $embarcacao = TipoDocumento::opcoesPara(Embarcacao::class);
        $procurador = TipoDocumento::opcoesPara(Prestador::class);

        $this->assertArrayHasKey('comprovante_residencia', $cliente);
        $this->assertArrayNotHasKey('dpem', $cliente);
        $this->assertArrayHasKey('dpem', $embarcacao);
        $this->assertArrayHasKey('foto_embarcacao', $embarcacao);
        $this->assertArrayHasKey('identidade_procurador', $procurador);
        $this->assertArrayHasKey('outro', $procurador);
    }

    public function test_foto_fica_fora_da_impressao(): void
    {
        $this->assertFalse(TipoDocumento::FotoEmbarcacao->imprimivel());
        $this->assertTrue(TipoDocumento::Dpem->imprimivel());
        $this->assertTrue(TipoDocumento::ComprovanteResidencia->exigeDataDeEmissao());
    }
}
