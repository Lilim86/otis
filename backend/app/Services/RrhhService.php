<?php

namespace App\Services;

use App\Models\Asistencia;
use App\Models\Ausencia;
use App\Models\Personal;
use App\Models\Planilla;
use App\Models\PlanillaDetalle;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Lo que hace Recursos Humanos en una empresa boliviana, con los parámetros de config('sofia.rrhh'):
 *  - antigüedad y bono de antigüedad (sobre 3 salarios mínimos),
 *  - vacaciones ganadas, gozadas y saldo (15 / 20 / 30 días hábiles según los años de servicio),
 *  - planilla de sueldos: días trabajados (descuenta faltas y permisos sin goce), horas extra al doble, atrasos,
 *    aportes laborales al sistema de pensiones (12,71 %), aporte nacional solidario, RC-IVA y aportes patronales,
 *  - aguinaldo de Navidad (un sueldo, proporcional si trabajó al menos 3 meses del año),
 *  - finiquito al retiro: indemnización, desahucio, duodécimas de aguinaldo, vacaciones no gozadas y sueldo pendiente.
 *
 * Los montos son una liquidación de referencia: RRHH los revisa antes de aprobar la planilla o firmar el finiquito.
 */
class RrhhService
{
    private function cfg(string $clave): mixed
    {
        return config("sofia.rrhh.{$clave}");
    }

    private function smn(): float
    {
        return (float) $this->cfg('salario_minimo');
    }

    // ------------------------------------------------------------------ antigüedad, bono y vacaciones

    /** Años, meses y días de servicio hasta $al (inclusive), como se cuentan en el finiquito. */
    public function antiguedad(Personal $p, ?Carbon $al = null): array
    {
        $al = ($al ?? today())->copy()->startOfDay();
        if (! $p->fecha_ingreso || $p->fecha_ingreso->gt($al)) {
            return ['anios' => 0, 'meses' => 0, 'dias' => 0, 'total_dias' => 0];
        }
        $d = $p->fecha_ingreso->diff($al->copy()->addDay());

        return ['anios' => $d->y, 'meses' => $d->m, 'dias' => $d->d, 'total_dias' => (int) $p->fecha_ingreso->diffInDays($al) + 1];
    }

    /** Porcentaje del bono de antigüedad según los años trabajados. */
    public function porcentajeAntiguedad(int $anios): float
    {
        $pct = 0;
        foreach ($this->cfg('bono_antiguedad') as [$desde, $porcentaje]) {
            if ($anios >= $desde) {
                $pct = $porcentaje;
            }
        }

        return (float) $pct;
    }

    /** Bono de antigüedad mensual: % de tres salarios mínimos nacionales. */
    public function bonoAntiguedad(Personal $p, ?Carbon $al = null): float
    {
        return round($this->porcentajeAntiguedad($this->antiguedad($p, $al)['anios']) / 100 * 3 * $this->smn(), 2);
    }

    /** Días hábiles de vacación que da el año de servicio número $anio. */
    public function diasVacacionDelAnio(int $anio): int
    {
        $dias = 0;
        foreach ($this->cfg('vacaciones') as [$desde, $d]) {
            if ($anio >= $desde) {
                $dias = $d;
            }
        }

        return $anio < 1 ? 0 : $dias;
    }

    /** Vacaciones ganadas (por cada año cumplido), gozadas (aprobadas) y el saldo. */
    public function vacaciones(Personal $p, ?Carbon $al = null, ?int $sinAusencia = null): array
    {
        $al ??= today();
        $anios = $this->antiguedad($p, $al)['anios'];
        $ganadas = array_sum(array_map(fn ($n) => $this->diasVacacionDelAnio($n), $anios ? range(1, $anios) : []));
        $gozadas = (float) Ausencia::where('personal_id', $p->id)->where('tipo', 'VACACION')->where('estado_registro', 'APR')
            ->when($sinAusencia, fn ($q) => $q->whereKeyNot($sinAusencia))->sum('dias_habiles');
        $proximo = $p->fecha_ingreso?->copy()->addYears($anios + 1);

        // Solo se acumulan las últimas gestiones: lo que excede ese tope ya no se puede tomar ni cobrar.
        $acumulables = (int) $this->cfg('vacaciones_acumulables');
        $tope = array_sum(array_map(fn ($n) => $this->diasVacacionDelAnio($n), $anios ? range(max(1, $anios - $acumulables + 1), $anios) : []));
        $pendiente = $ganadas - $gozadas;

        return [
            'ganadas' => $ganadas, 'gozadas' => $gozadas, 'saldo' => round(min($pendiente, $tope), 1), 'vencidas' => round(max(0, $pendiente - $tope), 1),
            'dias_por_anio' => $this->diasVacacionDelAnio(max(1, $anios + 1)),
            'proximo_aniversario' => $proximo?->toDateString(),
        ];
    }

