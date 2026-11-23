<?php

namespace App\Models;

class CuotaContrato extends Auditable
{
    protected $table = 'cuotas_contrato';

    protected $fillable = ['contrato_id', 'nro_cuota', 'fecha_cuota', 'estado_cuota', 'monto_bs', 'concepto', 'certificado', 'fecha_conformidad'];

    /** Situación calculada: VENCIDA si la fecha pasó y no está cobrada; si no, su estado_cuota. */
    protected $appends = ['situacion'];

    protected function casts(): array
    {
        return ['fecha_cuota' => 'date:Y-m-d', 'fecha_conformidad' => 'date:Y-m-d'];
    }

    public function getSituacionAttribute(): ?string
    {
        if (! $this->estado_cuota) {
            return null;
        }

        return $this->estado_cuota !== 'COBRADA' && $this->fecha_cuota && $this->fecha_cuota->lt(today()) ? 'VENCIDA' : $this->estado_cuota;
    }

    public function scopeVencidas($query)
    {
        return $query->where('estado_cuota', '!=', 'COBRADA')->whereDate('fecha_cuota', '<', today());
    }

    /** Solo cuotas de contratos aprobados (las demás no se cobran ni se cuentan). */
    public function scopeDeContratosAprobados($query)
    {
        return $query->whereHas('contrato', fn ($c) => $c->where('estado_registro', 'APR'));
    }

    public function contrato()
    {
        return $this->belongsTo(Contrato::class, 'contrato_id');
    }

    public function cobranzas()
    {
        return $this->hasMany(Cobranza::class, 'cuota_id');
    }

    /** Total ya cobrado de la cuota (sin contar cobranzas anuladas). */
    public function cobrado(): float
    {
        return (float) $this->cobranzas()->where('estado_registro', '!=', 'ANL')->sum('cobrado_bs');
    }

    /** Si lo cobrado cubre el monto, la cuota pasa a COBRADA. */
    public function actualizarPorCobros(): void
    {
        if ($this->estado_cuota !== 'COBRADA' && $this->cobrado() >= (float) $this->monto_bs && $this->cobrado() > 0) {
            $this->update(['estado_cuota' => 'COBRADA']);
        }
    }
}
