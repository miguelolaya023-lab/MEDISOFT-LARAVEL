<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DecisionTramiteEps extends Model
{
    public $timestamps = false;

    protected $table = 'decisiones_tramite_eps';

    protected $fillable = ['estado_anterior', 'estado_nuevo', 'observacion', 'fecha_decision', 'creado_por'];

    protected function casts(): array
    {
        return ['observacion' => 'encrypted', 'fecha_decision' => 'datetime'];
    }
}
