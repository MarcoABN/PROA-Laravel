<?php

namespace Tests\Feature;

use App\Documentos\TipoDocumento;
use App\Filament\RelationManagers\DocumentosRelationManager;
use App\Filament\Resources\ClienteResource\Pages\EditCliente;
use App\Models\Cliente;
use App\Models\Documento;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * As migrations do projeto são próprias do PostgreSQL. Rode com o banco local, dentro de uma transação
 * desfeita ao final:  DB_CONNECTION=pgsql DB_DATABASE=proa php artisan test --filter=DocumentosTest
 */
class DocumentosTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'pgsql') {
            $this->markTestSkipped('Requer PostgreSQL (DB_CONNECTION=pgsql).');
        }
    }

    private function cliente(): Cliente
    {
        return Cliente::create([
            'nome' => 'Fulano de Tal', 'cpfcnpj' => 'teste-' . uniqid(), 'cep' => '74000000',
            'logradouro' => 'Rua 1', 'bairro' => 'Centro', 'cidade' => 'Goiânia', 'uf' => 'GO',
        ]);
    }

    private function admin(): User
    {
        $user = new User();
        $user->forceFill(['name' => 'Teste', 'email' => uniqid() . '@example.test', 'password' => bcrypt('x')]);
        foreach (['cpf' => 'teste-' . uniqid(), 'is_admin' => true] as $coluna => $valor) {
            if (\Schema::hasColumn('users', $coluna)) {
                $user->{$coluna} = $valor;
            }
        }
        $user->save();

        return $user;
    }

    public function test_anexa_comprovante_de_residencia_no_cliente_exigindo_data_de_emissao(): void
    {
        Storage::fake(Documento::DISCO);
        $this->actingAs($this->admin());
        $cliente = $this->cliente();

        $componente = Livewire::test(DocumentosRelationManager::class, ['ownerRecord' => $cliente, 'pageClass' => EditCliente::class]);

        $componente->callTableAction('create', data: [
            'tipo' => TipoDocumento::ComprovanteResidencia->value,
            'arquivo' => [UploadedFile::fake()->create('conta-de-luz.pdf', 50, 'application/pdf')],
        ])->assertHasTableActionErrors(['emitido_em' => 'required']);

        $componente->callTableAction('create', data: [
            'tipo' => TipoDocumento::ComprovanteResidencia->value,
            'emitido_em' => now()->subDays(10)->toDateString(),
            'arquivo' => [UploadedFile::fake()->create('conta-de-luz.pdf', 50, 'application/pdf')],
        ])->assertHasNoTableActionErrors();

        $documento = $cliente->documentos()->sole();
        $this->assertSame(TipoDocumento::ComprovanteResidencia, $documento->tipo);
        $this->assertSame('conta-de-luz.pdf', $documento->nome_original);
        $this->assertTrue($documento->validoEm());
        Storage::disk(Documento::DISCO)->assertExists($documento->arquivo);

        $this->get(route('documentos.arquivo', $documento))->assertOk();

        $documento->delete();
        Storage::disk(Documento::DISCO)->assertMissing($documento->arquivo);
    }

    public function test_arquivo_nao_abre_sem_login(): void
    {
        Storage::fake(Documento::DISCO);
        $cliente = $this->cliente();
        Storage::disk(Documento::DISCO)->put('documentos/cliente/1/rg.pdf', 'pdf');
        $documento = $cliente->documentos()->create(['tipo' => TipoDocumento::Identidade, 'arquivo' => 'documentos/cliente/1/rg.pdf']);

        $this->get(route('documentos.arquivo', $documento))->assertRedirect();
    }
}
