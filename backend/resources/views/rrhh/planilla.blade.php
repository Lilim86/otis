@php
    $p = $d['planilla'];
    $bs = fn ($v) => number_format((float) $v, 2, ',', '.');
    $meses = ['', 'ENERO', 'FEBRERO', 'MARZO', 'ABRIL', 'MAYO', 'JUNIO', 'JULIO', 'AGOSTO', 'SEPTIEMBRE', 'OCTUBRE', 'NOVIEMBRE', 'DICIEMBRE'];
    [$anio, $mes] = explode('-', $p->periodo);
    $aguinaldo = $p->tipo === 'AGUINALDO';
    $suma = fn ($c) => $p->detalles->sum(fn ($f) => (float) $f->{$c});
@endphp
<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Planilla {{ $p->periodo }}</title>@include('rrhh._estilos')</head>
<body>
@if($p->estado_registro !== 'APR')<div class="aviso">BORRADOR · PLANILLA SIN APROBAR</div>@endif
<table class="cab"><tr>
    <td><div class="empresa">{{ $d['emisor']['razon_social'] }}</div><div class="sub">NIT {{ $d['emisor']['nit'] }} · {{ $d['emisor']['direccion'] }} · {{ $d['emisor']['ciudad'] }}</div></td>
    <td style="text-align:right" class="sub">Nº patronal / CNS: ____________<br>Emitida: {{ now()->format('d/m/Y H:i') }}</td>
</tr></table>
<div class="titulo">{{ $aguinaldo ? 'PLANILLA DE AGUINALDO DE NAVIDAD' : 'PLANILLA DE SUELDOS Y SALARIOS' }} · {{ $aguinaldo ? 'GESTIÓN '.$anio : $meses[(int) $mes].' '.$anio }}</div>
<div class="sub" style="text-align:center;margin-bottom:6px">(Expresado en bolivianos)</div>

<table class="grid">
    <thead><tr>
        <th>Nº</th><th>CI</th><th>Apellidos y nombres</th><th>Cargo</th><th>Ingreso</th><th>{{ $aguinaldo ? 'Días año' : 'Días trab.' }}</th><th>Haber básico</th>
        @unless($aguinaldo)<th>Bono antig.</th><th>Horas extra</th><th>Otros ingresos</th>@endunless
        <th>{{ $aguinaldo ? 'Aguinaldo' : 'Total ganado' }}</th>
        @unless($aguinaldo)<th>AFP 12,71%</th><th>Ap. solidario</th><th>RC-IVA</th><th>Atrasos</th><th>Anticipos</th><th>Total desc.</th>@endunless
        <th>Líquido pagable</th><th style="width:70px">Firma</th>
    </tr></thead>
    <tbody>
    @foreach($p->detalles as $i => $f)
        <tr>
            <td style="text-align:center">{{ $i + 1 }}</td><td>{{ $f->personal?->ci }}</td><td>{{ $f->personal?->nombre_completo }}</td><td>{{ $f->personal?->cargo?->nombre }}</td>
            <td>{{ $f->personal?->fecha_ingreso?->format('d/m/Y') }}</td><td style="text-align:center">{{ $f->dias_trabajados }}</td><td class="num">{{ $bs($f->haber_basico_bs) }}</td>
            @unless($aguinaldo)<td class="num">{{ $bs($f->bono_antiguedad_bs) }}</td><td class="num">{{ $bs($f->horas_extra_bs) }}</td><td class="num">{{ $bs($f->otros_ingresos_bs) }}</td>@endunless
            <td class="num">{{ $bs($f->total_ganado_bs ?: $f->haber_basico_bs) }}</td>
            @unless($aguinaldo)<td class="num">{{ $bs($f->afp_bs) }}</td><td class="num">{{ $bs($f->aporte_solidario_bs) }}</td><td class="num">{{ $bs($f->rc_iva_bs) }}</td><td class="num">{{ $bs($f->faltas_atrasos_bs) }}</td><td class="num">{{ $bs($f->anticipos_bs) }}</td><td class="num">{{ $bs($f->descuentos_bs) }}</td>@endunless
            <td class="num"><b>{{ $bs($f->liquido_bs) }}</b></td><td></td>
        </tr>
    @endforeach
    <tr class="tot">
        <td colspan="6" style="text-align:right">TOTALES</td><td class="num">{{ $bs($suma('haber_basico_bs')) }}</td>
        @unless($aguinaldo)<td class="num">{{ $bs($suma('bono_antiguedad_bs')) }}</td><td class="num">{{ $bs($suma('horas_extra_bs')) }}</td><td class="num">{{ $bs($suma('otros_ingresos_bs')) }}</td>@endunless
        <td class="num">{{ $bs($p->total_haberes_bs) }}</td>
        @unless($aguinaldo)<td class="num">{{ $bs($suma('afp_bs')) }}</td><td class="num">{{ $bs($suma('aporte_solidario_bs')) }}</td><td class="num">{{ $bs($suma('rc_iva_bs')) }}</td><td class="num">{{ $bs($suma('faltas_atrasos_bs')) }}</td><td class="num">{{ $bs($suma('anticipos_bs')) }}</td><td class="num">{{ $bs($p->total_descuentos_bs) }}</td>@endunless
        <td class="num">{{ $bs($p->total_liquido_bs) }}</td><td></td>
    </tr>
    </tbody>
</table>

@unless($aguinaldo)
<table style="width:45%;margin-top:8px" class="grid">
    <tr><th colspan="2">Aportes patronales (a cargo de la empresa)</th></tr>
    @foreach(config('sofia.rrhh.aportes_patronales') as $nombre => $pct)
        <tr><td>{{ ['cns' => 'Caja Nacional de Salud', 'riesgo_profesional' => 'Riesgo profesional', 'provivienda' => 'Pro vivienda', 'solidario' => 'Aporte patronal solidario'][$nombre] ?? $nombre }} ({{ $pct }}%)</td><td class="num">{{ $bs($p->total_haberes_bs * $pct / 100) }}</td></tr>
    @endforeach
    <tr class="tot"><td>Total aportes patronales</td><td class="num">{{ $bs($p->total_patronal_bs) }}</td></tr>
</table>
@endunless

<table class="firma"><tr>
    <td><div class="linea">ELABORADO POR<br>Recursos Humanos</div></td>
    <td><div class="linea">REVISADO POR<br>Contabilidad</div></td>
    <td><div class="linea">APROBADO POR<br>{{ config('sofia.gerente_general') }} · Gerente General</div></td>
</tr></table>
</body></html>
