<?php

namespace Database\Seeders;

use App\Models\Asistencia;
use App\Models\Ausencia;
use App\Models\Cargo;
use App\Models\Personal;
use App\Models\Profesion;
use App\Services\RrhhService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Datos INVENTADOS para probar Recursos Humanos: completa el legajo de los técnicos demo, agrega personal de oficina,
 * carga la asistencia del mes pasado y del actual (con algunos atrasos, faltas y horas extra), una vacación aprobada
 * y arma la planilla de sueldos del mes pasado sin aprobar. Es repetible.
 * Ejecutar: php artisan db:seed --class=RrhhDemoSeeder
 */
class RrhhDemoSeeder extends Seeder
{
    /** ci => [nombres, apellidos, cargo, profesión, ingreso, haber, sexo] */
    private const PERSONAL = [
        'DEMO-100' => ['Técnico', 'Demo', 'TECNICO', 'TECNICO ELECTROMECANICO', '2024-02-01', 4200, 'M'],
        'DEMO-201' => ['Carlos', 'Mamani', 'TECNICO', 'TECNICO ELECTROMECANICO', '2016-05-02', 5200, 'M'],
        'DEMO-202' => ['Lucía', 'Quispe', 'TECNICO', 'TECNICO ELECTROMECANICO', '2021-08-16', 4600, 'F'],
        'DEMO-203' => ['Jorge', 'Choque', 'TECNICO', 'TECNICO ELECTROMECANICO', '2025-03-03', 3900, 'M'],
        'DEMO-301' => ['Patricia', 'Vargas', 'CONTADORA', 'LIC. EN CONTADURÍA PÚBLICA', '2012-01-09', 9500, 'F'],
        'DEMO-302' => ['Rodrigo', 'Flores', 'JEFE DE RECURSOS HUMANOS', 'LIC. EN ADMINISTRACIÓN DE EMPRESAS', '2018-06-04', 11000, 'M'],
        'DEMO-303' => ['Gabriela', 'Condori', 'SECRETARIA', 'SECRETARIADO EJECUTIVO', '2023-10-02', 3800, 'F'],
    ];

    public function run(): void
    {
        mt_srand(2611);
        $rrhh = app(RrhhService::class);

        $personal = collect(self::PERSONAL)->map(function ($d, $ci) {
            [$nombres, $apellidos, $cargo, $profesion, $ingreso, $haber, $sexo] = $d;
            $p = Personal::firstOrCreate(['ci' => $ci], [
                'nombres' => $nombres, 'apellidos' => $apellidos,
                'cargo_id' => Cargo::firstOrCreate(['nombre' => $cargo])->id, 'profesion_id' => Profesion::firstOrCreate(['nombre' => $profesion])->id,
            ]);
            // Solo se completa lo que falta: no pisa lo que RRHH ya cargó.
            if (! $p->fecha_ingreso) {
                $p->update([
                    'fecha_ingreso' => $ingreso, 'haber_basico_bs' => $haber, 'tipo_contrato' => 'INDEFINIDO', 'sexo' => $sexo,
                    'telefono' => '7'.mt_rand(1000000, 9999999), 'nua_cua' => (string) mt_rand(30000000, 39999999),
                    'nro_asegurado_cns' => (string) mt_rand(100000, 999999), 'banco_pago' => 'BANCO UNION', 'cuenta_pago' => '1000'.mt_rand(10000000, 99999999),
                ]);
            }

            return $p;
        });

        // Asistencia del mes pasado y del actual hasta ayer.
        $feriados = config('sofia.mantenimiento.feriados', []);
        $desde = today()->subMonthNoOverflow()->startOfMonth();
        // Todo el personal activo (también los técnicos que se cargan en otros seeders demo).
        $activos = Personal::where('estado', true)->whereNull('fecha_retiro')->get();
        foreach ($activos as $p) {
            for ($d = $desde->copy(); $d->lt(today()); $d->addDay()) {
                if ($d->isWeekend() || in_array($d->format('m-d'), $feriados, true)) {
                    continue;
                }
                $azar = mt_rand(1, 100);
                $tipo = $azar <= 3 ? 'FALTA' : 'PRESENTE';
                $atraso = $tipo === 'PRESENTE' && $azar > 88 ? mt_rand(12, 45) : 0;
                Asistencia::firstOrCreate(['personal_id' => $p->id, 'fecha' => $d->toDateString()], [
                    'tipo' => $tipo,
                    'hora_entrada' => $tipo === 'PRESENTE' ? Carbon::parse(config('sofia.rrhh.hora_entrada'))->addMinutes($atraso ?: mt_rand(-10, 5))->format('H:i') : null,
                    'hora_salida' => $tipo === 'PRESENTE' ? '18:30' : null,
                    'minutos_atraso' => $atraso,
                    'horas_extra' => $tipo === 'PRESENTE' && $azar % 13 === 0 ? mt_rand(1, 3) : 0,
                ]);
            }
        }

        // Una vacación aprobada y un permiso por aprobar.
        $lucia = $personal['DEMO-202'];
        if (! Ausencia::where('personal_id', $lucia->id)->exists()) {
            $inicio = today()->addWeeks(2)->startOfWeek();
            $v = Ausencia::create(['personal_id' => $lucia->id, 'tipo' => 'VACACION', 'fecha_inicio' => $inicio, 'fecha_fin' => $inicio->copy()->addDays(4), 'dias_habiles' => $rrhh->diasHabiles($inicio, $inicio->copy()->addDays(4)), 'con_goce' => true, 'motivo' => 'Vacación de fin de año']);
            $v->refresh()->aprobar();
            Ausencia::create(['personal_id' => $personal['DEMO-303']->id, 'tipo' => 'PERMISO', 'fecha_inicio' => today()->addDays(3), 'fecha_fin' => today()->addDays(3), 'dias_habiles' => 1, 'con_goce' => true, 'motivo' => 'Trámite personal']);
        }

        $periodo = today()->subMonthNoOverflow()->format('Y-m');
        // Una planilla aprobada no se rehace aquí: RRHH debe anularla y generarla de nuevo.
        if (\App\Models\Planilla::where('periodo', $periodo)->where('tipo', 'SUELDOS')->whereNull('regional_id')->where('estado_registro', 'APR')->exists()) {
            $this->command?->warn("RRHH demo: {$activos->count()} trabajadores con asistencia. La planilla {$periodo} ya está aprobada y no se tocó.");

            return;
        }
        $planilla = $rrhh->generar($periodo);

        $this->command?->info("RRHH demo: {$activos->count()} trabajadores con asistencia; planilla {$periodo} lista para revisar (Bs {$planilla->total_liquido_bs} líquido).");
    }
}
