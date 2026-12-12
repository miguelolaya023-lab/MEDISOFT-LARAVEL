<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\DB;

trait UsaMysqlSprintCuatro
{
    protected function comprobarMysqlSprintCuatro(): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Requiere MySQL privado de pruebas del Sprint 4.');
        }

        $directorio = getenv('MEDISOFT_S4_MYSQL_QA_DIR');
        $this->assertTrue(app()->environment('testing'));
        $this->assertFalse(app()->configurationIsCached());
        $this->assertMatchesRegularExpression('/^medisoft_s4_test_(finanzas|consulta|tramites|integracion)$/D', $db->getDatabaseName());
        $this->assertNotEmpty($directorio);
        $this->assertSame(realpath($directorio), $directorio);
        $this->assertSame($directorio.'/mysql.sock', $db->getConfig('unix_socket'));
        $identidad = $db->selectOne('SELECT DATABASE() AS esquema, @@socket AS socket, @@skip_networking AS privado, @@datadir AS datos, @@transaction_isolation AS aislamiento');
        $this->assertSame($db->getDatabaseName(), $identidad->esquema);
        $this->assertSame($directorio.'/mysql.sock', $identidad->socket);
        $this->assertSame($directorio.'/data/', $identidad->datos);
        $this->assertSame(1, (int) $identidad->privado);
        $this->assertSame('REPEATABLE-READ', $identidad->aislamiento);
    }
}
