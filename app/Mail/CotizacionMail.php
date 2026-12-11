<?php

namespace App\Mail;

use App\Models\SilogtranCotizacion;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class CotizacionMail extends Mailable
{
    use Queueable, SerializesModels;

    public $cotizacion;
    public $destino; // 'empresa' | 'solicitante' | 'actualizacion'

    public function __construct(SilogtranCotizacion $cotizacion, string $destino = 'empresa')
    {
        $this->cotizacion = $cotizacion;
        $this->destino = $destino;
    }

    public function build()
    {
        $c = $this->cotizacion;

        $asunto = match ($this->destino) {
            'solicitante'   => "✅ Recibimos tu solicitud de cotización · Radicado {$c->radicado}",
            'actualizacion' => "🔔 Tu cotización {$c->radicado} fue actualizada",
            default         => "📩 Nueva solicitud de cotización · {$c->empresa} · {$c->origen} → {$c->destino} · {$c->radicado}",
        };

        $mail = $this->subject($asunto)->view('emails.cotizacion');

        // Servicio al Cliente puede responder directo al solicitante
        if ($this->destino === 'empresa') {
            $mail->replyTo($c->email, $c->nombre);
        }

        return $mail;
    }
}
