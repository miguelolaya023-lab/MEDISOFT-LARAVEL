<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use Illuminate\Database\Query\Builder;

final class TotalMonetario
{
    public static function sumar(Builder $consulta, string $columna): string
    {
        if ($consulta->getConnection()->getDriverName() !== 'sqlite') {
            return (string) BigDecimal::of($consulta->sum($columna))->toScale(2);
        }

        $importe = $consulta->getGrammar()->wrap($columna);
        $total = BigDecimal::zero();
        foreach ($consulta->selectRaw("CAST($importe AS TEXT) AS importe")->cursor() as $fila) {
            $total = $total->plus($fila->importe);
        }

        return (string) $total->toScale(2);
    }
}
