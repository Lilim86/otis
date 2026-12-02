<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Departamento;
use Illuminate\Http\JsonResponse;

/** Listas cerradas del negocio, para llenar combos en el frontend en una sola petición. */
class CatalogoController extends Controller
{
    public function index(): JsonResponse
    {
        $claves = ['estados_registro', 'tipos_documento', 'expedido_en', 'tipos_persona', 'tipos_empresa', 'tipos_edificacion',
            'unidades_medida', 'rotacion', 'tipos_insumo', 'tipos_almacen', 'estados_cuota', 'situaciones_cuota', 'tipos_ingreso', 'tipos_fondo', 'monedas', 'tipos_cita', 'situaciones_cita', 'situaciones_visita', 'tipos_visita', 'motivos_movimiento', 'situaciones_pedido', 'tipos_cobro', 'metodos_pago', 'metodos_pago_portal', 'respaldos_pago', 'situaciones_tesoreria',
            'componentes', 'situaciones_emergencia', 'tipos_contrato_laboral', 'sexos', 'estados_civiles', 'motivos_retiro', 'tipos_asistencia', 'tipos_ausencia', 'tipos_planilla'];

        $datos = [];
        foreach ($claves as $clave) {
            $datos[$clave] = collect(config("sofia.{$clave}"))
                ->map(fn ($etiqueta, $codigo) => ['codigo' => $codigo, 'etiqueta' => $etiqueta])
                ->values();
        }

        // Las criticidades llevan su peso: el frontend las ordena y colorea con él.
        $datos['criticidades'] = collect(config('sofia.criticidades'))
            ->map(fn ($c, $codigo) => ['codigo' => $codigo, 'etiqueta' => $c['etiqueta'], 'descripcion' => $c['descripcion'], 'peso' => $c['peso']])->values();

        // Checklist de la visita (obs. 47): puntos y estados.
        foreach (['puntos' => 'checklist_puntos', 'estados' => 'checklist_estados'] as $origen => $clave) {
            $datos[$clave] = collect(config("sofia.checklist_visita.{$origen}"))->map(fn ($etiqueta, $codigo) => ['codigo' => $codigo, 'etiqueta' => $etiqueta])->values();
        }

        $datos['regionales'] = Departamento::orderBy('nombre')->get(['id', 'nombre']);

        return response()->json(['data' => $datos]);
    }
}
