<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Conferência dos documentos do agendamento:
     * - o serviço do agendamento passa a apontar a embarcação (documentos e formulários da embarcação);
     * - o documento guarda de qual formulário da NORMAM foi gerado (gerado pelo agendamento e guardado
     *   no serviço, para a impressão usar o PDF já preenchido).
     */
    public function up(): void
    {
        Schema::table('agendamento_solicitacoes', function (Blueprint $table) {
            $table->foreignId('embarcacao_id')->nullable()->after('cliente_id')->constrained('embarcacoes')->nullOnDelete();
        });

        Schema::table('documentos', function (Blueprint $table) {
            $table->string('anexo')->nullable()->after('tipo');
        });
    }

    public function down(): void
    {
        Schema::table('documentos', function (Blueprint $table) {
            $table->dropColumn('anexo');
        });

        Schema::table('agendamento_solicitacoes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('embarcacao_id');
        });
    }
};
