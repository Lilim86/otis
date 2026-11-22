<?php

namespace App\Services;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * QR de cobro. El sistema lo genera solo (tarjeta SVG con el formato del QR del banco: banco arriba, el código al centro
 * y abajo cuenta, monto, vencimiento, destinatario, glosa y uso único), con el monto de cada cuota cuando se pide.
 *
 * Importante: el QR interoperable de los bancos bolivianos lo firma el banco con su propia API. Mientras la empresa no
 * conecte esa API, el QR generado lleva los datos del pago en texto (se leen con la cámara para transferir) y el cobro
 * se respalda con el comprobante que sube quien pagó. Cobranzas puede subir la imagen oficial que le dio el banco:
 * esa reemplaza al QR genérico (no al de cada cuota, que siempre se genera con su monto).
 */
class QrCobroService
{
    private const CARPETA = 'pagos/qr';

    private const DATOS = self::CARPETA.'/datos.json';

    public function datos(): array
    {
        $propios = Storage::exists(self::DATOS) ? (array) json_decode(Storage::get(self::DATOS), true) : [];

        return array_merge(config('sofia.pagos.qr'), $propios, ['personalizado' => $this->rutaPropia() !== null]);
    }

    /**
     * Imagen del QR. Sin monto: la imagen oficial que subió Cobranzas o, si no hay, la tarjeta generada.
     * Con monto (o referencia): siempre se genera, para que el cliente pague exactamente lo de su cuota.
     *
     * @return array{0:string,1:string} contenido y tipo MIME
     */
    public function imagen(?float $monto = null, ?string $referencia = null): array
    {
        if ($monto === null && $referencia === null && ($ruta = $this->rutaPropia())) {
            return [Storage::get($ruta), Storage::mimeType($ruta) ?: 'image/png'];
        }

        return [$this->tarjeta($monto, $referencia), 'image/svg+xml'];
    }

    /** La imagen como data URI, para incrustarla en los PDF. */
    public function dataUri(?float $monto = null, ?string $referencia = null): string
    {
        [$contenido, $tipo] = $this->imagen($monto, $referencia);

        return "data:{$tipo};base64,".base64_encode($contenido);
    }

    /** Texto que lleva el código: los datos para pagar, legibles con cualquier lector de QR. */
    public function contenido(?float $monto = null, ?string $referencia = null): string
    {
        $d = $this->datos();
        $monto ??= isset($d['monto']) && $d['monto'] !== '' ? (float) $d['monto'] : null;

        return implode("\n", array_filter([
            'PAGO A '.mb_strtoupper((string) ($d['glosa'] ?: config('sofia.emisor.nombre_comercial'))),
            'Banco: '.$d['banco'],
            'Cuenta: '.$d['cuenta'],
            'Titular: '.$d['titular'],
            'Moneda: BOB',
            $monto !== null ? 'Monto: '.number_format($monto, 2, '.', '') : null,
            $referencia ? "Referencia: {$referencia}" : null,
            ! empty($d['vence']) ? 'Vence: '.Carbon::parse($d['vence'])->format('d-m-Y') : null,
        ]));
    }

