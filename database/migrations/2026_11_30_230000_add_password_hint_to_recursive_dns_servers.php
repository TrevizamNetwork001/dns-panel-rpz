<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recursive_dns_servers', function (Blueprint $table) {
            $table->text('password_hint')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('recursive_dns_servers', function (Blueprint $table) {
            $table->dropColumn('password_hint');
        });
    }
};
