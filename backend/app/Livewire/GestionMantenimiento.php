<?php

namespace App\Livewire;

use App\Models\OrdenMantenimiento;
use App\Models\Repuesto;
use App\Services\OrdenMantenimientoService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class GestionMantenimiento extends Component
{
    public $ordenes;

    public $lista_repuestos;

    public $orden_id;

    public $codigo_orden;

    public $equipo_ascensor;

    public $fecha_programada;

    public $situacion = 'Pendiente';

    public $descripcion_trabajo;

    public $repuesto_id;

    public $cantidad_utilizada;

    public function render()
    {
        // Traemos las órdenes y los repuestos que tengan stock disponible
        $this->ordenes = OrdenMantenimiento::with('repuesto')->orderBy('fecha_programada', 'desc')->get();
        $this->lista_repuestos = Repuesto::where('stock', '>', 0)->get();

        return view('livewire.gestion-mantenimiento');
    }

    public function guardar()
    {
        $this->validate([
            'codigo_orden' => 'required|string|unique:orden_mantenimientos,codigo_orden,'.$this->orden_id,
            'equipo_ascensor' => 'required|string',
            'fecha_programada' => 'required|date',
            'descripcion_trabajo' => 'required|string',

            'cantidad_utilizada' => 'nullable|numeric|min:0',
            'repuesto_id' => 'nullable|exists:repuestos,id',
            'situacion' => 'required|in:Pendiente,En Proceso,Finalizado',
        ]);

        OrdenMantenimiento::updateOrCreate(
            ['id' => $this->orden_id],
            [
                'codigo_orden' => $this->codigo_orden,
                'equipo_ascensor' => $this->equipo_ascensor,
                'fecha_programada' => $this->fecha_programada,
                'situacion' => $this->situacion,
                'descripcion_trabajo' => $this->descripcion_trabajo,
                'repuesto_id' => $this->repuesto_id ?: null,
                'cantidad_utilizada' => $this->cantidad_utilizada ?: 0,
            ]
        );

        $this->limpiarCampos();
    }

    public function finalizarOrden($id)
    {
        // Misma regla que la API: el insumo sale del almacén (kárdex); ya no se descuenta repuestos.stock.
        try {
            app(OrdenMantenimientoService::class)->finalizar(OrdenMantenimiento::findOrFail($id));
        } catch (ValidationException $e) {
            session()->flash('error', collect($e->errors())->flatten()->first());
        }
    }

    public function eliminar($id)
    {
        OrdenMantenimiento::findOrFail($id)->delete();
    }

    public function limpiarCampos()
    {
        $this->reset(['orden_id', 'codigo_orden', 'equipo_ascensor', 'fecha_programada', 'descripcion_trabajo', 'repuesto_id', 'cantidad_utilizada']);
        $this->situacion = 'Pendiente';
    }
}