    /** Días hábiles (lunes a viernes, sin feriados) entre dos fechas, ambas incluidas. */
    public function diasHabiles(Carbon $desde, Carbon $hasta): int
    {
        $feriados = config('sofia.mantenimiento.feriados', []);
        $n = 0;
        for ($d = $desde->copy()->startOfDay(); $d->lte($hasta); $d->addDay()) {
            if (! $d->isWeekend() && ! in_array($d->format('m-d'), $feriados, true)) {
                $n++;
            }
        }

        return $n;
    }

    // ------------------------------------------------------------------ planilla de sueldos

    /** Aporte nacional solidario: un % sobre lo que el total ganado pasa de cada tramo. */
    public function aporteSolidario(float $totalGanado): float
    {
        $aporte = 0;
        foreach ($this->cfg('aporte_nacional_solidario') as [$limite, $pct]) {
            $aporte += max(0, $totalGanado - $limite) * $pct / 100;
        }

        return round($aporte, 2);
    }

    /**
     * RC-IVA del dependiente sin Form. 110: 13 % de lo que el sueldo neto pasa de 2 salarios mínimos,
     * menos el 13 % de 2 salarios mínimos que se computa a su favor.
     */
    public function rcIva(float $netoDeAportes): float
    {
        $minimo = 2 * $this->smn();
        $tasa = $this->cfg('rc_iva') / 100;

        return round(max(0, ($netoDeAportes - $minimo) * $tasa - $minimo * $tasa), 2);
    }

    /** Tramo del mes en que la persona estuvo contratada, o null si no trabajó ese mes. */
    private function tramoDelMes(Personal $p, Carbon $inicio, Carbon $fin): ?array
    {
        if (! $p->fecha_ingreso || $p->fecha_ingreso->gt($fin) || ($p->fecha_retiro && $p->fecha_retiro->lt($inicio))) {
            return null;
        }
        $desde = $p->fecha_ingreso->max($inicio)->copy();
        $hasta = ($p->fecha_retiro ?? $fin)->min($fin)->copy();

        // Mes comercial de 30 días: el mes completo vale 30 aunque tenga 28 o 31.
        $dias = $desde->eq($inicio) && $hasta->eq($fin) ? 30 : min(30, $hasta->day - $desde->day + 1);

        return [$desde, $hasta, $dias];
    }

    /** Fila de la planilla de sueldos de una persona en un período (AAAA-MM). */
    public function filaSueldo(Personal $p, string $periodo, float $otrosIngresos = 0, float $anticipos = 0): ?array
    {
        $inicio = Carbon::createFromFormat('Y-m-d', "{$periodo}-01")->startOfDay();
        $fin = $inicio->copy()->endOfMonth()->startOfDay();
        $tramo = $this->tramoDelMes($p, $inicio, $fin);
        $haber = (float) $p->haber_basico_bs;
        if (! $tramo || $haber <= 0) {
            return null;
        }
        [$desde, $hasta, $diasBase] = $tramo;

        $asistencias = Asistencia::where('personal_id', $p->id)->whereBetween('fecha', [$desde->toDateString(), $hasta->toDateString()])->get();
        $faltas = $asistencias->where('tipo', 'FALTA')->count();
        $sinGoce = Ausencia::where('personal_id', $p->id)->where('estado_registro', 'APR')->where('con_goce', false)
            ->whereDate('fecha_inicio', '<=', $hasta)->whereDate('fecha_fin', '>=', $desde)->get()
            ->sum(fn (Ausencia $a) => $this->diasHabiles($a->fecha_inicio->max($desde), $a->fecha_fin->min($hasta)));
        $dias = max(0, $diasBase - $faltas - $sinGoce);

        $valorHora = $haber / $this->cfg('horas_mes');
        $basico = $haber * $dias / 30;
        $bono = $this->bonoAntiguedad($p, $hasta) * $dias / 30;
        $horasExtra = $asistencias->sum('horas_extra') * $valorHora * $this->cfg('recargo_hora_extra');
        $atrasos = $asistencias->sum('minutos_atraso') * $valorHora / 60;
        $total = round($basico + $bono + $horasExtra + $otrosIngresos, 2);

        $afp = round($total * array_sum($this->cfg('aportes_laborales')) / 100, 2);
        $solidario = $this->aporteSolidario($total);
        $rcIva = $this->rcIva($total - $afp - $solidario);
        $descuentos = round($afp + $solidario + $rcIva + $atrasos + $anticipos, 2);

        if ($descuentos > $total) {
            throw ValidationException::withMessages(['anticipos_bs' => "Los descuentos de {$p->nombre_completo} superan lo que ganó en el mes: revisa el anticipo."]);
        }

        return [
            'personal_id' => $p->id, 'dias_trabajados' => $dias, 'haber_basico_bs' => $haber,
            'bono_antiguedad_bs' => round($bono, 2), 'horas_extra_bs' => round($horasExtra, 2), 'otros_ingresos_bs' => round($otrosIngresos, 2),
            'total_ganado_bs' => $total, 'afp_bs' => $afp, 'aporte_solidario_bs' => $solidario, 'rc_iva_bs' => $rcIva,
            'faltas_atrasos_bs' => round($atrasos, 2), 'anticipos_bs' => round($anticipos, 2),
            'descuentos_bs' => $descuentos, 'liquido_bs' => round($total - $descuentos, 2),
            'patronal_bs' => round($total * array_sum($this->cfg('aportes_patronales')) / 100, 2),
        ];
    }

