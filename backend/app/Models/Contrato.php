<?php

namespace App\Models;

use App\Models\Concerns\TieneAprobacion;

class Contrato extends Auditable
{
    use TieneAprobacion;

    protected $table = 'contratos';

    protected $fillable = [
        'empresa_id',
        'edificio_id',
        'fecha_inicio',
        'fecha_fin',
        'monto_total',
        'estado',
        'codigo_contrato',
        'regional_id',
        'unidad_oficina',
        'intervalo_dias_habiles',
    ];

    protected function casts(): array
    {
        return ['intervalo_dias_habiles' => 'integer'];
    }

    /** Solo los contratos aprobados generan cuotas y visitas, se cobran y cuentan en panel, alertas, portal y reportes. */
    public function scopeAprobados($query)
    {
        return $query->where('contratos.estado_registro', 'APR');
    }

    /** Aprobado y dentro de fechas (hoy). */
    public function scopeVigentes($query)
    {
        return $query->aprobados()->whereDate('contratos.fecha_inicio', '<=', today())->whereDate('contratos.fecha_fin', '>=', today());
    }

    public function estaVigente(): bool
    {
        return $this->estado_registro === 'APR'
            && \Illuminate\Support\Carbon::parse($this->fecha_inicio)->lte(today()) && \Illuminate\Support\Carbon::parse($this->fecha_fin)->gte(today());
    }

    /** Ascensores que cubre el contrato. */
    public function equipos()
    {
        return $this->belongsToMany(Equipo::class, 'contrato_equipo')->withTimestamps();
    }

    public function empresa()
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function edificio()
    {
        return $this->belongsTo(Edificio::class, 'edificio_id');
    }

    public function cobranzas()
    {
        return $this->hasMany(Cobranza::class, 'contrato_id');
    }

    /** Solo las cobranzas aprobadas: lo único que cuenta como facturado y cobrado. */
    public function cobranzasAprobadas()
    {
        return $this->cobranzas()->where('estado_registro', 'APR');
    }

    public function regional()
    {
        return $this->belongsTo(Departamento::class, 'regional_id');
    }

    public function cuotas()
    {
        return $this->hasMany(CuotaContrato::class, 'contrato_id');
    }

    public function visitas()
    {
        return $this->hasMany(VisitaMantenimiento::class, 'contrato_id');
    }
}
