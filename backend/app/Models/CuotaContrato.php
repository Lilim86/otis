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

    /** Total cobrado de la cuota: solo cuentan las cobranzas aprobadas (APR). */
    public function cobrado(): float
    {
        return (float) $this->cobranzas()->where('estado_registro', 'APR')->sum('cobrado_bs');
    }

    /** Lo cobrado que todavía no se aprueba (cobranzas en REG): no es saldo pagado, pero ya no se puede volver a cobrar. */
    public function enTramite(): float
    {
        return (float) $this->cobranzas()->where('estado_registro', 'REG')->sum('cobrado_bs');
    }

    /** Recalcula el estado de la cuota con lo aprobado (ver CobranzaService::recalcularCuota). */
    public function actualizarPorCobros(): void
    {
        app(\App\Services\CobranzaService::class)->recalcularCuota($this);
    }
}
