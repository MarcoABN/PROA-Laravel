<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Arquivos anexados aos cadastros (cliente, embarcação, procurador) e ao agendamento/serviço do SISAP,
     * para montar a documentação entregue na Capitania. Os arquivos ficam no disco privado (local).
     */
    public function up(): void
    {
        Schema::create('documentos', function (Blueprint $table) {
            $table->id();
            $table->morphs('documentavel');
            $table->string('tipo', 50); // App\Documentos\TipoDocumento
            $table->string('descricao')->nullable();
            $table->string('arquivo');
            $table->string('nome_original')->nullable();
            $table->date('emitido_em')->nullable();
            $table->date('valido_ate')->nullable();
            $table->text('observacoes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['documentavel_type', 'documentavel_id', 'tipo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documentos');
    }
};
