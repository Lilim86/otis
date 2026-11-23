<?php

namespace App\Livewire;

use App\Models\OrdenMantenimiento;
use App\Models\Almacen;
use App\Models\Equipo;
use App\Models\Insumo;
use App\Services\OrdenMantenimientoService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class GestionMantenimiento extends Component
{
    public $ordenes;

    public $lista_insumos;

    public $lista_almacenes;

    public $lista_equipos;

    public $orden_id;

    public $codigo_orden;

    public $equipo_ascensor;

    public $fecha_programada;

    public $situacion = 'Pendiente';

    public $descripcion_trabajo;

    public $insumo_id;

    public $almacen_id;

    public $equipo_id;

    public $cantidad_utilizada;

    public function render()
    {
        // Modelo técnico único: equipos, insumos del kárdex y almacenes (los repuestos viejos son solo histórico).
        $this->ordenes = OrdenMantenimiento::with(['insumo', 'repuesto', 'equipo.edificio'])->orderBy('fecha_programada', 'desc')->get();
        $this->lista_insumos = Insumo::where('estado_registro', '!=', 'ANL')->where('tipo', '!=', 'SERVICIO')->orderBy('descripcion')->get();
        $this->lista_almacenes = Almacen::where('estado', true)->orderBy('nombre')->get();
        $this->lista_equipos = Equipo::with('edificio')->where('estado', true)->where('estado_registro', '!=', 'ANL')->orderBy('codigo')->get();

        return view('livewire.gestion-mantenimiento');
    }

    public function guardar()
    {
        $this->validate([
            'codigo_orden' => 'required|string|unique:orden_mantenimientos,codigo_orden,'.$this->orden_id,
            'equipo_id' => 'required|exists:equipos,id',
            'fecha_programada' => 'required|date',
            'descripcion_trabajo' => 'required|string',

            'cantidad_utilizada' => 'nullable|numeric|min:0',
            'insumo_id' => 'nullable|exists:insumos,id',
            'almacen_id' => 'nullable|required_with:insumo_id|exists:almacenes,id',
            // «Finalizado» solo con el botón (descuenta del almacén).
            'situacion' => 'required|in:Pendiente,En Proceso',
        ]);

        OrdenMantenimiento::updateOrCreate(
            ['id' => $this->orden_id],
            [
                'codigo_orden' => $this->codigo_orden,
                'equipo_id' => $this->equipo_id,
                'equipo_ascensor' => Equipo::find($this->equipo_id)?->codigo,
                'fecha_programada' => $this->fecha_programada,
                'situacion' => $this->situacion,
                'descripcion_trabajo' => $this->descripcion_trabajo,
                'insumo_id' => $this->insumo_id ?: null,
                'almacen_id' => $this->almacen_id ?: null,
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
        $this->reset(['orden_id', 'codigo_orden', 'equipo_ascensor', 'fecha_programada', 'descripcion_trabajo', 'insumo_id', 'almacen_id', 'equipo_id', 'cantidad_utilizada']);
        $this->situacion = 'Pendiente';
    }
}
