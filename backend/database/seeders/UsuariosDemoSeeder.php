<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\CobradorService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

/**
 * Revisión integral – Fase 5 (obs. 59 y 60): un usuario demo por rol, para probar cada perfil.
 * Datos INVENTADOS. Las contraseñas están aquí (no se muestran en pantalla ni en el chat).
 * Los usuarios de Técnico, Secretaría, Cobrador y Cliente los crea ClienteDemoSeeder.
 * El cobrador demo queda además registrado como Personal (cargo COBRADOR).
 * Es repetible. Ejecutar: php artisan db:seed --class=UsuariosDemoSeeder
 */
class UsuariosDemoSeeder extends Seeder
{
    /** usuario => [nombre, rol, contraseña] */
    private const USUARIOS = [
        'gerencia.demo' => ['Gerencia Demo', 'Gerencia', 'Gerencia123!'],
        'comercial.demo' => ['Comercial Demo', 'Comercial', 'Comercial123!'],
        'financiero.demo' => ['Financiero Demo', 'Financiero', 'Financiero123!'],
        'rrhh.demo' => ['RRHH Demo', 'Recursos Humanos', 'Rrhh123!'],
        'almacenes.demo' => ['Almacenes Demo', 'Almacenes', 'Almacenes123!'],
        'planificacion.demo' => ['Planificación Demo', 'Planificación', 'Planificacion123!'],
        'consulta.demo' => ['Consulta Demo', 'Consulta', 'Consulta123!'],
        // Fase 7: el supervisor técnico (asigna, programa y consulta almacenes; no ve Financiero ni RRHH).
        'supervisor.demo' => ['Supervisor Técnico Demo', 'Técnico supervisor', 'Supervisor123!'],
    ];

    public function run(): void
    {
        $this->call(PermisosSeeder::class);

        foreach (self::USUARIOS as $username => [$nombre, $rol, $clave]) {
            if (! Role::where('name', $rol)->exists()) {
                $this->command?->warn("No existe el rol {$rol}: se omite {$username}.");

                continue;
            }
            $usuario = User::firstOrNew(['username' => $username]);
            if (! $usuario->exists) {
                $usuario->forceFill(['name' => $nombre, 'email' => "{$username}@example.com", 'password' => Hash::make($clave)]);
            }
            $usuario->forceFill(['estado' => true])->save();
            $usuario->syncRoles([$rol]);
        }

        // El cobrador es empleado: su usuario se enlaza a un registro de Personal con cargo COBRADOR.
        $enlazados = User::role('Cobrador')->whereNotNull('persona_id')->get()
            ->filter(fn (User $u) => app(CobradorService::class)->enlazarPersonal($u) !== null)->count();

        $this->command?->info('Usuarios demo por rol: '.count(self::USUARIOS)." · cobradores enlazados a Personal: {$enlazados}.");
    }
}
