<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tramites_cobro_eps', function (Blueprint $table): void {
            $table->id();
            $table->string('numero_tramite', 30)->unique();
            // La clave única de liquidaciones vincula simultáneamente la atención y su cuota.
            $table->foreignId('atencion_medica_id')->unique()->references('atencion_medica_id')->on('liquidaciones')->restrictOnDelete();
            $table->foreignId('eps_id')->constrained('eps')->restrictOnDelete();
            $table->enum('estado', ['PENDIENTE', 'RADICADO', 'ACEPTADO', 'RECHAZADO', 'CERRADO'])->default('PENDIENTE');
            $table->dateTime('fecha_creacion');
            $table->foreignId('creado_por')->constrained('users')->restrictOnDelete();
            $table->string('numero_radicado', 100)->nullable();
            $table->date('fecha_radicacion')->nullable();
            $table->unique(['eps_id', 'numero_radicado'], 'tramites_eps_radicado_unico');
        });

        $condicion = "(estado = 'PENDIENTE' AND numero_radicado IS NULL AND fecha_radicacion IS NULL)
            OR (estado <> 'PENDIENTE' AND numero_radicado IS NOT NULL AND length(numero_radicado) > 0 AND fecha_radicacion IS NOT NULL)";
        if (DB::getDriverName() === 'sqlite') {
            foreach (['INSERT', 'UPDATE'] as $evento) {
                $fila = strtr($condicion, ['estado' => 'NEW.estado', 'numero_radicado' => 'NEW.numero_radicado', 'fecha_radicacion' => 'NEW.fecha_radicacion']);
                DB::unprepared("CREATE TRIGGER tramite_radicacion_{$evento} BEFORE {$evento} ON tramites_cobro_eps
                    WHEN NOT ({$fila}) BEGIN SELECT RAISE(ABORT, 'Radicación incoherente'); END");
            }
        } else {
            DB::statement("ALTER TABLE tramites_cobro_eps ADD CONSTRAINT tramite_radicacion_check CHECK ({$condicion})");
        }

        Schema::create('soportes_tramite_eps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tramite_id')->constrained('tramites_cobro_eps')->restrictOnDelete();
            $table->string('tipo_soporte', 30);
            $table->text('nombre_archivo');
            $table->string('ruta_privada', 100)->unique();
            $table->string('mime_type', 40);
            $table->unsignedInteger('tamano_bytes');
            $table->char('sha256', 64);
            $table->text('observacion')->nullable();
            $table->dateTime('fecha_carga');
            $table->foreignId('creado_por')->constrained('users')->restrictOnDelete();
        });
        Schema::create('decisiones_tramite_eps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tramite_id')->constrained('tramites_cobro_eps')->restrictOnDelete();
            $table->string('estado_anterior', 16);
            $table->string('estado_nuevo', 16);
            $table->text('observacion')->nullable();
            $table->dateTime('fecha_decision');
            $table->foreignId('creado_por')->constrained('users')->restrictOnDelete();
            $table->unique(['tramite_id', 'estado_anterior']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('decisiones_tramite_eps');
        Schema::dropIfExists('soportes_tramite_eps');
        Schema::dropIfExists('tramites_cobro_eps');
    }
};