    /** Tarjeta SVG del QR, con el mismo orden de datos que el QR que entrega el banco. */
    public function tarjeta(?float $monto = null, ?string $referencia = null): string
    {
        $d = $this->datos();
        $monto ??= isset($d['monto']) && $d['monto'] !== '' ? (float) $d['monto'] : null;
        $e = fn ($t) => htmlspecialchars((string) $t, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        // Corrección H (30 %): aguanta el sello del centro sin dejar de leerse.
        $matriz = Encoder::encode($this->contenido($monto, $referencia), ErrorCorrectionLevel::H(), 'UTF-8')->getMatrix();
        $n = $matriz->getWidth();
        $lado = 480;
        $x0 = 60;
        $y0 = 120;
        $m = $lado / $n;

        $modulos = '';
        for ($y = 0; $y < $n; $y++) {
            for ($x = 0; $x < $n; $x++) {
                if ($matriz->get($x, $y) === 1) {
                    $modulos .= sprintf('M%.2f %.2fh%.2fv%.2fh-%.2fz', $x0 + $x * $m, $y0 + $y * $m, $m, $m, $m);
                }
            }
        }

        $cx = $x0 + $lado / 2;
        $cy = $y0 + $lado / 2;
        $vence = ! empty($d['vence']) ? Carbon::parse($d['vence'])->format('d-m-Y') : '—';
        $textoMonto = $monto !== null ? number_format($monto, 2, '.', ',').' Bs.' : 'Libre';
        $glosa = mb_strimwidth((string) ($d['glosa'] ?: config('sofia.emisor.nombre_comercial')), 0, 26, '…');
        $titular = mb_strimwidth((string) $d['titular'], 0, 24, '…');
        $ref = $referencia ? '<text x="300" y="702" text-anchor="middle" font-size="15" fill="#555">Ref: '.$e($referencia).'</text>' : '';
        $alto = $referencia ? 724 : 700;
        $marco = $alto - 2;
        $yBs = $cy + 12;

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 600 {$alto}" width="600" height="{$alto}" font-family="Arial, Helvetica, sans-serif">
  <rect x="1" y="1" width="598" height="{$marco}" rx="28" fill="#ffffff" stroke="#c9ced6" stroke-width="2"/>
  <rect x="150" y="26" width="300" height="70" rx="12" fill="#eef3fb"/>
  <text x="300" y="60" text-anchor="middle" font-size="30" font-weight="bold" fill="#1d4e9e">{$e(mb_strtoupper($d['banco']))}</text>
  <text x="300" y="84" text-anchor="middle" font-size="14" fill="#4a5a75">QR de cobro · {$e(config('sofia.emisor.nombre_comercial'))}</text>
  <path d="{$modulos}" fill="#000000"/>
  <circle cx="{$cx}" cy="{$cy}" r="46" fill="#ffffff"/>
  <circle cx="{$cx}" cy="{$cy}" r="38" fill="none" stroke="#000000" stroke-width="3"/>
  <text x="{$cx}" y="{$yBs}" text-anchor="middle" font-size="34" font-weight="bold" fill="#000000">Bs</text>
  <text x="40" y="642" font-size="17" fill="#333">Cta:{$e($d['cuenta'])}</text>
  <text x="300" y="642" text-anchor="middle" font-size="17" fill="#333">Monto:{$e($textoMonto)}</text>
  <text x="560" y="642" text-anchor="end" font-size="17" fill="#333">Ven:{$e($vence)}</text>
  <text x="40" y="674" font-size="17" fill="#333">Dest:{$e($titular)}</text>
  <text x="300" y="674" text-anchor="middle" font-size="17" fill="#333">Glosa:{$e($glosa)}</text>
  <text x="560" y="674" text-anchor="end" font-size="17" fill="#333">Uso único:{$e(! empty($d['uso_unico']) ? 'SI' : 'NO')}</text>
  {$ref}
</svg>
SVG;
    }

    public function guardar(?UploadedFile $imagen, array $datos, int $usuarioId): array
    {
        if ($imagen) {
            foreach (Storage::files(self::CARPETA) as $anterior) {
                if ($anterior !== self::DATOS) {
                    Storage::delete($anterior);
                }
            }
            $imagen->storeAs(self::CARPETA, 'qr.'.strtolower($imagen->extension() ?: 'png'));
        }

        $actuales = Storage::exists(self::DATOS) ? (array) json_decode(Storage::get(self::DATOS), true) : [];
        Storage::put(self::DATOS, json_encode(array_merge($actuales, $datos, [
            'prueba' => (bool) ($datos['prueba'] ?? $actuales['prueba'] ?? false),
            'actualizado_por' => $usuarioId, 'actualizado_en' => now()->toIso8601String(),
        ]), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        return $this->datos();
    }

    /** Vuelve a los datos de config y al QR generado por el sistema. */
    public function restablecer(): array
    {
        Storage::deleteDirectory(self::CARPETA);

        return $this->datos();
    }

    private function rutaPropia(): ?string
    {
        return collect(Storage::files(self::CARPETA))->first(fn ($f) => $f !== self::DATOS);
    }
}
