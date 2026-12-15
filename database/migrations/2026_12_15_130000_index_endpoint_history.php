<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dominios', function (Blueprint $table) {
            $table->index(['lista_id', 'created_at'], 'dominios_lista_criacao_idx');
            $table->index(['lista_id', 'ativo', 'updated_at'], 'dominios_lista_remocao_idx');
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->index(['target_type', 'target_id', 'id'], 'audit_logs_target_recent_idx');
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex('audit_logs_target_recent_idx');
        });

        Schema::table('dominios', function (Blueprint $table) {
            $table->dropIndex('dominios_lista_remocao_idx');
            $table->dropIndex('dominios_lista_criacao_idx');
        });
    }
};
