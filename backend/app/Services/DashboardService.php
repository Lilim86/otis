<?php

namespace App\Services;

use App\Models\Contrato;
use App\Models\Edificio;
use App\Models\Empresa;
use App\Models\Equipo;
use App\Models\User;
use App\Models\VisitaMantenimiento;

class DashboardService
{
    public function __construct(
        private TipoCambioService $tipoCambio,
        private InventarioService $inventario,
        private TableroTecnicosService $tablero,
        private SaldoClienteService $saldos,
    ) {}

    /** Cada bloque se entrega solo si el rol de quien consulta puede ver el módulo de donde sale. */
    public function resumen(?User $usuario = null): array
    {
        $resumen = [
            'total_edificios' => Edificio::count(),
            'total_equipos' => Equipo::count(),
            // Solo cuentan los contratos aprobados y vigentes hoy.
            'total_contratos' => Contrato::vigentes()->count(),
            'monto_contratos' => (float) Contrato::vigentes()->sum('monto_total'),
            'dolar_bob' => $this->tipoCambio->bolivianosPorDolar(),
        ];

        if ($this->puede($usuario, 'empresas.ver') && $this->puede($usuario, 'contratos.ver')) {
            $cuotas = $this->saldos->cuotas();
            $resumen += ['clientes' => $this->clientes($cuotas), 'total_clientes' => Empresa::count(), 'cartera' => SaldoClienteService::totales($cuotas)];
            $resumen['graficos']['cobranza_mensual'] = $this->cobranzaMensual($cuotas);
            $resumen['graficos']['antiguedad_deuda'] = $this->antiguedad($cuotas);
            $resumen['graficos']['contratos_por_vencer'] = $this->contratosPorVencer();
        }

        if ($this->puede($usuario, 'visitas-mantenimiento.ver')) {
            $t = $this->tablero->armar(today()->toDateString(), today()->addDays(7)->toDateString());
            $resumen += [
                'visitas' => $t['resumen'] + ['hoy' => collect($t['visitas'])->where('fecha', today()->toDateString())->count()],
                'tecnicos' => $t['tecnicos']->map(fn ($x) => collect($x)->except('proximas')->all())->values(),
            ];
            $resumen['graficos']['visitas_mensual'] = $this->visitasMensual();
            // Obs. 48: lo urgente que se atrasó (P1/P2 vencidas y visitas adelantadas por riesgo).
            $resumen['atrasos_criticos'] = app(AtrasosCriticosService::class)->pendientes();
        }

        if ($this->puede($usuario, 'insumos.ver')) {
            $resumen += ['stock_bajo' => $this->inventario->stockBajo()];
        }
        if ($this->puede($usuario, 'movimientos-almacen.ver')) {
            $resumen += ['herramientas_en_poder' => array_slice($this->inventario->herramientasEnPoder(), 0, 8)];
        }

        return $resumen;
    }

    private function puede(?User $usuario, string $permiso): bool
    {
        // El técnico de campo no recibe los bloques del panel (clientes, cronograma de todos, almacén): su inicio es Mi ruta.
        if ($usuario?->esTecnicoDeCampo()) {
            return false;
        }

        return ! config('sofia.permisos_activos') || ! $usuario || $usuario->id === 1 || $usuario->can($permiso);
    }

    /** Los clientes con más por cobrar primero: contratos, equipos, deuda y próxima visita de cada uno. */
    private function clientes(\Illuminate\Support\Collection $cuotas): array
    {
        // Saldo único (el mismo del portal del cliente, del cobrador y del análisis de cobranza).
        $saldos = $cuotas->groupBy('empresa_id')->map(fn ($g) => SaldoClienteService::totales($g));

        // Regla única de «próxima»: la siguiente pendiente con fecha de hoy en adelante.
        $proximas = VisitaMantenimiento::proximas()->reorder()->join('contratos', 'contratos.id', '=', 'visitas_mantenimiento.contrato_id')
            ->where('contratos.estado_registro', 'APR')
            ->groupBy('contratos.empresa_id')->selectRaw('contratos.empresa_id, MIN(visitas_mantenimiento.fecha_programada) AS proxima')
            ->pluck('proxima', 'empresa_id');

        return Empresa::withCount(['contratos as contratos_vigentes' => fn ($q) => $q->where('fecha_fin', '>=', today()->toDateString())->where('estado_registro', 'APR')])
            ->get(['id', 'denominacion'])
            ->map(fn (Empresa $e) => [
                'id' => $e->id, 'cliente' => $e->denominacion, 'contratos' => $e->contratos_vigentes,
                // Equipos cubiertos por sus contratos aprobados y vigentes.
                'equipos' => \Illuminate\Support\Facades\DB::table('contrato_equipo')->whereIn('contrato_id', Contrato::where('empresa_id', $e->id)->vigentes()->select('id'))->distinct()->count('equipo_id'),
                'por_cobrar_bs' => $saldos[$e->id]['por_cobrar'] ?? 0.0,
                'vencido_bs' => $saldos[$e->id]['vencido'] ?? 0.0,
                'proxima_visita' => isset($proximas[$e->id]) ? substr((string) $proximas[$e->id], 0, 10) : null,
            ])->sortByDesc('por_cobrar_bs')->take(10)->values()->all();
    }

