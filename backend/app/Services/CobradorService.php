<?php

namespace App\Services;

use App\Models\Cobranza;
use App\Models\CuotaContrato;
use App\Models\Edificio;
use App\Models\IngresoTesoreria;
use App\Models\User;
use App\Services\Ingenieria\RutasService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Trabajo del cobrador y su rendición ante Tesorería:
 * ruta por sus edificios -> cobra (efectivo, cheque o transferencia) -> emite factura y recibo ->
 * envía a Tesorería -> Tesorería aprueba (nace el ingreso y la cuota queda cobrada) u observa (el cobrador corrige y reenvía).
 */
class CobradorService
{
    /** Se muestran las cuotas vencidas y las que vencen dentro de estos días. */
    public const DIAS_ANTICIPO = 30;

    /** Situaciones en las que el cobrador todavía puede corregir o borrar su cobro. */
    public const EDITABLES = ['PENDIENTE', 'OBSERVADO'];

    public function __construct(
        private UbicacionResolver $ubicacion,
        private SaldoClienteService $saldos,
        private CobranzaService $cobranzas,
    ) {}

    // ------------------------------------------------------------------ personal

    /**
     * El cobrador es empleado (obs. 60): su usuario se enlaza a un registro de Personal con cargo «COBRADOR»,
     * creado a partir de su persona cobradora. La persona se mantiene: es la que tienen asignada los edificios
     * y la que firma las cobranzas. Devuelve el Personal (null si el usuario no es cobrador).
     */
    public function enlazarPersonal(User $usuario): ?\App\Models\Personal
    {
        $persona = $usuario->persona;
        if (! $persona || ! $usuario->hasRole('Cobrador')) {
            return null;
        }
        if ($usuario->personal_id) {
            return $usuario->personal;
        }

        $personal = \App\Models\Personal::firstOrCreate(['ci' => $persona->numero_documento], [
            'cargo_id' => \App\Models\Cargo::firstOrCreate(['nombre' => 'COBRADOR'])->id,
            'profesion_id' => \App\Models\Profesion::firstOrCreate(['nombre' => 'COBRADOR'])->id,
            'nombres' => $persona->nombres ?: $persona->nombre_completo,
            'apellidos' => trim("{$persona->primer_apellido} {$persona->segundo_apellido}") ?: '-',
            'telefono' => $persona->telefono_celular, 'correo' => $persona->correo_personal,
            'fecha_ingreso' => today()->toDateString(),
        ]);
        $usuario->forceFill(['personal_id' => $personal->id])->save();

        return $personal;
    }

    // ------------------------------------------------------------------ ruta

    /** Edificios del cobrador con lo que tiene por cobrar, en el orden de la ruta óptima desde la oficina. */
    public function ruta(int $cobradorId): array
    {
        $edificios = Edificio::where('cobrador_id', $cobradorId)->where('estado', true)
            ->with(['empresa', 'equipos', 'contactoCobranzas'])->orderBy('denominacion')->get();

        // Saldo único (SaldoClienteService): el mismo del panel, del portal del cliente y del análisis.
        $cuotas = $edificios->isEmpty() ? collect() : $this->saldos->cuotas(['edificio_ids' => $edificios->pluck('id')->all()]);
        $porEdificio = $cuotas->groupBy('edificio_id');
        $edificios = $edificios->map(fn (Edificio $e) => $this->parada($e, $porEdificio[$e->id] ?? collect()));
        $cartera = SaldoClienteService::totales($cuotas);

        $conCobro = $edificios->filter(fn ($e) => $e['por_cobrar'] > 0);
        $ubicados = $conCobro->filter(fn ($e) => $e['latitud'] !== null)->values();
        $puntos = $ubicados->map(fn ($e) => [$e['latitud'], $e['longitud']])->all();
        $orden = collect(RutasService::optimizar($puntos))->map(fn ($i) => $ubicados[$i]);

        // Primero la ruta; luego los que tienen cobro pero no tienen coordenadas; al final los que están al día.
        $paradas = $orden->concat($conCobro->filter(fn ($e) => $e['latitud'] === null))->values()
            ->map(fn ($e, $i) => $e + ['orden' => $i + 1]);
        $km = RutasService::largo($orden->map(fn ($e) => [$e['latitud'], $e['longitud']])->all());

        return [
            'base' => RutasService::base(),
            'paradas' => $paradas,
            'al_dia' => $edificios->filter(fn ($e) => $e['por_cobrar'] <= 0)->values(),
            'resumen' => [
                'edificios' => $edificios->count(),
                'por_visitar' => $paradas->count(),
                // Lo que se puede cobrar en esta ruta (cuotas vencidas y las que vencen en los próximos días).
                'por_cobrar' => round($paradas->sum('por_cobrar'), 2),
                // Saldo de la cartera del cobrador, con la misma regla que el resto del sistema.
                'vencido' => $cartera['vencido'],
                'por_vencer' => $cartera['por_vencer'],
                'saldo_total' => $cartera['por_cobrar'],
                'en_tramite' => $cartera['en_tramite'],
                'km' => round($km, 1),
                'minutos' => RutasService::minutos($km, $orden->count()),
            ],
        ];
    }

