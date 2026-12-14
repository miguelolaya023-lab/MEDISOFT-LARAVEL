<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CircuitoFinanciero;
use Tests\Concerns\UsaMysqlSprintCuatro;
use Tests\TestCase;

class SprintCuatroCircuitoFinancieroTest extends TestCase
{
    use CircuitoFinanciero;
    use RefreshDatabase, UsaMysqlSprintCuatro;

    protected function beforeRefreshingDatabase(): void
    {
        if (DB::getDriverName() === 'mysql') {
            $this->comprobarMysqlSprintCuatro();
            $this->assertSame('medisoft_s4_test_integracion', DB::getDatabaseName());

            return;
        }

        $this->assertTrue(app()->environment('testing'));
        $this->assertFalse(app()->configurationIsCached());
        $this->assertSame('sqlite', DB::getDriverName());
        $this->assertSame(':memory:', DB::getDatabaseName());
    }

    public function test_circuitos_de_una_paciente_con_pago_particular_cuotas_positiva_exenta_y_pendiente(): void
    {
        $this->ejecutarCircuitoFinanciero();
    }
}
