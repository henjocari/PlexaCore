<?php

namespace App\Console\Commands;

use App\Support\FirmaEmbed;
use Illuminate\Console\Command;

/**
 * Genera el código HTML que Silogtran pega en su portal (envía el NIT por POST).
 *
 *   php artisan pqrs:url-embed              (con NIT_DEL_CLIENTE para reemplazar)
 *   php artisan pqrs:url-embed 900123456    (listo para un cliente)
 */
class PqrsUrlEmbedCommand extends Command
{
    protected $signature = 'pqrs:url-embed {nit=NIT_DEL_CLIENTE : NIT del cliente}';

    protected $description = 'Genera el código para mostrar PQRS y cotizaciones en el portal de Silogtran (NIT por POST)';

    public function handle(): int
    {
        $nit = (string) $this->argument('nit');
        if ($nit !== 'NIT_DEL_CLIENTE') {
            $nit = preg_replace('/[^0-9\-]/', '', $nit);
        }

        foreach ([
            'PQRS'         => ['silogtran.pqrs.portal', 'plexaPqrs'],
            'Cotizaciones' => ['silogtran.cotizaciones.portal', 'plexaCotizaciones'],
        ] as $titulo => [$ruta, $id]) {
            $firma = config('silogtran.embed_firma')
                ? "\n  <input type=\"hidden\" name=\"firma\" value=\"" . ($nit === 'NIT_DEL_CLIENTE' ? 'FIRMA' : FirmaEmbed::firmar($nit)) . '">'
                : '';

            $this->line("<!-- {$titulo} -->");
            $this->line("<iframe name=\"{$id}\" style=\"width:100%; height:1400px; border:0;\" title=\"{$titulo} Plexa\"></iframe>");
            $this->line("<form id=\"{$id}Form\" method=\"POST\" action=\"" . route($ruta) . "\" target=\"{$id}\">");
            $this->line("  <input type=\"hidden\" name=\"nit\" value=\"{$nit}\">{$firma}");
            $this->line('</form>');
            $this->line("<script>document.getElementById('{$id}Form').submit();</script>");
            $this->newLine();
        }

        return self::SUCCESS;
    }
}
