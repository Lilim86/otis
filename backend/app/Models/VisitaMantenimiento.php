<?php

namespace App\Models;

class VisitaMantenimiento extends Auditable
{
    protected $table = 'visitas_mantenimiento';

    protected $fillable = [
        'contrato_id', 'nro_visita', 'tipo', 'fecha_programada', 'fecha_realizada', 'situacion', 'tecnico_id',
        'descripcion', 'informe', 'iniciada_en', 'calificacion', 'comentario_cliente', 'solicitada_por', 'estado',
        'prioridad', 'motivo_prioridad', 'objetivo_respuesta_en', 'asignada_automaticamente', 'orden_ruta', 'equipo_id',
    ];

    /**
     * Cuando la visita queda REALIZADA, la emergencia que la originó pasa a "Solucionado" (con su hora):
     * así la falla cuenta en la confiabilidad y en el nivel de servicio.
     */
    protected static function booted(): void
    {
        // Al reprogramar, la visita pasa a la fecha nueva y se guarda la que tenía antes (obs. 37).
        static::saving(function (self $visita) {
            if ($visita->exists && $visita->situacion === 'REPROGRAMADA' && $visita->isDirty('fecha_programada') && ! $visita->fecha_programada_original) {
                $visita->fecha_programada_original = $visita->getOriginal('fecha_programada');
            }
        });

        static::updated(function (self $visita) {
            if ($visita->wasChanged('situacion') && $visita->situacion === 'REALIZADA') {
                Emergencia::where('visita_id', $visita->id)->whereIn('situacion', Emergencia::ABIERTAS)->get()
                    ->each(fn (Emergencia $e) => $e->forceFill(['situacion' => 'Solucionado', 'fecha_solucion' => now()])->save());
            }
        });
    }

    /** Situaciones que esperan fecha (la regla única de «atrasada» las usa). */
    public const AGENDADAS = ['PROGRAMADA', 'REPROGRAMADA'];

    /** Situaciones que todavía no se cerraron (cuentan para «próxima»). */
    public const PENDIENTES = ['PROGRAMADA', 'REPROGRAMADA', 'SOLICITADA'];

    /** Regla única: atrasada = programada o reprogramada con fecha anterior a hoy. Panel, cronograma y portal la usan. */
    public function scopeAtrasadas($query)
    {
        return $query->whereIn('visitas_mantenimiento.situacion', self::AGENDADAS)->whereDate('visitas_mantenimiento.fecha_programada', '<', today());
    }

    /** Regla única: próximas = pendientes con fecha de hoy en adelante, la más cercana primero. */
    public function scopeProximas($query)
    {
        return $query->whereIn('visitas_mantenimiento.situacion', self::PENDIENTES)->whereDate('visitas_mantenimiento.fecha_programada', '>=', today())
            ->orderBy('visitas_mantenimiento.fecha_programada');
    }

    public function esAtrasada(): bool
    {
        return in_array($this->situacion, self::AGENDADAS, true) && $this->fecha_programada?->lt(today());
    }

    protected function casts(): array
    {
        return ['fecha_programada_original' => 'date:Y-m-d', 'fecha_programada' => 'date:Y-m-d', 'fecha_realizada' => 'date:Y-m-d', 'firmado_en' => 'datetime', 'iniciada_en' => 'datetime', 'objetivo_respuesta_en' => 'datetime', 'asignada_automaticamente' => 'boolean', 'checklist' => 'array', 'adelantada_por_riesgo' => 'boolean', 'alerta_atraso_en' => 'datetime'];
    }

    public function contrato()
    {
        return $this->belongsTo(Contrato::class, 'contrato_id');
    }

    /** Equipo que se revisó o que falló. */
    public function equipo()
    {
        return $this->belongsTo(Equipo::class, 'equipo_id');
    }

    /** Emergencias que esta visita atiende. */
    public function emergencias()
    {
        return $this->hasMany(Emergencia::class, 'visita_id');
    }

    public function tecnico()
    {
        return $this->belongsTo(Personal::class, 'tecnico_id');
    }
}