    /** @param Collection<int, array> $saldos cuotas del edificio con su saldo (SaldoClienteService) */
    private function parada(Edificio $e, Collection $saldos): array
    {
        $u = $this->ubicacion->de($e);
        $hasta = today()->addDays(self::DIAS_ANTICIPO)->toDateString();
        $totales = SaldoClienteService::totales($saldos);

        // A cobrar en la visita: lo vencido y lo que vence pronto, menos lo que ya está en trámite.
        $cuotas = $saldos->filter(fn ($s) => $s['disponible'] > 0 && $s['fecha'] <= $hasta)->map(fn ($s) => [
            'id' => $s['id'], 'nro_cuota' => $s['cuota']->nro_cuota, 'concepto' => $s['cuota']->concepto, 'fecha' => $s['fecha'],
            'monto' => $s['monto'], 'saldo' => $s['disponible'], 'vencida' => $s['vencida'],
            'contrato' => $s['cuota']->contrato->codigo_contrato ?? "#{$s['contrato_id']}", 'tipo_sugerido' => self::tipoSugerido($s['cuota']->concepto),
        ])->values();
        $contacto = $e->contactoCobranzas;

        return [
            'id' => $e->id, 'edificio' => $e->denominacion, 'cliente' => $e->empresa?->denominacion,
            'nit' => $e->empresa?->nit, 'direccion' => collect([$u['via'], $u['zona'], $u['municipio']])->filter()->implode(', '),
            'referencia' => $e->referencia_cercana,
            'latitud' => $e->latitud !== null ? (float) $e->latitud : null, 'longitud' => $e->longitud !== null ? (float) $e->longitud : null,
            'contacto' => $contacto ? ['nombre' => $contacto->nombre_completo, 'telefono' => $contacto->telefono_celular ?: $contacto->telefono_oficina] : null,
            // El monto de cada edificio depende de sus ascensores: se muestran para que el cobrador lo entienda.
            'equipos' => $e->equipos->map(fn ($q) => trim("{$q->descripcion} ".($q->paradas ? "· {$q->paradas} paradas" : '')))->values(),
            'cuotas' => $cuotas,
            'por_cobrar' => round($cuotas->sum('saldo'), 2),
            'vencido' => $totales['vencido'],
        ];
    }

    /** Si la cuota habla de contrato o renovación, se cobra como tal; si no, es mantenimiento. */
    public static function tipoSugerido(?string $concepto): string
    {
        return preg_match('/contrat|renov/i', (string) $concepto) ? 'CONTRATO' : 'MANTENIMIENTO';
    }

    // ------------------------------------------------------------------ cobros

    /** Cuota cobrable por este cobrador (de uno de sus edificios), con lo que le falta pagar sin contar $sinCobranza. */
    public function cuotaDelCobrador(int $cobradorId, int $cuotaId, ?int $sinCobranza = null): array
    {
        $cuota = CuotaContrato::with('contrato.empresa', 'contrato.edificio')
            // Solo cuotas de contratos aprobados, de edificios y clientes no anulados.
            ->whereHas('contrato', fn ($q) => $q->where('estado_registro', 'APR')
                ->whereHas('edificio', fn ($e) => $e->where('cobrador_id', $cobradorId)->where('estado_registro', '!=', 'ANL'))
                ->whereHas('empresa', fn ($e) => $e->where('estado_registro', '!=', 'ANL')))
            ->find($cuotaId);

        if (! $cuota) {
            throw ValidationException::withMessages(['cuota_id' => 'Esa cuota no es de uno de tus edificios.']);
        }
        if ($cuota->estado_cuota === 'COBRADA') {
            throw ValidationException::withMessages(['cuota_id' => 'Esa cuota ya está cobrada.']);
        }

        $cobrado = (float) $cuota->cobranzas()->where('estado_registro', '!=', 'ANL')->when($sinCobranza, fn ($q) => $q->whereKeyNot($sinCobranza))->sum('cobrado_bs');

        return [$cuota, round((float) $cuota->monto_bs - $cobrado, 2)];
    }

