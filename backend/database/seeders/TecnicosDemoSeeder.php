<?php

namespace Database\Seeders;

use App\Models\Personal;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Un usuario por técnico (regla única: Personal activo con cargo en config('sofia.cargos_tecnicos')), enlazado a su
 * legajo y con el mismo nombre que en Personal, para que cada uno entre a «Mi ruta».
 * Usuario: nombre.apellido (sin tildes). Clave demo: Tecnico123! (cámbiala al pasar a producción).
 * Los usuarios ya enlazados solo se renombran para que coincidan con su legajo. Es repetible.
 * Ejecutar: php artisan db:seed --class=TecnicosDemoSeeder
 */
class TecnicosDemoSeeder extends Seeder
{
    private const CLAVE_DEMO = 'Tecnico123!';

    public function run(): void
    {
        $creados = 0;
        foreach (Personal::tecnicos()->with('usuario')->orderBy('id')->get() as $t) {
            $nombre = trim("{$t->nombres} {$t->apellidos}");

            if ($t->usuario) {
                // Mismo nombre en el panel, en Personal y en el usuario.
                $t->usuario->forceFill(['name' => $nombre])->save();

                continue;
            }

            $base = Str::slug(Str::before($t->nombres, ' ').'.'.Str::before($t->apellidos, ' '), '.');
            $usuario = $base;
            for ($n = 2; DB::table('users')->where('username', $usuario)->orWhere('email', "{$usuario}@example.com")->exists(); $n++) {
                $usuario = "{$base}{$n}";
            }

            $u = new User;
            $u->forceFill([
                'name' => $nombre, 'username' => $usuario, 'email' => $t->correo && ! DB::table('users')->where('email', $t->correo)->exists() ? $t->correo : "{$usuario}@example.com",
                'password' => Hash::make(self::CLAVE_DEMO), 'personal_id' => $t->id, 'estado' => true,
            ])->save();
            $u->syncRoles([PermisosSeeder::TECNICO_CAMPO]);
            $creados++;
        }

        $this->command?->info("Técnicos demo: {$creados} usuarios nuevos enlazados a su legajo (usuario nombre.apellido).");
    }
}