    /** Lo que ganó en promedio en sus últimas 3 planillas aprobadas (base del aguinaldo y del finiquito). */
    public function promedioIndemnizable(Personal $p, Carbon $al): float
    {
        $ultimos = PlanillaDetalle::where('personal_id', $p->id)
            ->whereHas('planilla', fn ($q) => $q->where('tipo', 'SUELDOS')->where('estado_registro', 'APR')->where('periodo', '<=', $al->format('Y-m')))
            ->join('planillas', 'planillas.id', '=', 'planilla_detalles.planilla_id')
            ->where('planilla_detalles.dias_trabajados', '>=', 30)->where('planilla_detalles.total_ganado_bs', '>', 0)
            ->orderByDesc('planillas.periodo')->limit(3)->pluck('planilla_detalles.total_ganado_bs');

        return $ultimos->count() === 3
            ? round($ultimos->avg(), 2)
            : round((float) $p->haber_basico_bs + $this->bonoAntiguedad($p, $al), 2);
    }

    /** Aguinaldo de Navidad del año: un sueldo promedio, proporcional a lo trabajado si son al menos 90 días. */
    public function filaAguinaldo(Personal $p, int $anio): ?array
    {
        $inicio = Carbon::create($anio, 1, 1);
        $fin = Carbon::create($anio, 12, 31);
        if (! $p->fecha_ingreso || $p->fecha_ingreso->gt($fin) || ($p->fecha_retiro && $p->fecha_retiro->lt($inicio)) || (float) $p->haber_basico_bs <= 0) {
            return null;
        }
        $desde = $p->fecha_ingreso->max($inicio);
        $hasta = ($p->fecha_retiro ?? $fin)->min($fin);
        $dias = min(360, (int) $desde->diffInDays($hasta) + 1);
        if ($dias < 90) {
            return null; // con menos de 3 meses no corresponde aguinaldo
        }

        $monto = round($this->promedioIndemnizable($p, $hasta) * $dias / 360, 2);

        return [
            'personal_id' => $p->id, 'dias_trabajados' => $dias, 'haber_basico_bs' => (float) $p->haber_basico_bs,
            'bono_antiguedad_bs' => 0, 'horas_extra_bs' => 0, 'otros_ingresos_bs' => 0, 'total_ganado_bs' => $monto,
            // El aguinaldo no paga aportes ni RC-IVA.
            'afp_bs' => 0, 'aporte_solidario_bs' => 0, 'rc_iva_bs' => 0, 'faltas_atrasos_bs' => 0, 'anticipos_bs' => 0,
            'descuentos_bs' => 0, 'liquido_bs' => $monto, 'patronal_bs' => 0,
        ];
    }