    /** Registra lo que el cobrador cobró en el edificio y emite su factura. Queda "por enviar" a Tesorería. */
    public function registrar(User $usuario, array $datos, ?UploadedFile $respaldo = null): Cobranza
    {
        return DB::transaction(function () use ($usuario, $datos, $respaldo) {
            [$cuota, $saldo] = $this->cuotaDelCobrador($usuario->persona_id, (int) $datos['cuota_id']);
            $this->exigirSaldo((float) $datos['monto'], $saldo);
            $empresa = $cuota->contrato->empresa;

            $cobranza = new Cobranza($this->campos($datos, $cuota) + [
                'contrato_id' => $cuota->contrato_id,
                'cuota_id' => $cuota->id,
                'cobrador_id' => $usuario->persona_id,
                'nro_factura' => $this->siguienteFactura(),
                'factura_a_nombre' => $datos['factura_a_nombre'] ?? null ?: $empresa?->denominacion,
                'nit_facturado' => $datos['nit_facturado'] ?? null ?: $empresa?->nit,
                'estado' => false, // pagado recién cuando Tesorería lo aprueba
            ]);
            $cobranza->forceFill(['situacion_tesoreria' => 'PENDIENTE'])->save();
            $this->guardarRespaldo($cobranza, $respaldo);

            // Con un cobro en trámite, la cuota deja de estar solo "pendiente" (pero no queda cobrada hasta que se apruebe).
            $this->cobranzas->recalcularCuota($cuota);

            return $cobranza;
        });
    }

    /** Corrige un cobro que todavía no está en Tesorería (o que Tesorería observó). */
    public function actualizar(Cobranza $cobranza, array $datos, ?UploadedFile $respaldo = null): Cobranza
    {
        $this->exigirEditable($cobranza);

        return DB::transaction(function () use ($cobranza, $datos, $respaldo) {
            [$cuota, $saldo] = $this->cuotaDelCobrador($cobranza->cobrador_id, $cobranza->cuota_id, $cobranza->id);
            $this->exigirSaldo((float) $datos['monto'], $saldo);

            $cobranza->fill($this->campos($datos, $cuota) + array_filter([
                'factura_a_nombre' => $datos['factura_a_nombre'] ?? null,
                'nit_facturado' => $datos['nit_facturado'] ?? null,
            ]))->save();

            // El efectivo no lleva respaldo: si cambió a efectivo, el archivo anterior ya no corresponde.
            if (! self::pideRespaldo($cobranza->metodo_pago)) {
                $this->borrarRespaldo($cobranza);
            }
            $this->guardarRespaldo($cobranza, $respaldo);

            return $cobranza;
        });
    }

    // ------------------------------------------------------------------ respaldos

    /** true si la forma de pago necesita un archivo de respaldo (QR, transferencia, cheque). */
    public static function pideRespaldo(?string $metodo): bool
    {
        return array_key_exists((string) $metodo, config('sofia.respaldos_pago'));
    }

    /**
     * Lo que le falta al cobro para que Tesorería lo pueda aprobar. Vacío = está completo.
     *
     * @return list<string>
     */
    public static function faltantes(Cobranza $c): array
    {
        $falta = [];
        $metodo = $c->metodo_pago;

        if (! $metodo || ! array_key_exists($metodo, config('sofia.metodos_pago'))) {
            return ['Falta la forma de pago.'];
        }
        if ((float) $c->cobrado_bs <= 0) {
            $falta[] = 'El monto cobrado debe ser mayor a cero.';
        }
        if (! $c->fecha_cobro) {
            $falta[] = 'Falta la fecha del cobro.';
        }
        if ($metodo === 'CHEQUE' && ! $c->nro_cheque) {
            $falta[] = 'Falta el número del cheque.';
        }
        if ($metodo === 'CHEQUE' && ! $c->banco_cheque) {
            $falta[] = 'Falta el banco del cheque.';
        }
        if (in_array($metodo, ['QR', 'TRANSFERENCIA'], true) && ! $c->comprobante_deposito) {
            $falta[] = $metodo === 'QR' ? 'Falta el número de operación del pago QR.' : 'Falta el número de la transferencia.';
        }
        if (in_array($metodo, ['QR', 'TRANSFERENCIA'], true) && ! $c->cuenta_bancaria_id) {
            $falta[] = 'Falta la cuenta de la empresa donde entró el dinero.';
        }
        if (self::pideRespaldo($metodo) && ! $c->respaldo_path) {
            $falta[] = 'Falta subir: '.mb_strtolower(config("sofia.respaldos_pago.{$metodo}")).'.';
        }

        return $falta;
    }

