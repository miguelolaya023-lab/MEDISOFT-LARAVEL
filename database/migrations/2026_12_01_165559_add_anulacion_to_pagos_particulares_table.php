<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            // Rebuilding the SQLite table would discard its existing domain triggers and generated column.
            DB::statement('ALTER TABLE pagos_particulares ADD COLUMN motivo_anulacion TEXT NULL');
            DB::statement('ALTER TABLE pagos_particulares ADD COLUMN fecha_anulacion DATETIME NULL');
            DB::statement('ALTER TABLE pagos_particulares ADD COLUMN anulado_por INTEGER NULL REFERENCES users(id) ON DELETE RESTRICT');
        } else {
            Schema::table('pagos_particulares', function (Blueprint $table): void {
                $table->text('motivo_anulacion')->nullable();
                $table->dateTime('fecha_anulacion')->nullable();
                $table->foreignId('anulado_por')->nullable()->constrained('users')->restrictOnDelete();
            });
        }

        $sinDatos = 'NEW.motivo_anulacion IS NULL AND NEW.fecha_anulacion IS NULL AND NEW.anulado_por IS NULL';
        $completa = 'NEW.motivo_anulacion IS NOT NULL AND LENGTH(TRIM(NEW.motivo_anulacion)) > 0 AND NEW.fecha_anulacion IS NOT NULL AND NEW.anulado_por IS NOT NULL';
        foreach (['INSERT', 'UPDATE'] as $evento) {
            // Only rows already annulled before this migration can retain absent metadata.
            $historica = $evento === 'UPDATE'
                ? " OR (OLD.estado = 'ANULADO' AND NEW.estado = 'ANULADO' AND OLD.motivo_anulacion IS NULL AND OLD.fecha_anulacion IS NULL AND OLD.anulado_por IS NULL AND {$sinDatos})"
                : '';
            $valida = "(NEW.estado = 'REGISTRADO' AND {$sinDatos}) OR (NEW.estado = 'ANULADO' AND {$completa}){$historica}";
            $nombre = 'pago_anulacion_'.strtolower($evento);
            if (DB::getDriverName() === 'sqlite') {
                DB::unprepared("CREATE TRIGGER {$nombre} BEFORE {$evento} ON pagos_particulares WHEN NEW.estado IN ('REGISTRADO', 'ANULADO') AND NOT ({$valida})
                    BEGIN SELECT RAISE(ABORT, 'Metadatos de anulación inválidos'); END");
            } else {
                DB::unprepared("CREATE TRIGGER {$nombre} BEFORE {$evento} ON pagos_particulares FOR EACH ROW
                    BEGIN IF NEW.estado IN ('REGISTRADO', 'ANULADO') AND NOT ({$valida}) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Metadatos de anulación inválidos'; END IF; END");
            }
        }
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS pago_anulacion_insert');
        DB::statement('DROP TRIGGER IF EXISTS pago_anulacion_update');
        if (DB::getDriverName() === 'sqlite') {
            foreach (['anulado_por', 'fecha_anulacion', 'motivo_anulacion'] as $columna) {
                DB::statement("ALTER TABLE pagos_particulares DROP COLUMN {$columna}");
            }

            return;
        }

        Schema::table('pagos_particulares', function (Blueprint $table): void {
            $table->dropForeign(['anulado_por']);
            $table->dropColumn(['anulado_por', 'fecha_anulacion', 'motivo_anulacion']);
        });
    }
};
