@php
    $p = $d['planilla'];
    $bs = fn ($v) => number_format((float) $v, 2, ',', '.');
    $meses = ['', 'ENERO', 'FEBRERO', 'MARZO', 'ABRIL', 'MAYO', 'JUNIO', 'JULIO', 'AGOSTO', 'SEPTIEMBRE', 'OCTUBRE', 'NOVIEMBRE', 'DICIEMBRE'];
    [$anio, $mes] = explode('-', $p->periodo);
    $aguinaldo = $p->tipo === 'AGUINALDO';
@endphp
<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Boletas {{ $p->periodo }}</title>@include('rrhh._estilos')
<style>.salto { page-break-after: always; } .caja td { border: 1px solid #c9ced6; padding: 3px 5px; } .et { color: #555; }</style></head>
<body>
@foreach($p->detalles as $f)
<div class="{{ $loop->last ? '' : 'salto' }}">
    <table class="cab"><tr>
        <td><div class="empresa">{{ $d['emisor']['nombre_comercial'] }}</div><div class="sub">{{ $d['emisor']['razon_social'] }} · NIT {{ $d['emisor']['nit'] }}</div></td>
        <td style="text-align:right"><div class="titulo" style="margin:0">{{ $aguinaldo ? 'BOLETA DE AGUINALDO' : 'BOLETA DE PAGO' }}</div><div class="sub">{{ $aguinaldo ? 'Gestión '.$anio : $meses[(int) $mes].' '.$anio }}</div></td>
    </tr></table>
    <table class="caja" style="margin-top:6px">
        <tr><td class="et" width="18%">Trabajador</td><td><b>{{ $f->personal?->nombre_completo }}</b></td><td class="et" width="12%">CI</td><td width="18%">{{ $f->personal?->ci }}</td></tr>
        <tr><td class="et">Cargo</td><td>{{ $f->personal?->cargo?->nombre }}</td><td class="et">Ingreso</td><td>{{ $f->personal?->fecha_ingreso?->format('d/m/Y') }}</td></tr>
        <tr><td class="et">NUA/CUA</td><td>{{ $f->personal?->nua_cua ?: '—' }}</td><td class="et">{{ $aguinaldo ? 'Días del año' : 'Días trabajados' }}</td><td>{{ $f->dias_trabajados }}</td></tr>
    </table>
    <table style="margin-top:6px"><tr>
        <td width="50%" style="vertical-align:top;padding-right:4px">
            <table class="grid"><tr><th colspan="2">INGRESOS</th></tr>
                @if($aguinaldo)
                    <tr><td>Aguinaldo de Navidad</td><td class="num">{{ $bs($f->total_ganado_bs) }}</td></tr>
                @else
                    <tr><td>Haber básico ({{ $f->dias_trabajados }} días)</td><td class="num">{{ $bs($f->haber_basico_bs * $f->dias_trabajados / 30) }}</td></tr>
                    <tr><td>Bono de antigüedad</td><td class="num">{{ $bs($f->bono_antiguedad_bs) }}</td></tr>
                    <tr><td>Horas extra</td><td class="num">{{ $bs($f->horas_extra_bs) }}</td></tr>
                    <tr><td>Otros ingresos</td><td class="num">{{ $bs($f->otros_ingresos_bs) }}</td></tr>
                @endif
                <tr class="tot"><td>Total ganado</td><td class="num">{{ $bs($f->total_ganado_bs ?: $f->haber_basico_bs) }}</td></tr>
            </table>
        </td>
        <td width="50%" style="vertical-align:top;padding-left:4px">
            <table class="grid"><tr><th colspan="2">DESCUENTOS</th></tr>
                @if($aguinaldo)
                    <tr><td>El aguinaldo no tiene descuentos de ley</td><td class="num">0,00</td></tr>
                @else
                    <tr><td>Aportes laborales AFP (12,71%)</td><td class="num">{{ $bs($f->afp_bs) }}</td></tr>
                    <tr><td>Aporte nacional solidario</td><td class="num">{{ $bs($f->aporte_solidario_bs) }}</td></tr>
                    <tr><td>RC-IVA</td><td class="num">{{ $bs($f->rc_iva_bs) }}</td></tr>
                    <tr><td>Atrasos</td><td class="num">{{ $bs($f->faltas_atrasos_bs) }}</td></tr>
                    <tr><td>Anticipos</td><td class="num">{{ $bs($f->anticipos_bs) }}</td></tr>
                @endif
                <tr class="tot"><td>Total descuentos</td><td class="num">{{ $bs($f->descuentos_bs) }}</td></tr>
            </table>
        </td>
    </tr></table>
    <table class="grid" style="margin-top:6px"><tr class="tot"><td style="font-size:10px">LÍQUIDO PAGABLE · {{ \App\Support\NumeroLetras::moneda((float) $f->liquido_bs, 'Bolivianos') }}</td><td class="num" style="font-size:12px" width="22%">Bs {{ $bs($f->liquido_bs) }}</td></tr></table>
    @if($f->personal?->cuenta_pago)<div class="sub" style="margin-top:3px">Abono en cuenta {{ $f->personal->banco_pago }} Nº {{ $f->personal->cuenta_pago }}</div>@endif
    <table class="firma" style="margin-top:30px"><tr>
        <td><div class="linea">Recursos Humanos</div></td>
        <td><div class="linea">Recibí conforme · {{ $f->personal?->nombre_completo }}</div></td>
    </tr></table>
</div>
@endforeach
</body></html>
