<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

final class PeriodoLocal
{
    public const ZONA = 'America/Bogota';

    /** @param array{fecha_inicial?:?string,fecha_final?:?string} $filtros */
    public static function aplicar(Builder $consulta, string $campo, array $filtros): void
    {
        if (isset($filtros['fecha_inicial'], $filtros['fecha_final'])) {
            $inicio = CarbonImmutable::parse($filtros['fecha_inicial'], self::ZONA);
            $fin = CarbonImmutable::parse($filtros['fecha_final'], self::ZONA)->addDay();
            $consulta->where($campo, '>=', $inicio->utc())->where($campo, '<', $fin->utc());
        }
    }

    public static function mostrar(string $utc): string
    {
        return CarbonImmutable::parse($utc, 'UTC')->timezone(self::ZONA)->format('d/m/Y H:i:s');
    }
}
