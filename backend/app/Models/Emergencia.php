<?php

namespace App\Models;

/**
 * Falla reportada en un equipo (ascensor). Tiene su criticidad (la que confirma la oficina) y la sugerida por el
 * clasificador, con el componente y el repuesto probables; el técnico asignado y los tiempos de atención.
 */
class Emergencia extends Auditable
{
    protected $table = 'emergencias';

    public const ABIERTAS = ['Reportado', 'En Proceso'];

    protected $fillable = [
        'equipo_id',
        'ascensor_id', // histórico: los ascensores pasaron a equipos
        'gravedad',
        'descripcion_fallo',
        'situacion',
        'criticidad',
        'personas_atrapadas',
        'fecha_llegada',
    ];

    protected function casts(): array
    {
        return [
            'personas_atrapadas' => 'boolean',
            'confianza_sugerencia' => 'float',
            'fecha_asignacion' => 'datetime',
            'fecha_llegada' => 'datetime',
            'fecha_solucion' => 'datetime',
        ];
    }

    /** Gravedad heredada (Leve, Moderada, Crítica) que corresponde a una criticidad. */
    public static function gravedadDe(?string $criticidad): ?string
    {
        return config("sofia.criticidades.{$criticidad}.gravedad");
    }

    public static function pesoDe(?string $criticidad): int
    {
        return (int) config("sofia.criticidades.{$criticidad}.peso", 0);
    }

    public function equipo()
    {
        return $this->belongsTo(Equipo::class, 'equipo_id');
    }

    /** Visita correctiva creada para atenderla. */
    public function visita()
    {
        return $this->belongsTo(VisitaMantenimiento::class, 'visita_id');
    }

    /** Histórico (módulo obsoleto): ascensor de antes de unificar el modelo técnico. */
    public function ascensor()
    {
        return $this->belongsTo(Ascensor::class, 'ascensor_id');
    }

    public function tecnico()
    {
        return $this->belongsTo(Personal::class, 'tecnico_id');
    }

    /** Repuesto (insumo del almacén) que probablemente haga falta. */
    public function insumoSugerido()
    {
        return $this->belongsTo(Insumo::class, 'insumo_sugerido_id');
    }

    /** Histórico (módulo obsoleto): sugerencia hecha sobre la tabla de repuestos. */
    public function repuestoSugerido()
    {
        return $this->belongsTo(Repuesto::class, 'repuesto_sugerido_id');
    }

    public function ordenes()
    {
        return $this->hasMany(OrdenMantenimiento::class, 'emergencia_id');
    }
}
