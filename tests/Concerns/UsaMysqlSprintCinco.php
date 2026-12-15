<?php

namespace Tests\Concerns;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

trait UsaMysqlSprintCinco
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertFalse(app()->configurationIsCached());
        $db = DB::connection();
        if ($db->getDriverName() === 'sqlite') {
            $this->assertSame(':memory:', $db->getDatabaseName());
            $this->assertSame('', $db->getPdo()->query('pragma database_list')->fetchObject()->file);

            return;
        }
        $this->assertSame('mysql', $db->getDriverName());
        $identidad = $db->selectOne('SELECT DATABASE() AS esquema, @@socket AS socket, @@skip_networking AS privado, @@datadir AS datos, @@transaction_isolation AS aislamiento');
        $this->assertMatchesRegularExpression('/^medisoft_s5_(informes|exportaciones|integracion|auditoria)$/D', $identidad->esquema);
        $this->assertSame($db->getDatabaseName(), $identidad->esquema);
        $this->assertSame('/var/tmp/medisoft-s5-mysql/s', $identidad->socket);
        $this->assertSame($identidad->socket, $db->getConfig('unix_socket'));
        $this->assertSame('/var/tmp/medisoft-s5-mysql/data/', $identidad->datos);
        $this->assertSame(1, (int) $identidad->privado);
        $this->assertSame('REPEATABLE-READ', $identidad->aislamiento);
    }
}
