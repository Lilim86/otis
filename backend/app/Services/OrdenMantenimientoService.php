<?php

namespace App\Services;

use App\Models\Insumo;
use App\Models\OrdenMantenimiento;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrdenMantenimientoService
{
    public function __construct(private InventarioService $inventario) {}

    /**
     * Finaliza la orden y saca del almacén el insumo utilizado (SALIDA en el kárdex, motivo CONSUMO).
     * Todo en una transacción: si el almacén no tiene saldo suficiente, la orden no se finaliza.
     * Ya no se toca repuestos.stock (módulo obsoleto).
     */
    public function finalizar(OrdenMantenimiento $orden): OrdenMantenimiento
    {
        if ($orden->situacion === 'Finalizado') {
            return $orden;
        }

        return DB::transaction(function () use ($orden) {
            if ($orden->insumo_id && $orden->cantidad_utilizada > 0) {
                if (! $orden->almacen_id) {
                    throw ValidationException::withMessages(['almacen_id' => 'Indica de qué almacén sale el insumo para finalizar la orden.']);
                }

                $this->inventario->registrar([
                    'almacen_id' => $orden->almacen_id,
                    'insumo_id' => $orden->insumo_id,
                    'tipo' => 'SALIDA',
                    'cantidad' => $orden->cantidad_utilizada,
                    'fecha' => today()->toDateString(),
                    'motivo' => 'CONSUMO',
                    'referencia' => "Orden {$orden->codigo_orden}",
                    'visita_id' => $orden->visita_id,
                    'costo_unitario_bs' => Insumo::find($orden->insumo_id)?->precio_compra_bs ?? 0,
                ]);
            }

            $orden->update(['situacion' => 'Finalizado']);

            return $orden;
        });
    }
}
