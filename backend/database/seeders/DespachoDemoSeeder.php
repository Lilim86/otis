<?php

namespace Database\Seeders;

use App\Models\Almacen;
use App\Models\Cargo;
use App\Models\Departamento;
use App\Models\Edificio;
use App\Models\Emergencia;
use App\Models\Equipo;
use App\Models\Municipio;
use App\Models\OrdenMantenimiento;
use App\Models\Pais;
use App\Models\Personal;
use App\Models\Profesion;
use App\Models\Provincia;
use App\Models\Insumo;
use App\Models\Zona;
use App\Services\DespachoService;
use App\Services\InventarioService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Datos de demostración del despacho de emergencias: zonas de La Paz, un equipo por cada edificio real,
 * 2 técnicos con zona base, repuestos y 10 emergencias (resueltas, en proceso y por atender) clasificadas
 * con el clasificador configurado. Las fallas y los técnicos son INVENTADOS.
 * Es repetible. Ejecutar: php artisan db:seed --class=DespachoDemoSeeder
 */
class DespachoDemoSeeder extends Seeder
{
    /** código de edificio => zona */
    private const ZONAS = [
        'DEMO-01' => 'CALACOTO', 'ING-01' => 'CENTRO', 'ING-02' => 'SOPOCACHI', 'ING-03' => 'SAN JORGE', 'ING-04' => 'CENTRO',
        'ING-05' => 'BAJO LLOJETA', 'ING-06' => 'IRPAVI', 'ING-07' => 'CALACOTO', 'ING-08' => 'ACHUMANI', 'ING-09' => 'SOPOCACHI',
    ];

    private const REPUESTOS = [
        ['REP-PTA-01', 'Rodillo de puerta de cabina', 12], ['REP-PTA-02', 'Sensor de puerta (cortina de luz)', 3],
        ['REP-FRN-01', 'Zapata de freno', 4], ['REP-CTL-01', 'Tarjeta controladora Gen2', 0],
        ['REP-BOT-01', 'Botón de cabina iluminado', 20], ['REP-CAB-01', 'Cable de tracción 10 mm (m)', 60],
    ];

    /**
     * [edificio, descripción, personas atrapadas, horas atrás, estado, criticidad corregida, repuesto usado].
     * Las resueltas van primero: sus órdenes alimentan la sugerencia de repuesto de las siguientes.
     */
    private const EMERGENCIAS = [
        ['ING-04', 'La puerta de cabina no cierra bien en planta baja', false, 72, 'Solucionado', null, 'REP-PTA-01'],
        ['ING-06', 'Ruido fuerte en la puerta y golpe al cerrar', false, 50, 'Solucionado', null, 'REP-PTA-01'],
        ['ING-05', 'El freno no suelta, ascensor detenido en piso 4', false, 30, 'Solucionado', 'CRITICA', 'REP-FRN-01'],
        ['ING-02', 'Ascensor parado, pantalla con código de error E-21', false, 6, 'En Proceso', null, null],
        ['DEMO-01', 'Se detiene solo entre pisos y vibra al subir', false, 4, 'En Proceso', 'ALTA', null],
        ['ING-09', 'Hay estudiantes atrapados en la cabina, no abre la puerta', true, 0.4, 'Reportado', null, null],
        ['ING-01', 'Huéspedes encerrados entre el piso 3 y 4', true, 0.8, 'Reportado', null, null],
        ['ING-07', 'No funciona desde la mañana, no responde a las llamadas', false, 2, 'Reportado', null, null],
        ['ING-08', 'El ascensor queda con desnivel de 5 cm en el piso 2', false, 3, 'Reportado', null, null],
        ['ING-03', 'La luz de la botonera del piso 1 no enciende', false, 5, 'Reportado', null, null],
    ];

