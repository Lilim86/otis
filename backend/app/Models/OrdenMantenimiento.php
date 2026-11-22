<?php

namespace App\Models;

class OrdenMantenimiento extends Auditable
{
    protected $fillable = [
        'codigo_orden',
        'equipo_ascensor',
        'fecha_programada',
        'situacion',
        'descripcion_trabajo',
        'repuesto_id',
        'cantidad_utilizada',
        'emergencia_id',
        'equipo_id',
        'visita_id',
        'insumo_id',
        'almacen_id',
    ];

    public function equipo()
    {
        return $this->belongsTo(Equipo::class, 'equipo_id');
    }

    public function visita()
    {
        return $this->belongsTo(VisitaMantenimiento::class, 'visita_id');
    }

    /** Insumo (repuesto o material) que se usa: sale del almacén al finalizar la orden. */
    public function insumo()
    {
        return $this->belongsTo(Insumo::class, 'insumo_id');
    }

    public function almacen()
    {
        return $this->belongsTo(Almacen::class, 'almacen_id');
    }

    /** Emergencia que originó la orden (si nació de una). */
    public function emergencia()
    {
        return $this->belongsTo(Emergencia::class, 'emergencia_id');
    }

    // Histórico (módulo obsoleto): repuesto de la tabla vieja; ahora se usa insumo_id.
    public function repuesto()
    {
        return $this->belongsTo(Repuesto::class);
    }
}
