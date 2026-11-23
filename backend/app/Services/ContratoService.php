<?php

namespace App\Services;

use App\Models\Contrato;
use App\Models\CuotaContrato;
use App\Models\Edificio;
use App\Models\Empresa;
use App\Models\Equipo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reglas del contrato (Revisión integral – Fase 2, «el contrato manda»):
 *  - Una empresa, edificio o contrato ANULADO no admite operaciones nuevas.
 *  - Solo un contrato APROBADO genera cuotas y visitas y se cobra.
 *  - Un equipo no puede estar en dos contratos aprobados con fechas superpuestas.
 *  - Al aprobar: se generan las cuotas (si no hay) sumando exactamente el monto y el cronograma de visitas.
 */
class ContratoService
{
    public function __construct(private CronogramaService $cronograma) {}

    /** Monto con formato boliviano para los mensajes: 1.000,00 */
    public static function bs(float|string|null $monto): string
    {
        return 'Bs '.number_format((float) $monto, 2, ',', '.');
    }

    // ------------------------------------------------------------------ bloqueos por ANL

    public function bloqueoEmpresa(?Empresa $empresa): ?string
    {
        return $empresa?->estado_registro === 'ANL' ? "La empresa {$empresa->denominacion} está anulada: no admite operaciones nuevas." : null;
    }

    public function bloqueoEdificio(?Edificio $edificio): ?string
    {
        return $edificio?->estado_registro === 'ANL' ? "El edificio {$edificio->denominacion} está anulado: no admite operaciones nuevas." : null;
    }

    /** Motivo por el que el contrato no admite operaciones nuevas (visitas, cobros, pedidos), o null si las admite. */
    public function bloqueo(?Contrato $contrato, bool $exigirAprobado = true): ?string
    {
        if (! $contrato) {
            return 'El contrato no existe.';
        }
        if ($contrato->estado_registro === 'ANL') {
            return "El contrato {$contrato->codigo_contrato} está anulado: no admite operaciones nuevas.";
        }
        if ($exigirAprobado && $contrato->estado_registro !== 'APR') {
            return "El contrato {$contrato->codigo_contrato} todavía no está aprobado: apruébalo primero.";
        }

        return $this->bloqueoEdificio($contrato->edificio) ?? $this->bloqueoEmpresa($contrato->empresa);
    }

    // ------------------------------------------------------------------ equipos

    /**
     * Equipos de la lista que ya están en otro contrato APROBADO con fechas que se cruzan.
     *
     * @return Collection<int, array{equipo: string, contrato: string}>
     */
    public function equiposSuperpuestos(array $equipoIds, string $inicio, string $fin, ?int $sinContrato = null): Collection
    {
        if (! $equipoIds) {
            return collect();
        }

        return DB::table('contrato_equipo')
            ->join('contratos', 'contratos.id', '=', 'contrato_equipo.contrato_id')
            ->join('equipos', 'equipos.id', '=', 'contrato_equipo.equipo_id')
            ->whereIn('contrato_equipo.equipo_id', $equipoIds)
            ->where('contratos.estado_registro', 'APR')->whereNull('contratos.deleted_at')
            ->when($sinContrato, fn ($q) => $q->where('contratos.id', '!=', $sinContrato))
            ->whereDate('contratos.fecha_inicio', '<=', $fin)->whereDate('contratos.fecha_fin', '>=', $inicio)
            ->get(['equipos.codigo as equipo', 'contratos.codigo_contrato as contrato'])
            ->map(fn ($f) => ['equipo' => $f->equipo, 'contrato' => $f->contrato]);
    }

    public function mensajeSuperpuestos(Collection $choques): string
    {
        return 'Estos equipos ya están en otro contrato aprobado con fechas que se cruzan: '
            .$choques->map(fn ($c) => "{$c['equipo']} ({$c['contrato']})")->implode(', ').'.';
    }

    // ------------------------------------------------------------------ cuotas

    public function totalCuotas(Contrato $contrato, ?int $sinCuota = null): float
    {
        return round((float) CuotaContrato::where('contrato_id', $contrato->id)->when($sinCuota, fn ($q) => $q->whereKeyNot($sinCuota))->sum('monto_bs'), 2);
    }

    public function saldoSinCuotas(Contrato $contrato): float
    {
        return round((float) $contrato->monto_total - $this->totalCuotas($contrato), 2);
    }

