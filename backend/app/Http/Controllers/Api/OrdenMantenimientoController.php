<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\RegistroResource;
use App\Models\Equipo;
use App\Models\OrdenMantenimiento;
use App\Services\OrdenMantenimientoService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class OrdenMantenimientoController extends CrudController
{
    protected string $modelo = OrdenMantenimiento::class;

    protected array $con = ['equipo.edificio', 'insumo', 'almacen', 'emergencia', 'visita', 'repuesto'];

    protected array $buscar = ['codigo_orden', 'equipo_ascensor', 'descripcion_trabajo'];

    protected array $filtros = ['situacion', 'equipo_id', 'insumo_id', 'emergencia_id', 'visita_id'];

    protected array $orden = [['fecha_programada', 'desc']];

    protected array $fechas = ['fecha_programada'];

    protected array $padres = ['equipo' => 'equipo'];

    protected function reglas(?Model $registro): array
    {
        return [
            'codigo_orden' => ['required', 'string', 'max:255', $this->unico('orden_mantenimientos', 'codigo_orden', $registro)],
            // El equipo es la referencia; equipo_ascensor queda como texto histórico y se completa con su código.
            'equipo_id' => ['required', $this->existe('equipos')],
            'equipo_ascensor' => ['nullable', 'string', 'max:255'],
            'fecha_programada' => ['required', 'date'],
            // "Finalizado" solo se alcanza con finalizar(), que descuenta el stock.
            'situacion' => ['sometimes', 'in:Pendiente,En Proceso'],
            'descripcion_trabajo' => ['required', 'string'],
            // Lo que se usa sale del almacén al finalizar (los repuestos viejos quedan solo como histórico).
            'insumo_id' => ['nullable', $this->existe('insumos')],
            'almacen_id' => ['nullable', 'required_with:insumo_id', $this->existe('almacenes')],
            'cantidad_utilizada' => ['nullable', 'integer', 'min:0'],
            'visita_id' => ['nullable', Rule::exists('visitas_mantenimiento', 'id')->whereNull('deleted_at')],
            // Si la orden nace de una emergencia (su repuesto alimenta las sugerencias del despacho).
            'emergencia_id' => ['nullable', $this->existe('emergencias')],
        ];
    }

    protected function datosParaGuardar(array $datos): array
    {
        if (empty($datos['equipo_ascensor']) && ! empty($datos['equipo_id'])) {
            $datos['equipo_ascensor'] = Equipo::find($datos['equipo_id'])?->codigo;
        }

        return $datos;
    }

    protected function valoresPorDefecto(): array
    {
        return ['situacion' => 'Pendiente'];
    }

    public function finalizar(string $id, OrdenMantenimientoService $servicio): RegistroResource
    {
        $orden = $servicio->finalizar($this->buscarRegistro($id));

        return new RegistroResource($orden->load($this->con));
    }
}
