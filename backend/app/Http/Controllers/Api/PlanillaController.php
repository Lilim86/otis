<?php

namespace App\Http\Controllers\Api;

use App\Models\Planilla;
use App\Models\PlanillaDetalle;
use App\Services\PlanillaService;
use App\Services\RrhhService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PlanillaController extends CrudController
{
    protected string $modelo = Planilla::class;

    protected bool $conAprobacion = true;

    protected array $estadosSinEdicion = ['APR', 'ANL'];

    protected array $con = ['regional', 'detalles.personal.cargo'];

    protected array $buscar = ['periodo', 'observacion'];

    protected array $filtros = ['periodo', 'tipo', 'regional_id'];

    protected array $orden = [['periodo', 'desc']];

    protected array $padres = ['regional' => 'regional'];

    protected function reglas(?Model $registro): array
    {
        $regional = request()->input('regional_id', $registro?->regional_id);

        return [
            'periodo' => [
                'required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/',
                // Una sola planilla vigente por período y regional.
                Rule::unique('planillas', 'periodo')->where('tipo', request()->input('tipo', 'SUELDOS'))->where('regional_id', $regional)
                    ->where(fn ($q) => $q->where('estado_registro', '!=', 'ANL'))->whereNull('deleted_at')->ignore($registro?->getKey()),
            ],
            'tipo' => ['sometimes', Rule::in(array_keys(config('sofia.tipos_planilla')))],
            'regional_id' => ['nullable', $this->existe('departamentos')],
            'observacion' => ['nullable', 'string'],
            'detalles' => ['nullable', 'array'],
            'detalles.*.personal_id' => ['required', 'distinct', $this->existe('personal')],
            'detalles.*.haber_basico_bs' => ['required', 'numeric', 'gt:0'],
            'detalles.*.descuentos_bs' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    protected function datosParaGuardar(array $datos): array
    {
        unset($datos['detalles']);

        return $datos;
    }

    protected function despuesDeGuardar(Model $registro, Request $request): void
    {
        if ($request->has('detalles')) {
            app(PlanillaService::class)->guardarDetalles($registro, $request->input('detalles', []));
        }
    }

    public function aprobar(string $id)
    {
        $planilla = $this->buscarRegistro($id);

        abort_unless($planilla->detalles()->exists(), 422, 'La planilla no tiene personal para pagar.');
        $planilla->aprobar();

        return $this->recurso($planilla);
    }

    /** Arma la planilla del período con todo el personal y los cálculos de ley (o la recalcula si no está aprobada). */
    public function generar(Request $request, RrhhService $rrhh): JsonResponse
    {
        $f = $request->validate([
            'periodo' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'tipo' => ['nullable', Rule::in(array_keys(config('sofia.tipos_planilla')))],
            'regional_id' => ['nullable', $this->existe('departamentos')],
        ]);
        $planilla = $rrhh->generar($f['periodo'], $f['tipo'] ?? 'SUELDOS', $f['regional_id'] ?? null);

        abort_if($planilla->detalles->isEmpty(), 422, 'No hay personal con fecha de ingreso y haber básico en ese período: complétalo en su legajo.');

        return response()->json(['message' => "Planilla {$planilla->periodo} lista con {$planilla->detalles->count()} trabajador(es).", 'data' => $this->recurso($planilla)]);
    }

    /** Otros ingresos (bonos, comisiones) y anticipos de una persona; la fila se recalcula. */
    public function ajustarFila(Request $request, string $id, string $detalle, RrhhService $rrhh): JsonResponse
    {
        $f = $request->validate(['otros_ingresos_bs' => ['required', 'numeric', 'min:0', 'max:999999'], 'anticipos_bs' => ['required', 'numeric', 'min:0', 'max:999999']]);
        $fila = PlanillaDetalle::where('planilla_id', $this->buscarRegistro($id)->id)->findOrFail($detalle);

        return response()->json(['data' => $rrhh->ajustarFila($fila, (float) $f['otros_ingresos_bs'], (float) $f['anticipos_bs'])]);
    }

    /** Planilla completa en PDF (hoja horizontal), para firmas y para presentar. */
    public function pdf(string $id)
    {
        $planilla = $this->buscarRegistro($id)->load(['detalles.personal.cargo']);

        return Pdf::loadView('rrhh.planilla', ['d' => ['emisor' => config('sofia.emisor'), 'planilla' => $planilla]])
            ->setPaper('legal', 'landscape')->stream("Planilla_{$planilla->tipo}_{$planilla->periodo}.pdf");
    }

    /** Boletas de pago: una página por trabajador, para entregar y que firme su recibido. */
    public function boletas(string $id)
    {
        $planilla = $this->buscarRegistro($id)->load(['detalles.personal.cargo']);
        abort_if($planilla->detalles->isEmpty(), 422, 'La planilla no tiene personal.');

        return Pdf::loadView('rrhh.boletas', ['d' => ['emisor' => config('sofia.emisor'), 'planilla' => $planilla]])
            ->setPaper([0, 0, 612, 396])->stream("Boletas_{$planilla->periodo}.pdf");
    }
}