    public function run(): void
    {
        DB::transaction(function () {
            mt_srand(2211);
            // Los repuestos y su stock inicial se cargan siempre (aunque el resto del demo ya exista):
            // así la sugerencia del despacho muestra el saldo real del kárdex y no «sin stock».
            $repuestos = $this->repuestos();
            if (Emergencia::where('descripcion_fallo', 'like', '% (demo)')->exists()) {
                $this->command?->info('El despacho demo ya estaba cargado (repuestos con stock inicial verificados).');

                return;
            }
            $this->sembrar($repuestos);
        });
        // Un solo flujo de fallas: cada emergencia con su visita correctiva (y P1/P2 asignadas).
        $r = app(\App\Services\EmergenciaService::class)->completarPendientes();
        $this->command?->info("Emergencias → visitas: {$r['visitas']} creadas, {$r['asignadas']} P1/P2 asignadas, {$r['sin_contrato']} sin contrato vigente.");
    }

    private function laPaz(): Departamento
    {
        $pais = Pais::firstOrCreate(['codigo_iso' => 'BO'], ['nombre' => 'BOLIVIA']);

        return Departamento::firstOrCreate(['pais_id' => $pais->id, 'nombre' => 'LA PAZ']);
    }

    /** Repuestos = insumos del almacén de repuestos, con su saldo inicial cargado en el kárdex (una sola vez). */
    private function repuestos()
    {
        $almacen = Almacen::firstOrCreate(['codigo' => 'ALM-R-LPZ'], ['nombre' => 'ALMACEN DE REPUESTOS LA PAZ', 'tipo_almacen' => 'R', 'regional_id' => $this->laPaz()->id]);
        $inventario = app(InventarioService::class);

        return collect(self::REPUESTOS)->mapWithKeys(function ($r) use ($almacen, $inventario) {
            $insumo = Insumo::firstOrCreate(['codigo' => $r[0]], ['descripcion' => $r[1], 'tipo' => 'REPUESTO', 'tipo_almacen' => 'R', 'precio_compra_bs' => mt_rand(80, 2500)]);
            if ($r[2] > 0 && ! $insumo->movimientos()->where('motivo', 'INICIAL')->exists()) {
                $inventario->registrar(['almacen_id' => $almacen->id, 'insumo_id' => $insumo->id, 'tipo' => 'INGRESO', 'cantidad' => $r[2], 'fecha' => today()->toDateString(), 'motivo' => 'INICIAL', 'referencia' => 'Stock inicial (demo)']);
            }

            return [$r[0] => $insumo];
        })->put('_almacen', $almacen);
    }

