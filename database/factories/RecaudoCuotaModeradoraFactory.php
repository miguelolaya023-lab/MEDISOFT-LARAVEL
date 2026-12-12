<?php

namespace Database\Factories;

use App\Models\RecaudoCuotaModeradora;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<RecaudoCuotaModeradora> */
class RecaudoCuotaModeradoraFactory extends Factory
{
    public function configure(): static
    {
        return $this->afterMaking(function (RecaudoCuotaModeradora $pago): void {
            if ($pago->estado === 'ANULADO') {
                $pago->motivo_anulacion ??= 'Anulación de prueba.';
                $pago->fecha_anulacion ??= now();
                $pago->anulado_por ??= $pago->creado_por;
            }
        });
    }

    public function definition(): array
    {
        return [
            'numero_comprobante' => 'CM-'.Str::ulid(),
            'valor_recaudado' => '10000.00',
            'fecha_recaudo' => now('America/Bogota')->toDateString(),
            'fecha_registro' => now(),
            'metodo_pago' => 'EFECTIVO',
            'estado' => 'REGISTRADO',
            'creado_por' => User::factory(),
            'clave_envio' => (string) Str::uuid(),
            'huella_envio' => str_repeat('0', 64),
        ];
    }
}