    /** Personal que estuvo contratado en algún día del período. */
    private function personalDelPeriodo(Carbon $inicio, Carbon $fin): Collection
    {
        return Personal::whereNotNull('fecha_ingreso')->whereDate('fecha_ingreso', '<=', $fin)
            ->where(fn ($q) => $q->whereNull('fecha_retiro')->orWhereDate('fecha_retiro', '>=', $inicio))
            ->orderBy('apellidos')->orderBy('nombres')->get();
    }

    /**
     * Arma (o vuelve a armar) la planilla del período con todo el personal. Si ya existía sin aprobar, se recalcula
     * conservando los otros ingresos y anticipos que RRHH haya cargado a mano. Una planilla aprobada no se toca.
     */
    public function generar(string $periodo, string $tipo = 'SUELDOS', ?int $regionalId = null): Planilla
    {
        if ($tipo === 'AGUINALDO') {
            $periodo = substr($periodo, 0, 4).'-12';
        }
        $inicio = Carbon::createFromFormat('Y-m-d', "{$periodo}-01")->startOfDay();
        $fin = $tipo === 'AGUINALDO' ? Carbon::create($inicio->year, 12, 31) : $inicio->copy()->endOfMonth()->startOfDay();

        return DB::transaction(function () use ($periodo, $tipo, $regionalId, $inicio, $fin) {
            $planilla = Planilla::where('periodo', $periodo)->where('tipo', $tipo)->where('regional_id', $regionalId)->where('estado_registro', '!=', 'ANL')->lockForUpdate()->first();
            if ($planilla?->estado_registro === 'APR') {
                throw ValidationException::withMessages(['periodo' => 'La planilla de ese período ya está aprobada: anúlala si necesitas rehacerla.']);
            }
            $planilla ??= Planilla::create(['periodo' => $periodo, 'tipo' => $tipo, 'regional_id' => $regionalId]);

            $manual = $planilla->detalles()->get()->keyBy('personal_id');
            $filas = $this->personalDelPeriodo($inicio, $fin)->map(fn (Personal $p) => $tipo === 'AGUINALDO'
                ? $this->filaAguinaldo($p, $inicio->year)
                : $this->filaSueldo($p, $periodo, (float) ($manual[$p->id]->otros_ingresos_bs ?? 0), (float) ($manual[$p->id]->anticipos_bs ?? 0)))
                ->filter()->values();

            $planilla->detalles()->delete();
            $planilla->detalles()->createMany($filas->all());
            $this->totalizar($planilla);

            return $planilla->fresh('detalles.personal.cargo');
        });
    }

    /** RRHH carga otros ingresos (bonos, comisiones) o anticipos de una persona y la fila se recalcula. */
    public function ajustarFila(PlanillaDetalle $detalle, float $otrosIngresos, float $anticipos): PlanillaDetalle
    {
        $planilla = $detalle->planilla;
        abort_unless($planilla->estado_registro === 'REG', 409, 'La planilla ya está aprobada o anulada.');
        abort_unless($planilla->tipo === 'SUELDOS', 422, 'En el aguinaldo no hay ingresos ni descuentos que ajustar.');

        return DB::transaction(function () use ($detalle, $planilla, $otrosIngresos, $anticipos) {
            $fila = $this->filaSueldo($detalle->personal, $planilla->periodo, $otrosIngresos, $anticipos);
            abort_unless($fila, 422, 'Esta persona ya no figura en el período.');
            $detalle->update($fila);
            $this->totalizar($planilla);

            return $detalle->fresh('personal');
        });
    }

    public function totalizar(Planilla $planilla): void
    {
        $d = $planilla->detalles()->get();
        $planilla->update([
            'total_haberes_bs' => round($d->sum(fn ($f) => (float) ($f->total_ganado_bs ?: $f->haber_basico_bs)), 2),
            'total_descuentos_bs' => round($d->sum('descuentos_bs'), 2),
            'total_liquido_bs' => round($d->sum('liquido_bs'), 2),
            'total_patronal_bs' => round($d->sum('patronal_bs'), 2),
        ]);
    }

    // ------------------------------------------------------------------ retiro y finiquito

