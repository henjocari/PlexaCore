<?php
 
namespace App\Models;
 
use Illuminate\Database\Eloquent\Model;
 
class ClienteEmbed extends Model
{
    protected $table = 'clientes_embed';
 
    protected $fillable = ['nit', 'nombre', 'token', 'activo'];
 
    protected $casts = [
        'activo'        => 'boolean',
        'ultimo_acceso' => 'datetime',
    ];
}
 