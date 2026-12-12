<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SoporteTramiteEps extends Model
{
    public const TIPOS = ['AUTORIZACION' => 'Soporte de autorización', 'OTRO' => 'Otro soporte'];

    public $timestamps = false;

    protected $table = 'soportes_tramite_eps';

    protected $fillable = ['tipo_soporte', 'nombre_archivo', 'ruta_privada', 'mime_type', 'tamano_bytes', 'sha256', 'observacion', 'fecha_carga', 'creado_por'];

    protected $hidden = ['ruta_privada', 'sha256'];

    protected function casts(): array
    {
        return ['fecha_carga' => 'datetime', 'nombre_archivo' => 'encrypted', 'observacion' => 'encrypted'];
    }
}
