<?php

namespace Database\Seeders;

use App\Models\Contrato;
use App\Models\Edificio;
use App\Models\Persona;
use App\Services\ContratoService;
use Illuminate\Database\Seeder;
use Illuminate\Validation\ValidationException;

/**
 * Revisión integral – Fase 2 («el contrato manda») sobre los datos demo:
 *  - Cada edificio sin contactos recibe un contacto técnico y uno de cobranza (personas INVENTADAS, documento DEMO-CT-…).
 *  - GREEN TOWER (edificio de Cliente Demo) se reactiva si quedó anulado.
 *  - Los contratos demo en REG se aprueban con ContratoService (valida edificio, cliente, equipos y cuotas; como ya
 *    tienen cuotas y visitas, no se duplican). Los que no se pueden aprobar se informan con el motivo.
 * Es repetible. Ejecutar: php artisan db:seed --class=ContratosDemoSeeder
 */
class ContratosDemoSeeder extends Seeder
{
    private const NOMBRES = [
        ['Mamani', 'Rocío'], ['Quispe', 'Fernando'], ['Choque', 'Verónica'], ['Flores', 'Andrés'], ['Condori', 'Silvia'],
        ['Vargas', 'Marcelo'], ['Gutiérrez', 'Paola'], ['Limachi', 'Hernán'], ['Rojas', 'Daniela'], ['Apaza', 'Ricardo'],
    ];

    public function run(): void
    {
        $n = 0;
        foreach (Edificio::orderBy('id')->get() as $i => $e) {
            $cambios = [];
            if (! $e->contacto_tecnico_id) {
                $cambios['contacto_tecnico_id'] = $this->contacto($e, 'TEC', $i * 2, 'Administrador / encargado de mantenimiento')->id;
            }
            if (! $e->contacto_cobranzas_id) {
                $cambios['contacto_cobranzas_id'] = $this->contacto($e, 'COB', $i * 2 + 1, 'Contador / encargado de pagos')->id;
            }
            if ($cambios) {
                $e->forceFill($cambios)->saveQuietly();
                $n++;
            }
        }
        $this->command?->info("Contactos demo: {$n} edificios recibieron contacto técnico y de cobranza.");

        // GREEN TOWER es el edificio de Cliente Demo: si quedó anulado en las pruebas, se reactiva (solo datos demo).
        Edificio::where('codigo_edificio', 'DEMO-01')->where('estado_registro', 'ANL')->get()
            ->each(fn (Edificio $e) => $e->forceFill(['estado_registro' => 'APR', 'estado' => true])->saveQuietly())
            ->each(fn (Edificio $e) => $this->command?->info("Edificio {$e->denominacion} reactivado (demo de Cliente Demo)."));

        $servicio = app(ContratoService::class);
        foreach (Contrato::where('estado_registro', 'REG')->orderBy('id')->get() as $c) {
            try {
                $servicio->aprobar($c);
                $this->command?->info("Contrato {$c->codigo_contrato} aprobado.");
            } catch (ValidationException $ex) {
                $this->command?->warn("Contrato {$c->codigo_contrato} NO se aprobó: ".collect($ex->errors())->flatten()->implode(' '));
            }
        }

        // Fase 4: el historial de cobros demo de los contratos aprobados se aprueba y recibe su número de recibo.
        $this->call(CobranzasDemoSeeder::class);

        // Fase 5: un usuario demo por rol y el cobrador registrado como Personal.
        $this->call(UsuariosDemoSeeder::class);
    }

    private function contacto(Edificio $e, string $tipo, int $k, string $cargo): Persona
    {
        [$apellido, $nombre] = self::NOMBRES[$k % count(self::NOMBRES)];

        return Persona::firstOrCreate(
            ['tipo_documento' => 'CI', 'numero_documento' => "DEMO-CT-{$e->codigo_edificio}-{$tipo}"],
            ['primer_apellido' => $apellido, 'nombres' => $nombre, 'tipo_persona' => 'CONTACTO_CLIENTE', 'cargo_puesto' => $cargo,
                'telefono_celular' => '7'.str_pad((string) (1000000 + $e->id * 97 + $k), 7, '0', STR_PAD_LEFT), 'edificio_id' => $e->id,
                'correo_personal' => mb_strtolower(\Illuminate\Support\Str::ascii("{$nombre}.{$apellido}")).".{$e->id}{$tipo}@example.com"],
        );
    }
}
