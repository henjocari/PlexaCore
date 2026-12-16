<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Si ya la creaste con bd/clientes_embed.sql, no hace nada
        if (Schema::hasTable('clientes_embed')) {
            return;
        }

        Schema::create('clientes_embed', function (Blueprint $table) {
            $table->id();
            $table->string('nit', 20)->unique();
            $table->string('nombre')->nullable();
            $table->string('token', 64)->unique();
            $table->boolean('activo')->default(true);
            $table->timestamp('ultimo_acceso')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        // No se borra: guarda el registro de accesos de los clientes
    }
};
