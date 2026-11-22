<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Fila de la planilla: lo que gana, lo que se le descuenta y lo que cobra una persona en el período. */
class PlanillaDetalle extends Model
{
    protected $table = 'planilla_detalles';

    protected $fillable = [
        'planilla_id', 'personal_id', 'haber_basico_bs', 'descuentos_bs', 'liquido_bs',
        'dias_trabajados', 'bono_antiguedad_bs', 'horas_extra_bs', 'otros_ingresos_bs', 'total_ganado_bs',
        'afp_bs', 'aporte_solidario_bs', 'rc_iva_bs', 'faltas_atrasos_bs', 'anticipos_bs', 'patronal_bs',
    ];

    public function personal()
    {
        return $this->belongsTo(Personal::class, 'personal_id');
    }

    public function planilla()
    {
        return $this->belongsTo(Planilla::class, 'planilla_id');
    }
}
