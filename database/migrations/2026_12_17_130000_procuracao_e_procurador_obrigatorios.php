<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * O escritório sempre atua como despachante: procuração e identidade do procurador são sempre exigidas
 * (o rodapé do SISAP as marca "se aplicável" porque o próprio interessado também pode ir à Capitania).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('sisap_servico_documentos')
            ->where(fn($q) => $q->where('anexo', 'App\\Anexos\\Procuracao')->orWhere('tipo_documento', 'identidade_procurador'))
            ->update(['obrigatorio' => true, 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('sisap_servico_documentos')
            ->where(fn($q) => $q->where('anexo', 'App\\Anexos\\Procuracao')->orWhere('tipo_documento', 'identidade_procurador'))
            ->update(['obrigatorio' => false, 'updated_at' => now()]);
    }
};
