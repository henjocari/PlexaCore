<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SilogtranCotizacion extends Model
{
    protected $table = 'silogtran_cotizaciones';

    protected $fillable = [
        'radicado',
        'nit_cliente',
        'empresa',
        'nombre',
        'email',
        'celular',
        'origen',
        'destino',
        'ruta',
        'observaciones',
        'estado',
        'respuesta',
        'user_id',
    ];

    public const ESTADOS = ['Radicado', 'En Gestion', 'Cotizado', 'Cerrado'];

    public function getEstadoTextoAttribute(): string
    {
        return $this->estado === 'En Gestion' ? 'En gestión' : $this->estado;
    }
}