    /** Agrega a cada cobro lo que necesita la pantalla: si tiene respaldo y qué le falta. */
    public static function conEstadoDeRespaldo(Cobranza $c): Cobranza
    {
        return $c->setAttribute('tiene_respaldo', $c->respaldo_path !== null)->setAttribute('faltantes', self::faltantes($c));
    }

    private function guardarRespaldo(Cobranza $cobranza, ?UploadedFile $archivo): void
    {
        if (! $archivo) {
            return;
        }
        $this->borrarRespaldo($cobranza);
        $cobranza->forceFill([
            'respaldo_path' => $archivo->store("cobros/{$cobranza->cobrador_id}"),
            'respaldo_nombre' => mb_substr($archivo->getClientOriginalName(), 0, 200),
        ])->save();
    }

    private function borrarRespaldo(Cobranza $cobranza): void
    {
        if ($cobranza->respaldo_path) {
            Storage::delete($cobranza->respaldo_path);
            $cobranza->forceFill(['respaldo_path' => null, 'respaldo_nombre' => null])->save();
        }
    }

    /** Borra un cobro mal cargado. Si la cuota se quedó sin cobros, vuelve a estar pendiente. */
    public function eliminar(Cobranza $cobranza): void
    {
        $this->exigirEditable($cobranza);

        DB::transaction(function () use ($cobranza) {
            $cuota = $cobranza->cuota;
            $this->borrarRespaldo($cobranza);
            $cobranza->delete();
            $this->cobranzas->recalcularCuota($cuota);
        });
    }

    /**
     * El cobrador entrega su rendición: los cobros completos pasan a Tesorería y ya no los puede cambiar.
     * Los que tienen datos o respaldos pendientes se quedan con él, con la lista de lo que les falta.
     *
     * @return array{enviados:int, incompletos:list<array{id:int, edificio:?string, faltantes:list<string>}>}
     */
    public function enviar(int $cobradorId, array $ids): array
    {
        $cobros = Cobranza::with('contrato.edificio')->where('cobrador_id', $cobradorId)->whereIn('id', $ids)->whereIn('situacion_tesoreria', self::EDITABLES)->get();
        [$completos, $incompletos] = $cobros->partition(fn (Cobranza $c) => self::faltantes($c) === []);

        $completos->each(fn (Cobranza $c) => $c->forceFill(['situacion_tesoreria' => 'ENVIADO', 'enviado_en' => now(), 'observacion_tesoreria' => null])->save());

        return [
            'enviados' => $completos->count(),
            'incompletos' => $incompletos->map(fn (Cobranza $c) => ['id' => $c->id, 'edificio' => $c->contrato?->edificio?->denominacion, 'faltantes' => self::faltantes($c)])->values()->all(),
        ];
    }

    private function campos(array $datos, CuotaContrato $cuota): array
    {
        $metodo = $datos['metodo_pago'];
        $tipo = $datos['tipo_cobro'];
        $porBanco = in_array($metodo, ['QR', 'TRANSFERENCIA'], true);

        return [
            'tipo_cobro' => $tipo,
            'metodo_pago' => $metodo,
            'concepto' => config("sofia.tipos_cobro.{$tipo}").' - Cuota '.$cuota->nro_cuota.($cuota->concepto ? " ({$cuota->concepto})" : ''),
            'monto_facturado' => $datos['monto'],
            'cobrado_bs' => $datos['monto'],
            'fecha_cobro' => $datos['fecha_cobro'],
            'fecha_facturacion' => $datos['fecha_cobro'],
            // El recibo oficial lo numera el sistema al aprobarse; el del talonario físico es solo una referencia.
            'nro_talonario' => $datos['nro_talonario'] ?? null,
            // Solo se guarda lo que corresponde al método elegido.
            'nro_cheque' => $metodo === 'CHEQUE' ? $datos['nro_cheque'] : null,
            'banco_cheque' => $metodo === 'CHEQUE' ? $datos['banco_cheque'] : null,
            // QR y transferencia: el número de operación y la cuenta de la empresa donde entró el dinero.
            'comprobante_deposito' => $porBanco ? $datos['nro_transferencia'] : null,
            'cuenta_bancaria_id' => $porBanco ? $datos['cuenta_bancaria_id'] : null,
        ];
    }

    private function exigirSaldo(float $monto, float $saldo): void
    {
        if ($monto > $saldo + 0.001) {
            throw ValidationException::withMessages(['monto' => 'El monto pasa lo que falta pagar de la cuota (Bs '.number_format($saldo, 2, ',', '.').').']);
        }
    }

