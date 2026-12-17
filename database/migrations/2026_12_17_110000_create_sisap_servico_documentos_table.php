<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Documentação exigida por serviço do SISAP (rodapé do comprovante de agendamento), com a origem de
     * cada documento no sistema. Base do checklist e da impressão do agendamento.
     */
    public function up(): void
    {
        Schema::create('sisap_servico_documentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sisap_servico_id')->constrained('sisap_servicos')->cascadeOnDelete();
            $table->unsignedSmallInteger('ordem')->default(0);
            $table->text('descricao');
            $table->boolean('obrigatorio')->default(true);
            $table->string('origem', 20);
            $table->string('tipo_documento', 50)->nullable();
            $table->string('tipo_documento_pj', 50)->nullable();
            $table->string('anexo')->nullable();
            $table->boolean('anexo_substitui')->default(false);
            $table->timestamps();

            $table->index(['sisap_servico_id', 'ordem']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sisap_servico_documentos');
    }
};
