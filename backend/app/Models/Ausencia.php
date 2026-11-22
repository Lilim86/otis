<?php

namespace App\Models;

use App\Models\Concerns\TieneAprobacion;

/** Vacación, permiso o licencia pedida por un trabajador. El jefe la aprueba (APR) o la rechaza (ANL). */
class Ausencia extends Auditable
{
    use TieneAprobacion;

    protected $table = 'ausencias';

    protected $fillable = ['personal_id', 'tipo', 'fecha_inicio', 'fecha_fin', 'dias_habiles', 'con_goce', 'motivo', 'estado'];

    protected function casts(): array
    {
        return ['fecha_inicio' => 'date:Y-m-d', 'fecha_fin' => 'date:Y-m-d', 'dias_habiles' => 'float', 'con_goce' => 'boolean'];
    }

    public function personal()
    {
        return $this->belongsTo(Personal::class, 'personal_id');
    }
}
