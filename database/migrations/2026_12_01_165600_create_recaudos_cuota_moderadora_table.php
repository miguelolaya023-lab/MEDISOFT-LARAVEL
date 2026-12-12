<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recaudos_cuota_moderadora', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('liquidacion_id')->constrained('liquidaciones')->restrictOnDelete();
            $table->string('numero_comprobante', 29)->unique();
            $table->decimal('valor_recaudado', 12, 2);
            $table->date('fecha_recaudo');
            $table->dateTime('fecha_registro');
            $table->string('metodo_pago', 16);
            $table->text('observacion')->nullable();
            $table->string('estado', 12);
            $table->foreignId('creado_por')->constrained('users')->restrictOnDelete();
            $table->text('motivo_anulacion')->nullable();
            $table->dateTime('fecha_anulacion')->nullable();
            $table->foreignId('anulado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->index(['fecha_recaudo', 'id']);
            $table->uuid('clave_envio');
            $table->char('huella_envio', 64);
            $table->unique(['liquidacion_id', 'clave_envio'], 'recaudos_cuota_moderadora_envio_unique');
            $table->unsignedBigInteger('liquidacion_vigente_id')->nullable()
                ->storedAs("CASE WHEN estado = 'REGISTRADO' THEN liquidacion_id ELSE NULL END")
                ->unique('recaudos_cuota_moderadora_vigente_unique');
        });

        if (DB::getDriverName() === 'sqlite') {
            foreach (['INSERT', 'UPDATE'] as $evento) {
                $sufijo = strtolower($evento);
                DB::unprepared("
                    CREATE TRIGGER recaudos_cuota_moderadora_dominio_{$sufijo} BEFORE {$evento} ON recaudos_cuota_moderadora
                    WHEN typeof(NEW.valor_recaudado) NOT IN ('integer', 'real') OR NEW.valor_recaudado <= 0
                        OR NEW.valor_recaudado > 9999999999.99 OR round(NEW.valor_recaudado, 2) <> NEW.valor_recaudado
                        OR NOT ((NEW.estado = 'REGISTRADO' AND NEW.anulado_por IS NULL AND NEW.fecha_anulacion IS NULL AND NEW.motivo_anulacion IS NULL)
                            OR (NEW.estado = 'ANULADO' AND NEW.anulado_por IS NOT NULL AND NEW.fecha_anulacion IS NOT NULL AND NEW.motivo_anulacion IS NOT NULL AND LENGTH(TRIM(NEW.motivo_anulacion)) > 0))
                        OR NEW.metodo_pago NOT IN ('EFECTIVO', 'TRANSFERENCIA', 'TARJETA')
                    BEGIN
                        SELECT RAISE(ABORT, 'Importe, estado o método de pago inválidos');
                    END
                ");
            }

            return;
        }

        DB::statement("
            ALTER TABLE recaudos_cuota_moderadora ADD CONSTRAINT recaudos_cuota_moderadora_dominio_check CHECK (
                valor_recaudado > 0
                AND ((CAST(estado AS BINARY) = 'REGISTRADO' AND anulado_por IS NULL AND fecha_anulacion IS NULL AND motivo_anulacion IS NULL)
                    OR (CAST(estado AS BINARY) = 'ANULADO' AND anulado_por IS NOT NULL AND fecha_anulacion IS NOT NULL AND motivo_anulacion IS NOT NULL AND LENGTH(TRIM(motivo_anulacion)) > 0))
                AND CAST(metodo_pago AS BINARY) IN ('EFECTIVO', 'TRANSFERENCIA', 'TARJETA')
            )
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('recaudos_cuota_moderadora');
    }
};
