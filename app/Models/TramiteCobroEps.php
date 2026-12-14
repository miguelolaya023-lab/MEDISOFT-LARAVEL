<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TramiteCobroEps extends Model
{
    public const FORMATO_RADICADO = 'regex:/\A[A-Z0-9][A-Z0-9_.\/-]*\z/';

    public static function normalizarNumero(string $numero): string
    {
        return strtoupper(trim($numero));
    }

    public $timestamps = false;

    protected $table = 'tramites_cobro_eps';

    protected $fillable = ['numero_tramite', 'atencion_medica_id', 'eps_id', 'estado', 'fecha_creacion', 'creado_por', 'numero_radicado', 'fecha_radicacion'];

    protected $attributes = ['estado' => 'PENDIENTE'];

    protected function casts(): array
    {
        return ['fecha_creacion' => 'datetime', 'fecha_radicacion' => 'date'];
    }

    public function liquidacion(): BelongsTo
    {
        return $this->belongsTo(Liquidacion::class, 'atencion_medica_id', 'atencion_medica_id');
    }

    public function soportes(): HasMany
    {
        return $this->hasMany(SoporteTramiteEps::class, 'tramite_id');
    }

    public function decisiones(): HasMany
    {
        return $this->hasMany(DecisionTramiteEps::class, 'tramite_id')->orderBy('id');
    }

    /** @return list<string> */
    public function estadosSiguientes(): array
    {
        return match ($this->estado) {
            'RADICADO' => ['ACEPTADO', 'RECHAZADO'],
            'ACEPTADO', 'RECHAZADO' => ['CERRADO'],
            default => [],
        };
    }
}
