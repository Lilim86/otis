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
        }

        if ($this->puede($usuario, 'visitas-mantenimiento.ver')) {
            $t = $this->tablero->armar(today()->toDateString(), today()->addDays(7)->toDateString());
            $resumen += [
                'visitas' => $t['resumen'] + ['hoy' => collect($t['visitas'])->where('fecha', today()->toDateString())->count()],
                'tecnicos' => $t['tecnicos']->map(fn ($x) => collect($x)->except('proximas')->all())->values(),
            ];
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
}