    private function sembrar($repuestos): void
    {
        $despacho = app(DespachoService::class);
        $ahora = now();
        $almacen = $repuestos->pull('_almacen');

        // Geografía mínima de La Paz para ubicar edificios y técnicos.
        $depto = $this->laPaz();
        $provincia = Provincia::firstOrCreate(['departamento_id' => $depto->id, 'nombre' => 'PEDRO DOMINGO MURILLO']);
        $municipio = Municipio::firstOrCreate(['provincia_id' => $provincia->id, 'nombre' => 'NUESTRA SEÑORA DE LA PAZ']);
        $zonas = collect(self::ZONAS)->unique()->mapWithKeys(fn ($z) => [$z => Zona::firstOrCreate(['municipio_id' => $municipio->id, 'nombre' => $z])]);

        // El primer equipo (ascensor) de cada edificio real; si no tiene, se le crea uno. El edificio recibe su zona.
        $equipos = collect(self::ZONAS)->mapWithKeys(function ($zona, $codigo) use ($zonas) {
            $edificio = Edificio::withTrashed()->where('codigo_edificio', $codigo)->first();
            if ($edificio && ! $edificio->zona_id) {
                $edificio->forceFill(['zona_id' => $zonas[$zona]->id])->saveQuietly();
            }
            $equipo = $edificio?->equipos()->orderBy('id')->first() ?? Equipo::firstOrCreate(['codigo' => "{$codigo}-ASC-1"], [
                'descripcion' => 'Ascensor de pasajeros 1', 'edificio_id' => $edificio?->id, 'marca' => 'OTIS', 'modelo' => 'Gen2',
            ]);

            return [$codigo => $equipo->load('edificio')];
        });

        // Dos técnicos de guardia con zona base; los técnicos demo que ya existían también reciben una.
        $cargo = Cargo::firstOrCreate(['nombre' => 'TECNICO'])->id;
        $profesion = Profesion::firstOrCreate(['nombre' => 'TECNICO ELECTROMECANICO'])->id;
        $tecnicos = collect([['DEMO-401', 'Marco', 'Ticona', 'SOPOCACHI'], ['DEMO-402', 'Rosa', 'Apaza', 'CALACOTO']])->map(function ($t) use ($cargo, $profesion, $zonas) {
            $p = Personal::firstOrCreate(['ci' => $t[0]], ['cargo_id' => $cargo, 'profesion_id' => $profesion, 'nombres' => $t[1], 'apellidos' => $t[2], 'fecha_ingreso' => '2024-03-01', 'haber_basico_bs' => 4300]);
            $p->forceFill(['zona_base_id' => $zonas[$t[3]]->id, 'disponible' => true])->save();

            return $p;
        });
        foreach (['DEMO-201' => 'CENTRO', 'DEMO-202' => 'IRPAVI', 'DEMO-203' => 'ACHUMANI'] as $ci => $zona) {
            Personal::where('ci', $ci)->whereNull('zona_base_id')->update(['zona_base_id' => $zonas[$zona]->id]);
        }

        foreach (self::EMERGENCIAS as $n => [$edificio, $descripcion, $atrapados, $horas, $situacion, $corregida, $repuesto]) {
            $reportada = $ahora->copy()->subMinutes((int) ($horas * 60));

            $e = new Emergencia(['equipo_id' => $equipos[$edificio]->id, 'descripcion_fallo' => "{$descripcion} (demo)", 'personas_atrapadas' => $atrapados, 'situacion' => 'Reportado']);
            // La hora en que se reportó (Eloquent respeta created_at si ya viene puesto).
            $e->created_at = $reportada;
            $e->setRelation('equipo', $equipos[$edificio]);
            $despacho->clasificar($e)->save();

            // La oficina corrigió la criticidad sugerida en algunos casos.
            if ($corregida) {
                $e->forceFill(['criticidad' => $corregida, 'gravedad' => Emergencia::gravedadDe($corregida)])->save();
            }

            if ($situacion !== 'Reportado') {
                $tecnico = $tecnicos[$n % 2];
                $asignada = $reportada->copy()->addMinutes(mt_rand(5, 25));
                $e->forceFill(['tecnico_id' => $tecnico->id, 'fecha_asignacion' => $asignada, 'situacion' => 'En Proceso', 'fecha_llegada' => $asignada->copy()->addMinutes(mt_rand(20, 50))])->save();
            }
            if ($situacion === 'Solucionado') {
                $e->forceFill(['situacion' => 'Solucionado', 'fecha_solucion' => $e->fecha_llegada->copy()->addMinutes(mt_rand(40, 150))])->save();
                OrdenMantenimiento::firstOrCreate(['codigo_orden' => 'OM-EMG-'.str_pad((string) $e->id, 4, '0', STR_PAD_LEFT)], [
                    'equipo_id' => $equipos[$edificio]->id, 'equipo_ascensor' => $equipos[$edificio]->codigo, 'fecha_programada' => $reportada->toDateString(), 'situacion' => 'Finalizado',
                    'descripcion_trabajo' => "Atención de emergencia: {$descripcion}", 'insumo_id' => $repuestos[$repuesto]->id, 'almacen_id' => $almacen->id,
                    'cantidad_utilizada' => 1, 'emergencia_id' => $e->id,
                ]);
            }
        }
        $this->command?->info('Despacho demo: '.count(self::EMERGENCIAS).' emergencias, 2 técnicos con zona base y '.$equipos->count().' equipos.');
    }
}