    /** Cuotas mensuales iguales que suman exactamente el monto total (el redondeo va en la última). */
    public function generarCuotas(Contrato $contrato): Collection
    {
        if (CuotaContrato::where('contrato_id', $contrato->id)->exists()) {
            return CuotaContrato::where('contrato_id', $contrato->id)->orderBy('nro_cuota')->get();
        }

        $inicio = Carbon::parse($contrato->fecha_inicio)->startOfDay();
        $fin = Carbon::parse($contrato->fecha_fin)->startOfDay();
        $n = max(1, (int) round($inicio->floatDiffInMonths($fin->copy()->addDay())));
        $total = round((float) $contrato->monto_total, 2);
        $cuota = floor($total / $n * 100) / 100;

        return collect(range(1, $n))->map(fn ($i) => CuotaContrato::create([
            'contrato_id' => $contrato->id, 'nro_cuota' => $i,
            'fecha_cuota' => $inicio->copy()->addMonthsNoOverflow($i - 1)->toDateString(),
            'monto_bs' => $i < $n ? $cuota : round($total - $cuota * ($n - 1), 2),
            'estado_cuota' => 'PENDIENTE', 'concepto' => "Mantenimiento – cuota {$i} de {$n}",
        ]));
    }

    // ------------------------------------------------------------------ aprobación

    /** Aprueba el contrato y genera lo que nace de él: cuotas (si no tiene) y cronograma de visitas preventivas. */
    public function aprobar(Contrato $contrato): Contrato
    {
        return DB::transaction(function () use ($contrato) {
            $contrato = Contrato::with(['empresa', 'edificio', 'equipos'])->lockForUpdate()->findOrFail($contrato->id);
            $errores = [];

            if ($motivo = $this->bloqueoEdificio($contrato->edificio) ?? $this->bloqueoEmpresa($contrato->empresa)) {
                $errores['edificio_id'] = $motivo;
            }
            if ($contrato->equipos->isEmpty()) {
                $errores['equipo_ids'] = 'Indica qué equipos (ascensores) cubre el contrato antes de aprobarlo.';
            } elseif (($choques = $this->equiposSuperpuestos($contrato->equipos->pluck('id')->all(), Carbon::parse($contrato->fecha_inicio)->toDateString(), Carbon::parse($contrato->fecha_fin)->toDateString(), $contrato->id))->isNotEmpty()) {
                $errores['equipo_ids'] = $this->mensajeSuperpuestos($choques);
            }
            if ((float) $contrato->monto_total <= 0) {
                $errores['monto_total'] = 'El contrato necesita un monto mayor a cero para generar sus cuotas.';
            }
            $cuotas = $this->totalCuotas($contrato);
            if ($cuotas > 0 && abs($cuotas - (float) $contrato->monto_total) > 0.009) {
                $errores['monto_total'] = 'Las cuotas suman '.self::bs($cuotas).' y el contrato '.self::bs($contrato->monto_total).': ajústalas antes de aprobar.';
            }
            if ($errores) {
                throw ValidationException::withMessages($errores);
            }

            $contrato->aprobar();
            $this->generarCuotas($contrato);
            $this->cronograma->generar($contrato);

            return $contrato->fresh(['empresa', 'edificio', 'equipos']);
        });
    }

    /** Equipos que cubre el contrato; si todavía no tiene cargados, los equipos activos de su edificio. */
    public function equiposDe(Contrato $contrato): Collection
    {
        $cubiertos = $contrato->equipos()->where('equipos.estado', true)->where('equipos.estado_registro', '!=', 'ANL')->orderBy('equipos.codigo')->get();

        return $cubiertos->isNotEmpty() ? $cubiertos
            : Equipo::where('edificio_id', $contrato->edificio_id)->where('estado', true)->where('estado_registro', '!=', 'ANL')->orderBy('codigo')->get();
    }

    /** Equipos válidos para el contrato: del mismo edificio y activos. Devuelve el mensaje de error o null. */
    public function validarEquipos(array $equipoIds, ?int $edificioId): ?string
    {
        if (! $equipoIds) {
            return null;
        }
        $validos = Equipo::whereIn('id', $equipoIds)->where('edificio_id', $edificioId)->where('estado', true)->where('estado_registro', '!=', 'ANL')->count();

        return $validos === count(array_unique($equipoIds)) ? null : 'Elige solo equipos activos del edificio del contrato.';
    }
}
