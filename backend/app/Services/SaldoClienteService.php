<?php

namespace App\Services;

use App\Models\CuotaContrato;
use App\Models\PagoCliente;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Saldo único de los clientes (Revisión integral – Fase 4, obs. 29). Lo usan el panel, el portal del cliente,
 * el portal del cobrador y el análisis de cobranza, para que los cuatro den el mismo número.
 *
 * Reglas:
 *  - Solo cuentan las cuotas de contratos aprobados (APR).
 *  - Cobrado = cobranzas APR de la cuota. Lo que está en trámite (cobranzas en REG y pagos del portal en
 *    verificación) no es cobrado: se informa aparte y descuenta lo que todavía se puede cobrar («disponible»).
 *  - Saldo = monto de la cuota − cobrado. Vencido = saldo de las cuotas con fecha anterior a hoy;
 *    por vencer = saldo de las demás. Por cobrar = vencido + por vencer.
 */
class SaldoClienteService
{
    /**
     * Cuotas con su saldo. Filtros (todos opcionales): empresa_id, contrato_ids, edificio_ids, cobrador_id.
     *
     * @return Collection<int, array{cuota:CuotaContrato, id:int, contrato_id:int, empresa_id:int, edificio_id:?int, fecha:string,
     *     monto:float, cobrado:float, en_tramite:float, saldo:float, disponible:float, vencida:bool}>
     */
    public function cuotas(array $filtro = [], array $con = [], ?Carbon $hoy = null): Collection
    {
        $hoy ??= today();

        $cuotas = CuotaContrato::query()->deContratosAprobados()
            ->with(array_merge(['contrato:id,empresa_id,edificio_id,codigo_contrato,monto_total'], $con))
            ->withSum(['cobranzas as cobrado_apr' => fn ($q) => $q->where('estado_registro', 'APR')], 'cobrado_bs')
            ->withSum(['cobranzas as en_tramite_bs' => fn ($q) => $q->where('estado_registro', 'REG')], 'cobrado_bs')
            ->when($filtro['empresa_id'] ?? null, fn ($q, $v) => $q->whereHas('contrato', fn ($c) => $c->where('empresa_id', $v)))
            ->when($filtro['contrato_ids'] ?? null, fn ($q, $v) => $q->whereIn('contrato_id', $v))
            ->when($filtro['edificio_ids'] ?? null, fn ($q, $v) => $q->whereHas('contrato', fn ($c) => $c->whereIn('edificio_id', $v)))
            ->when($filtro['cobrador_id'] ?? null, fn ($q, $v) => $q->whereHas('contrato.edificio', fn ($e) => $e->where('cobrador_id', $v)))
            ->orderBy('fecha_cuota')->orderBy('nro_cuota')->get();

        // Pagos que el cliente declaró en el portal y Financiero todavía no verifica.
        $enVerificacion = PagoCliente::where('estado_registro', 'REG')->whereIn('cuota_id', $cuotas->pluck('id'))
            ->groupBy('cuota_id')->selectRaw('cuota_id, SUM(monto_bs) AS bs')->pluck('bs', 'cuota_id');

        return $cuotas->map(function (CuotaContrato $c) use ($enVerificacion, $hoy) {
            $monto = (float) $c->monto_bs;
            $cobrado = round((float) $c->cobrado_apr, 2);
            $enTramite = round((float) $c->en_tramite_bs + (float) ($enVerificacion[$c->id] ?? 0), 2);
            $saldo = max(0, round($monto - $cobrado, 2));

            return [
                'cuota' => $c, 'id' => $c->id, 'contrato_id' => $c->contrato_id,
                'empresa_id' => (int) $c->contrato->empresa_id, 'edificio_id' => $c->contrato->edificio_id,
                'fecha' => $c->fecha_cuota->toDateString(), 'monto' => $monto, 'cobrado' => $cobrado,
                'en_tramite' => $enTramite, 'saldo' => $saldo, 'disponible' => max(0, round($saldo - $enTramite, 2)),
                'vencida' => $saldo > 0 && $c->fecha_cuota->lt($hoy),
            ];
        });
    }

    /**
     * Totales de un grupo de cuotas.
     *
     * @return array{vencido:float, por_vencer:float, por_cobrar:float, cobrado:float, en_tramite:float, cuotas_pendientes:int, cuotas_vencidas:int}
     */
    public static function totales(Collection $cuotas): array
    {
        $pendientes = $cuotas->where('saldo', '>', 0);

        return [
            'vencido' => round($pendientes->where('vencida', true)->sum('saldo'), 2),
            'por_vencer' => round($pendientes->where('vencida', false)->sum('saldo'), 2),
            'por_cobrar' => round($pendientes->sum('saldo'), 2),
            'cobrado' => round($cuotas->sum('cobrado'), 2),
            'en_tramite' => round($cuotas->sum('en_tramite'), 2),
            'cuotas_pendientes' => $pendientes->count(),
            'cuotas_vencidas' => $pendientes->where('vencida', true)->count(),
        ];
    }

    /** @return Collection<int, array> totales por empresa (clave: empresa_id) */
    public function porEmpresa(array $filtro = []): Collection
    {
        return $this->cuotas($filtro)->groupBy('empresa_id')->map(fn ($g) => self::totales($g));
    }

    /** @return Collection<int, array> totales por contrato (clave: contrato_id) */
    public function porContrato(array $filtro = []): Collection
    {
        return $this->cuotas($filtro)->groupBy('contrato_id')->map(fn ($g) => self::totales($g));
    }

    /** Totales de una empresa (o de todo, sin filtro). */
    public function deEmpresa(int $empresaId): array
    {
        return self::totales($this->cuotas(['empresa_id' => $empresaId]));
    }
}
