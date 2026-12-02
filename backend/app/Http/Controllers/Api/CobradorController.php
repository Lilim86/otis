<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cobranza;
use App\Models\CuentaBancaria;
use App\Services\CobradorService;
use App\Services\ComprobanteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Portal del cobrador: su ruta, sus cobros con factura y recibo, y el envío a Tesorería. Todo limitado a lo suyo. */
class CobradorController extends Controller
{
    public function __construct(private CobradorService $servicio) {}

    public function ruta(Request $request): JsonResponse
    {
        // Las cuentas de la empresa van aparte: el cobrador elige a cuál transfirió el cliente.
        $cuentas = CuentaBancaria::with('banco')->where('estado', true)->get()
            ->map(fn ($c) => ['id' => $c->id, 'texto' => trim(($c->banco?->sigla ?: $c->banco?->nombre)." · {$c->numero_cuenta} ({$c->moneda})")]);

        return response()->json(['data' => $this->servicio->ruta($request->user()->persona_id), 'cuentas' => $cuentas]);
    }

    public function cobros(Request $request): JsonResponse
    {
        $f = $request->validate(['situacion' => ['nullable', Rule::in(array_keys(config('sofia.situaciones_tesoreria')))]]);

        $cobros = Cobranza::with(['contrato.empresa', 'contrato.edificio', 'cuota', 'cuentaBancaria.banco'])
            ->where('cobrador_id', $request->user()->persona_id)->whereNotNull('situacion_tesoreria')
            ->when($f['situacion'] ?? null, fn ($q, $s) => $q->where('situacion_tesoreria', $s))
            ->orderByDesc('fecha_cobro')->orderByDesc('id')->limit(200)->get()
            ->map(fn (Cobranza $c) => CobradorService::conEstadoDeRespaldo($c));

        return response()->json(['data' => $cobros]);
    }

    public function registrar(Request $request): JsonResponse
    {
        $datos = $this->validar($request, null);
        $cobranza = $this->servicio->registrar($request->user(), $datos, $request->file('respaldo'));

        return response()->json(['message' => 'Cobro registrado. La factura y el recibo oficial salen cuando Tesorería lo apruebe.', 'data' => $this->cargar($cobranza)], 201);
    }

    public function actualizar(Request $request, string $id): JsonResponse
    {
        $cobranza = $this->propio($request, $id);
        $cobranza = $this->servicio->actualizar($cobranza, $this->validar($request, $cobranza), $request->file('respaldo'));

        return response()->json(['data' => $this->cargar($cobranza)]);
    }

    /** El comprobante QR, el boucher o la foto del cheque que subió el cobrador. */
    public function respaldo(Request $request, string $id)
    {
        $cobranza = $this->propio($request, $id);
        abort_unless($cobranza->respaldo_path && Storage::exists($cobranza->respaldo_path), 404, 'Este cobro no tiene respaldo.');

        return Storage::response($cobranza->respaldo_path, $cobranza->respaldo_nombre ?? 'respaldo');
    }

    public function eliminar(Request $request, string $id): Response
    {
        $this->servicio->eliminar($this->propio($request, $id));

        return response()->noContent();
    }