    private function exigirEditable(Cobranza $cobranza): void
    {
        abort_unless(in_array($cobranza->situacion_tesoreria, self::EDITABLES, true), 409, 'Este cobro ya está en Tesorería y no se puede cambiar.');
    }

    /** Número de la próxima factura: sigue al mayor número que ya existe. */
    private function siguienteFactura(): string
    {
        $mayor = Cobranza::withTrashed()->lockForUpdate()->pluck('nro_factura')
            ->filter(fn ($n) => is_string($n) && ctype_digit($n))->map(fn ($n) => (int) $n)->max() ?? 0;

        return (string) ($mayor + 1);
    }

    // ------------------------------------------------------------------ Tesorería

    /** Cobros de los cobradores en una situación, agrupados por cobrador con sus totales por método de pago. */
    public function bandeja(string $situacion): Collection
    {
        return Cobranza::with(['contrato.empresa', 'contrato.edificio', 'cuota', 'cobrador', 'cuentaBancaria.banco', 'revisor'])
            ->where('situacion_tesoreria', $situacion)
            ->orderBy($situacion === 'APROBADO' ? 'revisado_en' : 'enviado_en', $situacion === 'APROBADO' ? 'desc' : 'asc')
            ->limit(300)->get()
            ->groupBy('cobrador_id')
            ->map(fn (Collection $cobros) => [
                'cobrador' => $cobros->first()->cobrador?->nombre_completo ?? 'Sin cobrador',
                'total' => round($cobros->sum('cobrado_bs'), 2),
                'por_metodo' => collect(config('sofia.metodos_pago'))->map(fn ($etiqueta, $m) => [
                    'metodo' => $m, 'etiqueta' => $etiqueta,
                    'cantidad' => $cobros->where('metodo_pago', $m)->count(),
                    'total' => round($cobros->where('metodo_pago', $m)->sum('cobrado_bs'), 2),
                ])->values(),
                'cobros' => $cobros->map(fn (Cobranza $c) => self::conEstadoDeRespaldo($c))->values(),
            ])->values();
    }

    /** Tesorería aprueba: nace el ingreso (recibo oficial), la cobranza queda pagada y la cuota, si se cubrió, cobrada. */
    public function aprobar(Cobranza $cobranza, int $cuentaBancariaId, User $revisor): Cobranza
    {
        abort_unless($cobranza->situacion_tesoreria === 'ENVIADO', 409, 'Solo se aprueba un cobro que el cobrador envió a Tesorería.');

        // Solo se aprueba lo que está bien respaldado: si falta algo, se observa para que el cobrador lo complete.
        if ($falta = self::faltantes($cobranza)) {
            throw ValidationException::withMessages(['respaldo' => 'No se puede aprobar: '.implode(' ', $falta).' Obsérvalo para que el cobrador lo complete.']);
        }

        return DB::transaction(function () use ($cobranza, $cuentaBancariaId, $revisor) {
            // Aprobada: recibe el número del correlativo único y, si cubre la cuota, la deja cobrada.
            $this->cobranzas->aprobar($cobranza);

            $ingreso = IngresoTesoreria::create([
                'tipo' => 'RECIBO_OFICIAL', 'nro_recibo' => $cobranza->nro_recibo, 'fecha' => $cobranza->fecha_cobro,
                'cuenta_bancaria_id' => $cuentaBancariaId, 'cobranza_id' => $cobranza->id, 'monto_bs' => $cobranza->cobrado_bs,
                'concepto' => mb_substr("{$cobranza->concepto} · {$cobranza->contrato?->edificio?->denominacion}", 0, 255),
            ]);
            $ingreso->forceFill(['estado_registro' => 'APR'])->save();

            $cobranza->forceFill([
                'situacion_tesoreria' => 'APROBADO',
                'cuenta_bancaria_id' => $cobranza->cuenta_bancaria_id ?? $cuentaBancariaId,
                'revisado_en' => now(), 'revisado_por' => $revisor->id, 'observacion_tesoreria' => null,
            ])->save();

            return $cobranza;
        });
    }

    /** Tesorería devuelve el cobro al cobrador con el motivo, para que lo corrija y lo reenvíe. */
    public function observar(Cobranza $cobranza, string $motivo, User $revisor): Cobranza
    {
        abort_unless($cobranza->situacion_tesoreria === 'ENVIADO', 409, 'Solo se observa un cobro que está en Tesorería.');

        $cobranza->forceFill(['situacion_tesoreria' => 'OBSERVADO', 'observacion_tesoreria' => $motivo, 'revisado_en' => now(), 'revisado_por' => $revisor->id])->save();

        return $cobranza;
    }
}