    /** Meses del gráfico: los últimos $atras y los próximos $adelante, en formato AAAA-MM. */
    private function meses(int $atras, int $adelante = 0): \Illuminate\Support\Collection
    {
        $inicio = today()->startOfMonth()->subMonths($atras);

        return collect(range(0, $atras + $adelante))->map(fn ($i) => $inicio->copy()->addMonths($i)->format('Y-m'));
    }

    /** Programado (cuotas que vencen en el mes) frente a cobrado (cobranzas APR con fecha de cobro en el mes). */
    private function cobranzaMensual(\Illuminate\Support\Collection $cuotas): array
    {
        $meses = $this->meses(11);
        $programado = $cuotas->groupBy(fn ($c) => substr($c['fecha'], 0, 7))->map(fn ($g) => $g->sum('monto'));
        $cobrado = \App\Models\Cobranza::where('estado_registro', 'APR')->whereDate('fecha_cobro', '>=', $meses->first().'-01')
            ->get(['fecha_cobro', 'cobrado_bs'])->groupBy(fn ($c) => \Illuminate\Support\Carbon::parse($c->fecha_cobro)->format('Y-m'))
            ->map(fn ($g) => $g->sum('cobrado_bs'));

        return $meses->map(fn ($m) => ['mes' => $m, 'programado' => round((float) ($programado[$m] ?? 0), 2), 'cobrado' => round((float) ($cobrado[$m] ?? 0), 2)])->all();
    }

    /** Saldo vencido según los días de atraso de la cuota. */
    private function antiguedad(\Illuminate\Support\Collection $cuotas): array
    {
        $tramos = ['1–30 días' => [1, 30], '31–60 días' => [31, 60], '61–90 días' => [61, 90], 'Más de 90 días' => [91, PHP_INT_MAX]];
        $vencidas = $cuotas->where('vencida', true)->map(fn ($c) => $c + ['dias' => (int) \Illuminate\Support\Carbon::parse($c['fecha'])->diffInDays(today())]);

        return collect($tramos)->map(fn ($r, $tramo) => [
            'tramo' => $tramo,
            'monto' => round($vencidas->filter(fn ($c) => $c['dias'] >= $r[0] && $c['dias'] <= $r[1])->sum('saldo'), 2),
            'cuotas' => $vencidas->filter(fn ($c) => $c['dias'] >= $r[0] && $c['dias'] <= $r[1])->count(),
        ])->values()->all();
    }

    /** Contratos vigentes que terminan en cada uno de los próximos 6 meses (para renovar a tiempo). */
    private function contratosPorVencer(): array
    {
        $meses = $this->meses(0, 5);
        $fin = Contrato::vigentes()->whereDate('fecha_fin', '<=', today()->startOfMonth()->addMonths(6)->subDay())
            ->pluck('fecha_fin')->map(fn ($f) => \Illuminate\Support\Carbon::parse($f)->format('Y-m'))->countBy();

        return $meses->map(fn ($m) => ['mes' => $m, 'n' => (int) ($fin[$m] ?? 0)])->all();
    }

    /** Visitas por mes (5 atrás, el actual y 2 adelante) según cómo quedaron. */
    private function visitasMensual(): array
    {
        $meses = $this->meses(5, 2);
        $visitas = VisitaMantenimiento::whereDate('fecha_programada', '>=', $meses->first().'-01')
            ->whereDate('fecha_programada', '<', \Illuminate\Support\Carbon::parse($meses->last().'-01')->addMonth())
            ->get(['fecha_programada', 'situacion'])
            ->groupBy(fn ($v) => \Illuminate\Support\Carbon::parse($v->fecha_programada)->format('Y-m'));

        return $meses->map(function ($m) use ($visitas) {
            $g = collect($visitas[$m] ?? []);
            $realizadas = $g->where('situacion', 'REALIZADA')->count();
            $canceladas = $g->where('situacion', 'CANCELADA')->count();

            return ['mes' => $m, 'realizadas' => $realizadas, 'canceladas' => $canceladas, 'pendientes' => $g->count() - $realizadas - $canceladas];
        })->all();
    }
}