    /** Envía a Tesorería los cobros elegidos (o todos los que están por enviar u observados). */
    public function enviar(Request $request): JsonResponse
    {
        $f = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['integer']]);
        ['enviados' => $enviados, 'incompletos' => $incompletos] = $this->servicio->enviar($request->user()->persona_id, $f['ids']);

        if ($enviados === 0) {
            return response()->json([
                'message' => $incompletos ? 'Ninguno se envió: a los cobros elegidos les faltan datos o respaldos. Complétalos primero.' : 'No hay cobros por enviar entre los elegidos.',
                'incompletos' => $incompletos,
            ], 422);
        }

        $mensaje = "Enviaste {$enviados} cobro(s) a Tesorería.";
        if ($incompletos) {
            $mensaje .= ' '.count($incompletos).' se quedaron contigo porque les falta algo: complétalos y vuelve a enviarlos.';
        }

        return response()->json(['message' => $mensaje, 'enviados' => $enviados, 'incompletos' => $incompletos]);
    }

    public function comprobante(Request $request, string $id, string $tipo): Response
    {
        abort_unless(in_array($tipo, ComprobanteService::TIPOS, true), 404, 'Tipo de comprobante no válido.');
        $cobranza = $this->propio($request, $id);
        $comprobantes = app(ComprobanteService::class);

        return $comprobantes->pdf($cobranza, $tipo)->stream($comprobantes->nombreArchivo($cobranza, $tipo));
    }

    /** $actual es null al registrar; al corregir, el cobro que se corrige (si ya tiene respaldo, no hace falta volver a subirlo). */
    private function validar(Request $request, ?Cobranza $actual): array
    {
        $metodo = $request->input('metodo_pago');
        $nuevo = $actual === null;
        $porBanco = in_array($metodo, ['QR', 'TRANSFERENCIA'], true);
        $faltaArchivo = CobradorService::pideRespaldo($metodo) && ! $actual?->respaldo_path;
        $queSubir = mb_strtolower(config('sofia.respaldos_pago.'.$metodo, 'el respaldo'));

        $datos = $request->validate([
            'cuota_id' => [$nuevo ? 'required' : 'prohibited', 'integer'],
            'tipo_cobro' => ['required', Rule::in(array_keys(config('sofia.tipos_cobro')))],
            'metodo_pago' => ['required', Rule::in(array_keys(config('sofia.metodos_pago')))],
            'monto' => ['required', 'numeric', 'min:0.01', 'max:9999999'],
            'fecha_cobro' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.today()->subDays(60)->toDateString()],
            // Número del talonario físico (referencia): el recibo oficial lo numera el sistema.
            'nro_talonario' => ['nullable', 'string', 'max:40'],
            'factura_a_nombre' => ['nullable', 'string', 'max:255'],
            'nit_facturado' => ['nullable', 'string', 'max:30'],
            'nro_cheque' => [Rule::requiredIf($metodo === 'CHEQUE'), 'nullable', 'string', 'max:30'],
            'banco_cheque' => [Rule::requiredIf($metodo === 'CHEQUE'), 'nullable', 'string', 'max:80'],
            'nro_transferencia' => [Rule::requiredIf($porBanco), 'nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9\-\/ ]+$/'],
            'cuenta_bancaria_id' => [Rule::requiredIf($porBanco), 'nullable', Rule::exists('cuentas_bancarias', 'id')->whereNull('deleted_at')->where('estado', true)],
            // Respaldo: comprobante del QR, boucher de la transferencia o foto del cheque.
            'respaldo' => [Rule::requiredIf($faltaArchivo), 'nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:4096'],
        ], [
            'nro_cheque.required' => 'Anota el número del cheque.',
            'banco_cheque.required' => 'Anota el banco del cheque.',
            'nro_transferencia.required' => $metodo === 'QR' ? 'Anota el número de operación del pago QR.' : 'Anota el número de la transferencia.',
            'nro_transferencia.regex' => 'El número solo lleva letras, números, guiones y barras.',
            'cuenta_bancaria_id.required' => $metodo === 'QR' ? 'Elige la cuenta del QR al que pagó el cliente.' : 'Elige la cuenta a la que transfirió el cliente.',
            'respaldo.required' => "Sube {$queSubir}.",
            'respaldo.mimes' => 'El respaldo debe ser una foto (JPG o PNG) o un PDF.',
            'respaldo.max' => 'El respaldo no puede pesar más de 4 MB.',
            'fecha_cobro.after_or_equal' => 'La fecha del cobro no puede tener más de 60 días.',
        ]);
        unset($datos['respaldo']);

        return $datos;
    }

    private function propio(Request $request, string $id): Cobranza
    {
        return Cobranza::where('cobrador_id', $request->user()->persona_id)->whereNotNull('situacion_tesoreria')->findOrFail($id);
    }

    private function cargar(Cobranza $cobranza): Cobranza
    {
        return CobradorService::conEstadoDeRespaldo($cobranza->refresh()->load(['contrato.empresa', 'contrato.edificio', 'cuota', 'cuentaBancaria.banco']));
    }
}
