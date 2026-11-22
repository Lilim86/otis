<?php

namespace Database\Seeders;

use App\Models\Contrato;
use App\Models\Departamento;
use App\Models\Edificio;
use App\Models\Pais;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Cambia los edificios de prueba por 10 edificios REALES de La Paz, con su dirección y sus coordenadas, para que las
 * rutas de cobradores y técnicos (y los enlaces de Google Maps) lleven a lugares que existen.
 *
 * Ubicaciones verificadas el 18/11/2026 en OpenStreetMap (Nominatim) y en las fuentes que se citan en cada uno.
 * Los clientes y contratos siguen siendo de prueba: solo el edificio es real.
 *
 * Es repetible. En una base que ya tenía los 15 edificios de prueba: los 10 primeros pasan a ser los reales y los
 * contratos, equipos y citas de los otros 5 se mudan a un edificio real del mismo cliente; los 5 quedan en la papelera.
 * Ejecutar: php artisan db:seed --class=EdificiosRealesSeeder
 */
class EdificiosRealesSeeder extends Seeder
{
    /** código => [denominación, tipo, dirección, zona, latitud, longitud] */
    public const REALES = [
        'DEMO-01' => ['GREEN TOWER', 'EDIFICIO_MIXTO', 'Av. Ballivián Nº 1087, entre calles 17 y 18', 'Calacoto', -16.5384400, -68.0814600],
        'ING-01' => ['HOTEL PRESIDENTE', 'HOTEL', 'Calle Potosí Nº 920', 'Centro', -16.4957948, -68.1360389],
        'ING-02' => ['TORRE GIRASOLES', 'EDIFICIO_DEPARTAMENTOS', 'Av. 6 de Agosto Nº 2628', 'Sopocachi', -16.5121900, -68.1235473],
        'ING-03' => ['EDIFICIO MULTICINE', 'COMERCIAL', 'Av. Arce Nº 2631', 'San Jorge', -16.5107547, -68.1220350],
        'ING-04' => ['EDIFICIO ALAMEDA', 'EDIFICIO_MIXTO', 'Av. 16 de Julio (El Prado) Nº 1655', 'Centro', -16.5021421, -68.1319340],
        'ING-05' => ['HOSPITAL UNIVERSITARIO NUESTRA SEÑORA DE LA PAZ', 'HOSPITAL', 'Calle 16 Nº 3010, Los Eucaliptos', 'Bajo Llojeta', -16.5269612, -68.1282317],
        'ING-06' => ['MEGACENTER IRPAVI', 'COMERCIAL', 'Av. Rafael Pabón', 'Irpavi', -16.5321755, -68.0873876],
        'ING-07' => ['EDIFICIO LAS LORITAS II', 'EDIFICIO_DEPARTAMENTOS', 'Av. Víctor Zapana Serna, casi esq. Reyes Carvajal', 'Bajo Següencoma', -16.5439874, -68.0962400],
        'ING-08' => ['CONDOMINIO ME', 'EDIFICIO_DEPARTAMENTOS', 'Calle 31 de Achumani', 'Achumani', -16.5182627, -68.0644014],
        'ING-09' => ['UNIFRANZ SEDE LA PAZ - BLOQUE B', 'EDUCATIVO', 'Av. Héroes del Acre Nº 1855, esq. calle Landaeta', 'Sopocachi', -16.5055000, -68.1345000],
    ];

    /** Edificios de prueba que ya no existen: sus contratos pasan al edificio real del mismo cliente. */
    private const RETIRADOS = ['ING-10' => 'ING-05', 'ING-11' => 'ING-04', 'ING-12' => 'ING-01', 'ING-13' => 'ING-06', 'ING-14' => 'ING-08'];

    /** Atributos del edificio real para crearlo o actualizarlo. */
    public static function atributos(string $codigo): array
    {
        [$nombre, $tipo, $direccion, $zona, $lat, $lon] = self::REALES[$codigo];
        $pais = Pais::where('codigo_iso', 'BO')->value('id');

        return [
            'denominacion' => $nombre, 'tipo_edificacion' => $tipo, 'referencia_cercana' => "{$direccion} · Zona {$zona}",
            'latitud' => $lat, 'longitud' => $lon, 'pais_id' => $pais,
            'departamento_id' => $pais ? Departamento::where('pais_id', $pais)->where('nombre', 'LA PAZ')->value('id') : null,
        ];
    }

    public function run(): void
    {
        DB::transaction(function () {
            foreach (array_keys(self::REALES) as $codigo) {
                Edificio::withTrashed()->where('codigo_edificio', $codigo)->first()?->update(self::atributos($codigo));
            }

            $mudados = 0;
            foreach (self::RETIRADOS as $viejo => $nuevo) {
                $origen = Edificio::where('codigo_edificio', $viejo)->first();
                $destino = Edificio::where('codigo_edificio', $nuevo)->first();
                if (! $origen || ! $destino) {
                    continue;
                }
                $mudados += Contrato::where('edificio_id', $origen->id)->update(['edificio_id' => $destino->id]);
                // Todo lo demás que colgaba del edificio retirado va con su contrato.
                foreach (['equipos', 'citas', 'personas', 'pedidos_catalogo'] as $tabla) {
                    DB::table($tabla)->where('edificio_id', $origen->id)->update(['edificio_id' => $destino->id]);
                }
                $origen->delete();
            }

            $this->command?->info('Edificios reales aplicados: '.Edificio::whereIn('codigo_edificio', array_keys(self::REALES))->count()." edificios; {$mudados} contrato(s) mudados desde los edificios de prueba retirados.");
        });
    }
}
