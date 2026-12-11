<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Solicitudes de cotización de tarifas (portal de clientes)
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('silogtran_cotizaciones')) {
            return;
        }

        Schema::create('silogtran_cotizaciones', function (Blueprint $table) {
            $table->id();
            $table->string('radicado', 30)->unique();
            $table->string('nit_cliente', 20)->nullable()->index(); // NIT cuando llega desde el portal (iframe)
            $table->string('empresa', 150);
            $table->string('nombre', 150);
            $table->string('email', 150);
            $table->string('celular', 30);
            $table->string('origen', 120);
            $table->string('destino', 120);
            $table->string('ruta', 255);
            $table->text('observaciones')->nullable();
            $table->string('estado', 20)->default('Radicado'); // Radicado | En Gestion | Cotizado | Cerrado
            $table->text('respuesta')->nullable();
            $table->unsignedBigInteger('user_id')->nullable(); // usuario interno que la radicó
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('silogtran_cotizaciones');
    }
};
