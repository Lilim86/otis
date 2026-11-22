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
    ];

    /** Emergencia que originó la orden (si nació de una). */
    public function emergencia()
    {
        return $this->belongsTo(Emergencia::class, 'emergencia_id');
    }

    // Esta función conecta la orden con el repuesto utilizado
    public function repuesto()
    {
        return $this->belongsTo(Repuesto::class);
    }
}
