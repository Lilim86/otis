<?php

namespace App\Http\Controllers\Api;

use App\Models\Contrato;
use App\Models\CuotaContrato;
use App\Services\ContratoService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CuotaContratoController extends CrudController
{
    protected string $modelo = CuotaContrato::class;

    protected ?array $agruparPor = ['estado_cuota', 'sofia.estados_cuota'];

    protected ?string $montoTotal = 'monto_bs';

    protected array $con = ['contrato:id,codigo_contrato,empresa_id,edificio_id,monto_total,estado_registro', 'contrato.empresa:id,denominacion'];

    protected array $buscar = ['concepto', 'certificado'];

    protected array $filtros = ['contrato_id', 'estado_cuota'];

    protected array $fechas = ['fecha_cuota', 'fecha_conformidad'];

    protected array $orden = [['contrato_id', 'asc'], ['nro_cuota', 'asc']];

    protected array $dependientes = ['cobranzas' => 'cobranzas'];

    protected array $padres = ['contrato' => 'contrato'];

    public function __construct(private ContratoService $contratos) {}

    /** ?situacion=VENCIDA (o cualquier estado) filtra por la situación calculada. */
    protected function filtrosExtra(Builder $consulta, Request $request): void
    {
        $situacion = $request->query('situacion');
        if ($situacion === 'VENCIDA') {
            $consulta->vencidas();
        } elseif ($situacion) {
            $consulta->where('estado_cuota', $situacion)
                ->when($situacion !== 'COBRADA', fn ($q) => $q->whereDate('fecha_cuota', '>=', today()));
        }
    }

    protected function reglas(?Model $registro): array
    {
        $contrato = request()->input('contrato_id', $registro?->contrato_id);

        return [
            'contrato_id' => ['required', $this->existe('contratos'), function ($a, $v, $fallar) use ($registro) {
                $c = Contrato::with(['edificio', 'empresa'])->find($v);
                if ((int) $v !== (int) $registro?->contrato_id && ($motivo = $this->contratos->bloqueo($c, exigirAprobado: false))) {
                    $fallar($motivo);
                }
            }],
            'nro_cuota' => [
                'required', 'integer', 'min:1', 'max:999',
                Rule::unique('cuotas_contrato', 'nro_cuota')->where('contrato_id', $contrato)->whereNull('deleted_at')->ignore($registro?->getKey()),
            ],
            'fecha_cuota' => ['required', 'date'],
            'estado_cuota' => ['sometimes', Rule::in(array_keys(config('sofia.estados_cuota')))],
            'monto_bs' => ['required', 'numeric', 'min:0', function ($a, $v, $fallar) use ($registro, $contrato) {
                // La suma de las cuotas no puede pasar el monto del contrato.
                $c = Contrato::find($contrato);
                if ($c) {
                    $otras = $this->contratos->totalCuotas($c, $registro?->getKey());
                    $disponible = round((float) $c->monto_total - $otras, 2);
                    if (round((float) $v, 2) > $disponible) {
                        $fallar('Con esta cuota se pasaría del monto del contrato ('.ContratoService::bs($c->monto_total).'): quedan '.ContratoService::bs($disponible).' sin cuotas.');
                    }
                }
            }],
            'concepto' => ['nullable', 'string', 'max:255'],
            'certificado' => ['nullable', 'string', 'max:255'],
            'fecha_conformidad' => ['nullable', 'date'],
        ];
    }
}
