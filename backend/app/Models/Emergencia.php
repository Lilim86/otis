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
        'prioridad',
        'objetivo_horas',
    ];

    /** Una sola escala: si llega la criticidad sin prioridad, la prioridad P1..P4 (y su tiempo objetivo) la sigue. */
    protected static function booted(): void
    {
        static::saving(function (self $e) {
            if ($e->criticidad && (! $e->prioridad || $e->isDirty('criticidad'))) {
                $p = \App\Services\Ingenieria\PrioridadFallasService::prioridadDe($e->criticidad);
                if ($p) {
                    $e->prioridad = $p;
                    $e->objetivo_horas = \App\Services\Ingenieria\PrioridadFallasService::objetivoHoras($p);
                }
            }
        });
    }

    protected function casts(): array
    {
        return [
            'personas_atrapadas' => 'boolean',
            'objetivo_horas' => 'integer',
            'alerta_supervisor_en' => 'datetime',
            'alerta_atraso_en' => 'datetime',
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

    /** Minutos esperando técnico (solo mientras no tiene uno asignado). */
    public function minutosEsperando(): ?int
    {
        return $this->tecnico_id || ! $this->created_at ? null : (int) $this->created_at->diffInMinutes(now());
    }

    /** Minutos en atención (desde que se le asignó técnico). */
    public function minutosEnAtencion(): ?int
    {
        return $this->tecnico_id && $this->fecha_asignacion ? (int) $this->fecha_asignacion->diffInMinutes(now()) : null;
    }

    /** Alerta: sin técnico y ya pasó la mitad (o más) de su tiempo objetivo. */
    public function enAlerta(): bool
    {
        $esperando = $this->minutosEsperando();

        return in_array($this->situacion, self::ABIERTAS, true) && $esperando !== null && $this->objetivo_horas
            && $esperando >= $this->objetivo_horas * 60 * (float) config('sofia.despacho.alerta_fraccion', 0.5);
    }
}