    /**
     * Finiquito al retiro (Ley General del Trabajo y DS 110): desglose de lo que se le paga.
     *
     * @return array{antiguedad:array, promedio:float, conceptos:list<array{concepto:string, detalle:string, monto:float}>, total:float}
     */
    public function finiquito(Personal $p, Carbon $fecha, string $motivo): array
    {
        abort_unless($p->fecha_ingreso, 422, 'Falta la fecha de ingreso en el legajo para calcular el finiquito.');
        abort_if($fecha->lt($p->fecha_ingreso), 422, 'La fecha de retiro no puede ser anterior a la de ingreso.');

        $ant = $this->antiguedad($p, $fecha);
        $promedio = $this->promedioIndemnizable($p, $fecha);
        $dia = $promedio / 30;
        $conceptos = [];

        // Indemnización por tiempo de servicio: un sueldo por año (y la parte de meses y días). Desde los 90 días,
        // también en la renuncia (DS 110); no corresponde si el despido fue con causa justificada (art. 16 LGT).
        if ($ant['total_dias'] >= 90 && $motivo !== 'DESPIDO_CAUSA') {
            $monto = $promedio * $ant['anios'] + $promedio / 12 * $ant['meses'] + $dia / 12 * $ant['dias'];
            $conceptos[] = ['concepto' => 'Indemnización por tiempo de servicio', 'detalle' => "{$ant['anios']} año(s), {$ant['meses']} mes(es) y {$ant['dias']} día(s)", 'monto' => $monto];
        }

        // Desahucio: tres sueldos si se lo despidió sin aviso previo y sin causa.
        if ($motivo === 'DESPIDO') {
            $conceptos[] = ['concepto' => 'Desahucio', 'detalle' => '3 sueldos (despido sin preaviso)', 'monto' => 3 * $promedio];
        }

        // Duodécimas de aguinaldo: lo proporcional del año en curso, si trabajó al menos 90 días en él.
        $diasAnio = (int) $p->fecha_ingreso->max($fecha->copy()->startOfYear())->diffInDays($fecha) + 1;
        if ($diasAnio >= 90 && $motivo !== 'DESPIDO_CAUSA') {
            $conceptos[] = ['concepto' => 'Aguinaldo (duodécimas)', 'detalle' => "{$diasAnio} día(s) de {$fecha->year}", 'monto' => $promedio * min(360, $diasAnio) / 360];
        }

        // Vacaciones no gozadas: el saldo más lo proporcional del año de servicio en curso (si ya cumplió un año).
        $vac = $this->vacaciones($p, $fecha);
        $proporcional = 0;
        if ($ant['anios'] >= 1) {
            $proporcional = $this->diasVacacionDelAnio($ant['anios'] + 1) * ($ant['meses'] * 30 + $ant['dias']) / 360;
        }
        $diasVac = max(0, $vac['saldo']) + $proporcional;
        if ($diasVac > 0) {
            $conceptos[] = ['concepto' => 'Vacaciones no gozadas', 'detalle' => number_format($diasVac, 1, ',', '.').' día(s)', 'monto' => $diasVac * $dia];
        }

        // Sueldo de los días trabajados en el último mes, si todavía no entró en una planilla aprobada.
        $pagado = PlanillaDetalle::where('personal_id', $p->id)
            ->whereHas('planilla', fn ($q) => $q->where('tipo', 'SUELDOS')->where('estado_registro', 'APR')->where('periodo', $fecha->format('Y-m')))->exists();
        if (! $pagado) {
            $dias = min(30, $p->fecha_ingreso->gt($fecha->copy()->startOfMonth()) ? $fecha->day - $p->fecha_ingreso->day + 1 : $fecha->day);
            $conceptos[] = ['concepto' => 'Sueldo de los días trabajados del mes', 'detalle' => "{$dias} día(s) de {$fecha->format('m/Y')}", 'monto' => (float) $p->haber_basico_bs * $dias / 30];
        }

        $conceptos = array_map(fn ($c) => ['monto' => round($c['monto'], 2)] + $c, $conceptos);

        return [
            'antiguedad' => $ant, 'promedio' => $promedio, 'vacaciones' => $vac + ['proporcional' => round($proporcional, 1)],
            'conceptos' => $conceptos, 'total' => round(array_sum(array_column($conceptos, 'monto')), 2),
        ];
    }

    /** Da de baja al trabajador con su fecha y motivo de retiro y deja registrado el monto del finiquito. */
    public function retirar(Personal $p, Carbon $fecha, string $motivo): array
    {
        abort_if($p->fecha_retiro, 409, 'Esta persona ya fue dada de baja.');
        $finiquito = $this->finiquito($p, $fecha, $motivo);

        $p->forceFill(['fecha_retiro' => $fecha->toDateString(), 'motivo_retiro' => $motivo, 'finiquito_bs' => $finiquito['total'], 'estado' => false])->save();

        return $finiquito;
    }
}
