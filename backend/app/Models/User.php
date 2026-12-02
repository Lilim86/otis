<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Models\Concerns\TieneAuditoria;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Jetstream\HasProfilePhoto;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens;

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasProfilePhoto;
    use HasRoles;

    /** Los roles y permisos viven en el guard web aunque la petición llegue por sanctum (SPA o token). */
    protected string $guard_name = 'web';

    use Notifiable;
    use TieneAuditoria;
    use TwoFactorAuthenticatable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'username', // <-- Solo agrega esta palabrita aquí
        'email',
        'password',
        'estado',
        'empresa_id',
        'persona_id',
        'personal_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_recovery_codes',
        'two_factor_secret',
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var array<int, string>
     */
    protected $appends = [
        'profile_photo_url',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** Busca por nombre de usuario o por correo, para que el login acepte cualquiera de los dos. */
    public function personal()
    {
        return $this->belongsTo(Personal::class, 'personal_id');
    }

    public function empresa()
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    /** Persona (tipo COBRADOR) con la que cobra: de ella salen sus edificios y sus cobranzas. */
    public function persona()
    {
        return $this->belongsTo(Persona::class, 'persona_id');
    }

    /** Técnico = usuario enlazado a un Personal que cumple la regla única de técnico (cargo técnico, activo). */
    public function esTecnico(): bool
    {
        return $this->personal_id !== null && (bool) $this->personal?->esTecnico();
    }

    /**
     * Técnico de campo (obs. 42): solo ve lo suyo (sus visitas y sus emergencias) y no opera nada más.
     * El Administrador nunca queda limitado.
     */
    public function esTecnicoDeCampo(): bool
    {
        return $this->id !== 1 && $this->hasRole(\Database\Seeders\PermisosSeeder::TECNICO_CAMPO) && ! $this->hasRole('Administrador');
    }

    /** Usa el portal del cobrador: tiene el rol y está enlazado a su persona cobradora. */
    public function esCobrador(): bool
    {
        return $this->persona_id !== null && $this->hasRole('Cobrador');
    }

    public function scopeConLogin($consulta, string $login)
    {
        return $consulta->where(fn ($q) => $q->where('username', $login)->orWhereRaw('LOWER(email) = ?', [mb_strtolower($login)]));
    }
}
