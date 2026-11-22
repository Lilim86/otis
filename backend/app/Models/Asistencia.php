<?php

namespace App\Models;

/** Un día de trabajo de una persona: si vino (y a qué hora), si faltó o si estaba de vacación, permiso o licencia. */
class Asistencia extends Auditable
{
    protected $table = 'asistencias';

    protected $fillable = ['personal_id', 'fecha', 'tipo', 'hora_entrada', 'hora_salida', 'minutos_atraso', 'horas_extra', 'observacion', 'estado'];

    protected function casts(): array
    {
        return ['fecha' => 'date:Y-m-d', 'horas_extra' => 'float', 'minutos_atraso' => 'integer'];
    }

    public function personal()
    {
        return $this->belongsTo(Personal::class, 'personal_id');
    }
}
