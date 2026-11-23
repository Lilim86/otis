<?php

namespace App\Models;

/**
 * Trabajador de la empresa: su legajo (datos personales, contrato, sueldo, seguridad social y cuenta de pago),
 * su asistencia, sus vacaciones/permisos/licencias y, si se fue, su retiro con el finiquito.
 */
class Personal extends Auditable
{
    protected $table = 'personal';

    protected $fillable = [
        'cargo_id', 'profesion_id', 'ci', 'nombres', 'apellidos', 'estado',
        'fecha_nacimiento', 'sexo', 'estado_civil', 'direccion', 'telefono', 'correo',
        'fecha_ingreso', 'tipo_contrato', 'fin_contrato', 'haber_basico_bs',
        'nua_cua', 'nro_asegurado_cns', 'banco_pago', 'cuenta_pago',
        'zona_base_id', 'disponible',
    ];

    protected function casts(): array
    {
        return [
            'fecha_nacimiento' => 'date:Y-m-d', 'fecha_ingreso' => 'date:Y-m-d', 'fin_contrato' => 'date:Y-m-d', 'fecha_retiro' => 'date:Y-m-d',
            'haber_basico_bs' => 'float', 'finiquito_bs' => 'float', 'disponible' => 'boolean',
        ];
    }

    /**
     * Regla única de técnico: personal activo, sin fecha de retiro, con cargo en config('sofia.cargos_tecnicos').
     * Uso: Personal::tecnicos()->get().
     */
    public function scopeTecnicos($query)
    {
        return $query->where('estado', true)->whereNull('fecha_retiro')->whereIn('cargo_id', self::cargosTecnicos());
    }

    public function esTecnico(): bool
    {
        return (bool) $this->estado && ! $this->fecha_retiro && in_array((int) $this->cargo_id, self::cargosTecnicos(), true);
    }

    /** Ids de los cargos técnicos (los cargos son pocos: se comparan en PHP, sin depender de la base para las tildes). */
    public static function cargosTecnicos(): array
    {
        $validos = array_map(fn ($c) => self::normalizarCargo($c), config('sofia.cargos_tecnicos', []));

        return Cargo::query()->get(['id', 'nombre'])
            ->filter(fn (Cargo $c) => in_array(self::normalizarCargo((string) $c->nombre), $validos, true))
            ->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /** Mayúsculas y sin tildes: «Técnico» = «TECNICO». */
    public static function normalizarCargo(string $cargo): string
    {
        return mb_strtoupper(trim(\Illuminate\Support\Str::ascii($cargo)));
    }

    public function cargo()
    {
        return $this->belongsTo(Cargo::class, 'cargo_id');
    }

    public function profesion()
    {
        return $this->belongsTo(Profesion::class, 'profesion_id');
    }

    /** Zona desde la que sale a atender: el despacho prefiere técnicos de la zona del ascensor. */
    public function zonaBase()
    {
        return $this->belongsTo(Zona::class, 'zona_base_id');
    }

    /** Usuario del sistema enlazado (para avisarle por correo). */
    public function usuario()
    {
        return $this->hasOne(User::class, 'personal_id');
    }

    public function emergencias()
    {
        return $this->hasMany(Emergencia::class, 'tecnico_id');
    }

    public function asistencias()
    {
        return $this->hasMany(Asistencia::class, 'personal_id');
    }

    public function ausencias()
    {
        return $this->hasMany(Ausencia::class, 'personal_id');
    }

    public function getNombreCompletoAttribute(): string
    {
        return trim("{$this->apellidos} {$this->nombres}");
    }
}
