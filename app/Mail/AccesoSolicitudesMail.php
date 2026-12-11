<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Enlace de acceso para que el cliente vea sus PQRS y cotizaciones.
 */
class AccesoSolicitudesMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $enlace;
    public int $dias;

    public function __construct(string $enlace, int $dias)
    {
        $this->enlace = $enlace;
        $this->dias = $dias;
    }

    public function build()
    {
        return $this->subject('🔐 Tu enlace para consultar tus solicitudes · Plexa')
            ->view('emails.acceso_solicitudes');
    }
}
