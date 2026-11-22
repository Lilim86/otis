<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Recursos humanos como en cualquier empresa boliviana: legajo del trabajador (ingreso, contrato, sueldo, seguros),
 * control de asistencia, vacaciones/permisos/licencias, planilla de sueldos con aportes de ley, aguinaldo y finiquito.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Legajo: lo que RRHH necesita para contratar, pagar y, un día, liquidar.
        Schema::table('personal', function (Blueprint $table) {
            $table->date('fecha_nacimiento')->nullable();
            $table->string('sexo', 1)->nullable();
            $table->string('estado_civil', 15)->nullable();
            $table->string('direccion')->nullable();
            $table->string('telefono', 30)->nullable();
            $table->string('correo', 120)->nullable();
            $table->date('fecha_ingreso')->nullable();
            $table->string('tipo_contrato', 15)->default('INDEFINIDO');
            $table->date('fin_contrato')->nullable();
            $table->decimal('haber_basico_bs', 12, 2)->default(0);
            $table->string('nua_cua', 20)->nullable();          // número de afiliado al sistema de pensiones
            $table->string('nro_asegurado_cns', 20)->nullable();
            $table->string('banco_pago', 80)->nullable();
            $table->string('cuenta_pago', 40)->nullable();
            $table->date('fecha_retiro')->nullable();
            $table->string('motivo_retiro', 20)->nullable();
            $table->decimal('finiquito_bs', 12, 2)->nullable();
        });

        Schema::create('asistencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('personal_id')->constrained('personal')->restrictOnDelete();
            $table->date('fecha');
            $table->string('tipo', 10)->default('PRESENTE');
            $table->time('hora_entrada')->nullable();
            $table->time('hora_salida')->nullable();
            $table->unsignedSmallInteger('minutos_atraso')->default(0);
            $table->decimal('horas_extra', 5, 2)->default(0);
            $table->string('observacion')->nullable();
            $table->boolean('estado')->default(true);
            $table->auditoria();
            $table->unique(['personal_id', 'fecha']);
        });

        // Vacaciones, permisos y licencias: se piden, el jefe aprueba (APR) o rechaza (ANL).
        Schema::create('ausencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('personal_id')->constrained('personal')->restrictOnDelete();
            $table->string('tipo', 20);
            $table->date('fecha_inicio');
            $table->date('fecha_fin');
            $table->decimal('dias_habiles', 5, 1)->default(0);
            $table->boolean('con_goce')->default(true);
            $table->string('motivo')->nullable();
            $table->aprobacion();
            $table->boolean('estado')->default(true);
            $table->auditoria();
        });

        Schema::table('planilla_detalles', function (Blueprint $table) {
            $table->unsignedSmallInteger('dias_trabajados')->default(30);
            $table->decimal('bono_antiguedad_bs', 12, 2)->default(0);
            $table->decimal('horas_extra_bs', 12, 2)->default(0);
            $table->decimal('otros_ingresos_bs', 12, 2)->default(0);
            $table->decimal('total_ganado_bs', 12, 2)->default(0);
            $table->decimal('afp_bs', 12, 2)->default(0);
            $table->decimal('aporte_solidario_bs', 12, 2)->default(0);
            $table->decimal('rc_iva_bs', 12, 2)->default(0);
            $table->decimal('faltas_atrasos_bs', 12, 2)->default(0);
            $table->decimal('anticipos_bs', 12, 2)->default(0);
            $table->decimal('patronal_bs', 12, 2)->default(0);
        });

        Schema::table('planillas', function (Blueprint $table) {
            $table->decimal('total_patronal_bs', 14, 2)->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('planillas', fn (Blueprint $table) => $table->dropColumn('total_patronal_bs'));
        Schema::table('planilla_detalles', fn (Blueprint $table) => $table->dropColumn([
            'dias_trabajados', 'bono_antiguedad_bs', 'horas_extra_bs', 'otros_ingresos_bs', 'total_ganado_bs', 'afp_bs',
            'aporte_solidario_bs', 'rc_iva_bs', 'faltas_atrasos_bs', 'anticipos_bs', 'patronal_bs',
        ]));
        Schema::dropIfExists('ausencias');
        Schema::dropIfExists('asistencias');
        Schema::table('personal', fn (Blueprint $table) => $table->dropColumn([
            'fecha_nacimiento', 'sexo', 'estado_civil', 'direccion', 'telefono', 'correo', 'fecha_ingreso', 'tipo_contrato', 'fin_contrato',
            'haber_basico_bs', 'nua_cua', 'nro_asegurado_cns', 'banco_pago', 'cuenta_pago', 'fecha_retiro', 'motivo_retiro', 'finiquito_bs',
        ]));
    }
};
