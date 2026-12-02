<?php

namespace App\Http\Controllers\Api;

use App\Models\Contrato;
use App\Models\Edificio;
use App\Models\Empresa;
use App\Services\ContratoService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Contratos de mantenimiento. «El contrato manda»: cubre equipos concretos (contrato_equipo), un equipo no puede estar
 * en dos contratos aprobados que se cruzan, y al aprobarlo nacen sus cuotas y su cronograma (ContratoService).
 */
class ContratoController extends CrudController
{
    protected string $modelo = Contrato::class;

    protected ?string $montoTotal = 'monto_total';

    protected bool $conAprobacion = true;

    protected array $con = ['empresa', 'edificio', 'regional', 'equipos:equipos.id,equipos.codigo,equipos.descripcion,equipos.edificio_id'];

    protected array $buscar = ['codigo_contrato', 'unidad_oficina'];

    protected array $filtros = ['empresa_id', 'edificio_id', 'regional_id', 'unidad_oficina'];

    protected array $orden = [['fecha_inicio', 'desc']];

    protected array $fechas = ['fecha_inicio', 'fecha_fin'];

    /** Totales como en la grilla "Datos de contratos" del SOFIA. Saldo sin cuotas = monto_total − total_cuotas_bs. */
    protected array $sumas = [
        'total_cuotas_bs' => ['cuotas', 'monto_bs'],
        'total_facturado_bs' => ['cobranzasAprobadas', 'monto_facturado'],
        'total_cobrado_bs' => ['cobranzasAprobadas', 'cobrado_bs'],
    ];

    protected array $dependientes = ['cobranzas' => 'cobranzas', 'cuotas' => 'cuotas'];

    protected array $padres = ['empresa' => 'empresa', 'edificio' => 'edificio', 'regional' => 'regional'];

    public function __construct(private ContratoService $contratos) {}

    protected function reglas(?Model $registro): array
    {
        $edificioId = request('edificio_id', $registro?->edificio_id);

        return [
            'codigo_contrato' => ['nullable', 'string', 'max:30', $this->unico('contratos', 'codigo_contrato', $registro)],
            'empresa_id' => ['required', $this->existe('empresas'), function ($a, $v, $fallar) use ($registro) {
                if ((int) $v !== (int) $registro?->empresa_id && ($motivo = $this->contratos->bloqueoEmpresa(Empresa::find($v)))) {
                    $fallar($motivo);
                }
            }],
            'edificio_id' => ['required', $this->existe('edificios'), function ($atributo, $valor, $fallar) use ($registro) {
                $edificio = Edificio::find($valor);
                // Sincronía con Edificios: si el edificio ya tiene un cliente asignado, el contrato debe ser de ese cliente.
                if ($edificio?->empresa_id && (int) $edificio->empresa_id !== (int) request('empresa_id', $registro?->empresa_id)) {
                    $fallar('Ese edificio pertenece a otro cliente. Elige el cliente del edificio o cambia el edificio.');
                } elseif ((int) $valor !== (int) $registro?->edificio_id && ($motivo = $this->contratos->bloqueoEdificio($edificio))) {
                    $fallar($motivo);
                }
            }],
            'regional_id' => ['nullable', $this->existe('departamentos')],
            'unidad_oficina' => ['nullable', 'string', 'max:20'],
            'fecha_inicio' => ['required', 'date'],
            'fecha_fin' => ['required', 'date', 'after_or_equal:fecha_inicio'],
            'monto_total' => ['required', 'numeric', 'min:0', function ($a, $v, $fallar) use ($registro) {
                // El monto no puede quedar por debajo de lo que ya suman sus cuotas.
                if ($registro && ($cuotas = $this->contratos->totalCuotas($registro)) > round((float) $v, 2)) {
                    $fallar('Las cuotas del contrato ya suman '.ContratoService::bs($cuotas).': el monto no puede ser menor.');
                }
            }],
            'intervalo_dias_habiles' => ['nullable', 'integer', 'min:5', 'max:120'],
            // Ascensores que cubre el contrato (del mismo edificio y activos).
            'equipo_ids' => ['sometimes', 'array', function ($a, $v, $fallar) use ($edificioId, $registro) {
                $ids = array_map('intval', (array) $v);
                if ($motivo = $this->contratos->validarEquipos($ids, $edificioId ? (int) $edificioId : null)) {
                    $fallar($motivo);

                    return;
                }
                // Si el contrato ya está aprobado, sus equipos no pueden cruzarse con otro contrato aprobado.
                if ($registro?->estado_registro === 'APR') {
                    $choques = $this->contratos->equiposSuperpuestos($ids, Carbon::parse(request('fecha_inicio', $registro->fecha_inicio))->toDateString(), Carbon::parse(request('fecha_fin', $registro->fecha_fin))->toDateString(), $registro->id);
                    if ($choques->isNotEmpty()) {
                        $fallar($this->contratos->mensajeSuperpuestos($choques));
                    }
                }
            }],
            'equipo_ids.*' => ['integer'],
        ];
    }

    protected function datosParaGuardar(array $datos): array
    {
        unset($datos['equipo_ids']);

        return $datos;
    }

    protected function despuesDeGuardar(Model $registro, Request $request): void
    {
        if ($request->has('equipo_ids')) {
            $registro->equipos()->sync(array_map('intval', (array) $request->input('equipo_ids', [])));
        }
    }

    /** Aprobar genera las cuotas (si no tiene) y el cronograma; antes valida edificio, cliente, equipos y monto. */
    public function aprobar(string $id)
    {
        return $this->recurso($this->contratos->aprobar($this->buscarRegistro($id)));
    }
}
