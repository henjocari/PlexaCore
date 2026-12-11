<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Genera la URL del PQRS embebido para un NIT (útil para pruebas y para
 * mostrarle a Silogtran cómo debe armarla).
 *
 *   php artisan pqrs:url-embed 900123456
 *   php artisan pqrs:url-embed 900123456 --horas=8
 */
class PqrsUrlEmbedCommand extends Command
{
    protected $signature = 'pqrs:url-embed {nit : NIT del cliente} {--horas= : Horas de vigencia del enlace (opcional)}';

    protected $description = 'Genera el código iframe (ya firmado) de PQRS y cotizaciones para el NIT de un cliente';

    public function handle(): int
    {
        $nit     = preg_replace('/[^0-9\-]/', '', (string) $this->argument('nit'));
        $secreto = \App\Support\FirmaEmbed::clave();
        $params  = ['nit' => $nit];

        if ($this->option('horas')) {
            $params['exp'] = (string) (time() + (int) $this->option('horas') * 3600);
        }

        if ($secreto !== '') {
            $base = isset($params['exp']) ? "{$nit}|{$params['exp']}" : $nit;
            $params['firma'] = hash_hmac('sha256', $base, $secreto);
        } else {
            $this->warn('SILOGTRAN_EMBED_SECRET está vacío: la URL funciona solo con el NIT (no recomendado en producción).');
        }

        $iframe = fn (string $url, string $titulo) =>
            '<iframe src="' . e($url) . '" style="width:100%; height:1400px; border:0;" title="' . $titulo . '"></iframe>';

        $this->newLine();
        $this->info("PQRS (NIT {$nit}) - copie este código en la página del cliente:");
        $this->line($iframe(route('silogtran.pqrs.embed', $params), 'PQRS Plexa'));
        if (\Illuminate\Support\Facades\Route::has('silogtran.cotizaciones.embed')) {
            $this->newLine();
            $this->info("Cotización de tarifas (NIT {$nit}):");
            $this->line($iframe(route('silogtran.cotizaciones.embed', $params), 'Cotizaciones Plexa'));
        }
        $this->newLine();

        return self::SUCCESS;
    }
}
