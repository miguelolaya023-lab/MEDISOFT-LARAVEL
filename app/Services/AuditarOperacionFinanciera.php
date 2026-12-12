<?php

namespace App\Services;

use App\Models\Auditoria;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

class AuditarOperacionFinanciera
{
    public static function registrar(User $actor, Model $registro, string $accion, string $descripcion): void
    {
        $auditoria = Auditoria::query()->create([
            'user_id' => $actor->id, 'accion' => $accion, 'entidad' => class_basename($registro),
            'registro_id' => $registro->id, 'fecha_hora' => now(), 'resultado' => 'EXITO', 'descripcion' => $descripcion,
        ]);
        throw_unless($auditoria->exists, RuntimeException::class, 'No se pudo auditar la operación financiera.');
    }
}
