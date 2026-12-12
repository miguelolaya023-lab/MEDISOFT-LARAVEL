<?php

namespace App\Models;

use Database\Factories\RecaudoCuotaModeradoraFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecaudoCuotaModeradora extends Model
{
    /** @use HasFactory<RecaudoCuotaModeradoraFactory> */
    use HasFactory;

    public const METODOS = PagoParticular::METODOS;

    protected $table = 'recaudos_cuota_moderadora';

    public $timestamps = false;

    protected $fillable = [
        'numero_comprobante', 'valor_recaudado', 'fecha_recaudo', 'fecha_registro', 'metodo_pago',
        'observacion', 'estado', 'creado_por', 'clave_envio', 'huella_envio',
    ];

    protected $hidden = ['observacion', 'clave_envio', 'huella_envio', 'motivo_anulacion'];

    protected function casts(): array
    {
        return [
            'valor_recaudado' => 'decimal:2', 'fecha_recaudo' => 'date',
            'fecha_registro' => 'datetime', 'observacion' => 'encrypted', 'motivo_anulacion' => 'encrypted', 'fecha_anulacion' => 'datetime',
        ];
    }

    public function liquidacion(): BelongsTo
    {
        return $this->belongsTo(Liquidacion::class);
    }

    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }
}
