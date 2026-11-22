@php
    $p = $d['p'];
    $f = $d['f'];
    $bs = fn ($v) => number_format((float) $v, 2, ',', '.');
    $a = $f['antiguedad'];
@endphp
<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Finiquito {{ $p->ci }}</title>@include('rrhh._estilos')
<style>body { font-size: 10px; } .caja td { border: 1px solid #c9ced6; padding: 5px 7px; } .et { color: #555; width: 30%; } p { line-height: 1.5; text-align: justify; }</style></head>
<body>
@if($d['simulacion'])<div class="aviso">SIMULACIÓN · EL TRABAJADOR SIGUE EN LA EMPRESA</div>@endif
<div class="empresa">{{ $d['emisor']['razon_social'] }}</div>
<div class="sub">NIT {{ $d['emisor']['nit'] }} · {{ $d['emisor']['direccion'] }} · {{ $d['emisor']['ciudad'] }}</div>
<div class="titulo" style="margin-top:14px">FINIQUITO · LIQUIDACIÓN DE BENEFICIOS SOCIALES</div>

<table class="caja" style="margin-top:10px">
    <tr><td class="et">Trabajador</td><td><b>{{ $p->nombre_completo }}</b> · CI {{ $p->ci }}</td></tr>
    <tr><td class="et">Cargo</td><td>{{ $p->cargo?->nombre }}</td></tr>
    <tr><td class="et">Fecha de ingreso</td><td>{{ $p->fecha_ingreso?->format('d/m/Y') }}</td></tr>
    <tr><td class="et">Fecha de retiro</td><td>{{ $d['fecha']->format('d/m/Y') }}</td></tr>
    <tr><td class="et">Motivo del retiro</td><td>{{ $d['motivo'] }}</td></tr>
    <tr><td class="et">Tiempo de servicio</td><td>{{ $a['anios'] }} año(s), {{ $a['meses'] }} mes(es) y {{ $a['dias'] }} día(s)</td></tr>
    <tr><td class="et">Sueldo promedio indemnizable</td><td>Bs {{ $bs($f['promedio']) }} <span class="sub">(promedio de los últimos 3 meses o haber básico + bono de antigüedad)</span></td></tr>
</table>

<table class="grid" style="margin-top:12px">
    <tr><th style="text-align:left">Concepto</th><th style="text-align:left">Detalle</th><th>Monto (Bs)</th></tr>
    @forelse($f['conceptos'] as $c)
        <tr><td>{{ $c['concepto'] }}</td><td>{{ $c['detalle'] }}</td><td class="num">{{ $bs($c['monto']) }}</td></tr>
    @empty
        <tr><td colspan="3">No corresponden beneficios.</td></tr>
    @endforelse
    <tr class="tot"><td colspan="2" style="text-align:right">TOTAL A PAGAR</td><td class="num">{{ $bs($f['total']) }}</td></tr>
</table>
<p style="margin-top:8px"><b>Son:</b> {{ \App\Support\NumeroLetras::moneda((float) $f['total'], 'Bolivianos') }}</p>

<p>Yo, <b>{{ $p->nombre_completo }}</b>, con CI {{ $p->ci }}, declaro haber recibido de {{ $d['emisor']['razon_social'] }} la suma indicada por concepto de
mis beneficios sociales, conforme a la Ley General del Trabajo y sus decretos reglamentarios, sin tener nada más que reclamar por los conceptos aquí liquidados.</p>
<p class="sub">Liquidación calculada por el sistema con los parámetros vigentes (salario mínimo Bs {{ $bs(config('sofia.rrhh.salario_minimo')) }}). Debe ser revisada por Recursos Humanos
y, cuando corresponda, visada por la Jefatura Departamental de Trabajo.</p>

<table class="firma" style="margin-top:60px"><tr>
    <td><div class="linea">{{ config('sofia.gerente_general') }}<br>Gerente General</div></td>
    <td><div class="linea">Recursos Humanos</div></td>
    <td><div class="linea">{{ $p->nombre_completo }}<br>CI {{ $p->ci }} · Trabajador</div></td>
</tr></table>
</body></html>
