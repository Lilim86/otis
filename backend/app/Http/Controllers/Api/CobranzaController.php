<?php

namespace App\Http\Controllers\Api;

use App\Models\Cobranza;
use App\Models\CuotaContrato;
use App\Services\CobranzaService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CobranzaController extends CrudController
{
    protected string $modelo = Cobranza::class;

    protected ?array $agruparPor = ['metodo_pago', 'sofia.metodos_pago'];

    protected ?string $montoTotal = 'cobrado_bs';

    // `estado` significa pagado/pendiente, no activo/inactivo.
    protected bool $usaEstado = false;

    protected bool $conAprobacion = true;

    protected array $con = ['contrato.empresa', 'contrato.edificio', 'cuota', 'cuentaBancaria.banco', 'cobrador'];

    protected array $buscar = ['concepto', 'nro_factura', 'nro_recibo', 'nro_talonario', 'comprobante_deposito', 'factura_a_nombre'];

    /** El dinero aprobado no se edita: si hubo un error, se anula (y la cuota se reabre). */
    protected array $estadosSinEdicion = ['APR', 'ANL'];

    protected array $filtros = ['contrato_id', 'cuota_id', 'cuenta_bancaria_id', 'cobrador_id'];

    protected array $fechas = ['fecha_cobro', 'fecha_facturacion'];

    protected array $orden = [['fecha_cobro', 'desc']];

    protected array $padres = ['contrato' => 'contrato'];

    protected function reglas(?Model $registro): array
    {
        $contrato = request()->input('contrato_id', $registro?->contrato_id);

        return [
            'contrato_id' => ['required', $this->existe('contratos'), function ($a, $v, $fallar) use ($registro) {
                // Solo se cobra a contratos aprobados, con edificio y cliente no anulados.
                if ((int) $v !== (int) $registro?->contrato_id && ($motivo = app(\App\Services\ContratoService::class)->bloqueo(\App\Models\Contrato::with(['edificio', 'empresa'])->find($v)))) {
                    $fallar($motivo);
                }
            }],
            // La cuota debe ser del mismo contrato de la cobranza.
            'cuota_id' => ['nullable', Rule::exists('cuotas_contrato', 'id')->whereNull('deleted_at')->where('contrato_id', $contrato)],
            'concepto' => ['required', 'string', 'max:255'],
            'monto_facturado' => ['required', 'numeric', 'min:0'],
            'fecha_cobro' => ['required', 'date'],
            'nro_factura' => ['nullable', 'string', 'max:255'],
            'fecha_facturacion' => ['nullable', 'date'],
            'nit_facturado' => ['nullable', 'string', 'max:30'],
            'factura_a_nombre' => ['nullable', 'string', 'max:255'],
            'cuenta_bancaria_id' => ['nullable', $this->existe('cuentas_bancarias')],
            'cobrador_id' => ['nullable', $this->existe('personas')],
            'comprobante_deposito' => ['nullable', 'string', 'max:40'],
            // El recibo oficial lo numera el sistema al aprobar; aquí solo va la referencia del talonario físico.
            'nro_talonario' => ['nullable', 'string', 'max:40'],
            'cobrado_bs' => ['nullable', 'numeric', 'min:0'],
            'cobrado_usd' => ['nullable', 'numeric', 'min:0'],
            'tipo_cobro' => ['nullable', Rule::in(array_keys(config('sofia.tipos_cobro')))],
            // Toda cobranza dice cómo se pagó (sale en el recibo).
            'metodo_pago' => ['required', Rule::in(array_keys(config('sofia.metodos_pago')))],
            'nro_cheque' => ['nullable', 'string', 'max:30'],
            'banco_cheque' => ['nullable', 'string', 'max:80'],
        ];
    }

    /** Lo que cobra un cobrador lo aprueba Tesorería desde su bandeja: ahí nace el ingreso. */
    public function aprobar(string $id)
    {
        $situacion = Cobranza::whereKey($id)->value('situacion_tesoreria');
        abort_if($situacion !== null && $situacion !== 'APROBADO', 409, 'Este cobro es de un cobrador: se aprueba en Tesorería → Cobros de cobradores.');

        // Al aprobar nace el número de recibo y, si cubre la cuota, la cuota queda cobrada.
        return $this->recurso(app(CobranzaService::class)->aprobar($this->buscarRegistro($id)));
    }

    /** Anular una cobranza (aunque esté aprobada) reabre su cuota y anula su ingreso de Tesorería. */
    public function anular(string $id)
    {
        return $this->recurso(app(CobranzaService::class)->anular($this->buscarRegistro($id)));
    }

    /** Una cobranza aprobada no va a la papelera: se anula, para que quede su rastro y se reabra la cuota. */
    protected function impedirEliminacion(Model $registro, Request $request): ?\Illuminate\Http\JsonResponse
    {
        if ($registro->estado_registro === 'APR') {
            return response()->json(['message' => 'Una cobranza aprobada no se elimina: anúlala y su cuota vuelve a quedar pendiente.'], 409);
        }

        return parent::impedirEliminacion($registro, $request);
    }

    public function destroy(Request $request, string $id): \Illuminate\Http\JsonResponse
    {
        $cuota = $this->buscarRegistro($id)->cuota;
        $respuesta = parent::destroy($request, $id);
        app(CobranzaService::class)->recalcularCuota($cuota);

        return $respuesta;
    }

    protected function valoresPorDefecto(): array
    {
        // Una cobranza nueva nace pendiente.
        return ['estado' => false];
    }

    /**
     * La cuota avanza sola, pero solo con lo aprobado: una cobranza en REG la deja «en trámite» (FACTURADA);
     * la cuota queda COBRADA cuando las cobranzas APR la cubren.
     */
    protected function despuesDeGuardar(Model $registro, Request $request): void
    {
        $servicio = app(CobranzaService::class);
        $servicio->recalcularCuota($registro->cuota_id ? CuotaContrato::find($registro->cuota_id) : null);

        // Si se cambió la cuota de la cobranza, la anterior también se recalcula.
        if ($registro->wasChanged('cuota_id') && ($anterior = $registro->getPrevious()['cuota_id'] ?? null)) {
            $servicio->recalcularCuota(CuotaContrato::find($anterior));
        }
    }
}
