@php
    $sistema = $info['sistema'] === 'RENDIMIENTO_LABORAL' ? 'Rendimiento Laboral' : 'Acuerdos de Gestión';
    // La etiqueta de categoría se arma desde la escala institucional vigente
    // (1.0 a 5.0) para que el rango impreso nunca quede desactualizado.
    $formatoNota = fn($v) => number_format((float) $v, 1, '.', '');
    $catLabel = '';
    foreach (escalaCalificacionConfig()['bandas'] as $banda) {
        if ($banda['nivel'] === $info['categoria']) {
            $catLabel = $banda['etiqueta'] . ' (' . $formatoNota($banda['desde']) . ' a ' . $formatoNota($banda['hasta']) . ')';
            break;
        }
    }
    if ($catLabel === '') {
        $catLabel = 'No disponible';
    }
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<style>
    * { font-family: "DejaVu Sans", sans-serif; }
    body { font-size: 9px; color: #1e293b; }
    .header { width: 100%; border-bottom: 3px solid #00594E; padding-bottom: 6px; margin-bottom: 10px; }
    .header img { vertical-align: middle; }
    .header-titulo { font-size: 13px; font-weight: bold; color: #00594E; text-transform: uppercase; }
    .header-sub { font-size: 9px; color: #475569; }
    h2.titulo { font-size: 12px; text-align: center; margin: 10px 0 8px; color: #00594E; text-transform: uppercase; }
    .subinfo { font-size: 9px; text-align: center; margin-bottom: 10px; color: #334155; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
    th, td { border: 1px solid #64748b; padding: 4px 5px; vertical-align: top; }
    th { background: #EAF2EF; color: #00594E; font-weight: bold; text-align: center; font-size: 8.5px; text-transform: uppercase; }
    .cab { background: #00594E; color: #fff; }
    .acento { background: #B5A160; color: #fff; }
    .centro { text-align: center; }
    .negrita { font-weight: bold; }
    .resaltado { background: #FEF9C3; font-weight: bold; }
    .firma-box { width: 45%; border-top: 1px solid #334155; text-align: center; padding-top: 4px; font-size: 9px; }
    .tabla-firmas td { border: none; }
    .info-cell { font-size: 9.5px; }
    .nota { font-size: 8px; color: #475569; font-style: italic; background: #F8FAFC; }
</style>
</head>
<body>

{{-- ============ CABECERA INSTITUCIONAL ============ --}}
<table class="header" style="border:none; margin-bottom:10px;">
    <tr style="border:none;">
        <td style="border:none; width:16%;"></td>
        <td style="border:none; text-align:center;">
            <div class="header-titulo">SERAG — Sistema de Evaluación del Desempeño Laboral</div>
            <div class="header-sub">Universidad Internacional del Trópico Americano — Oficina de Talento Humano</div>
            <div class="header-sub">INFORME ANUAL DE EVALUACIÓN DEL DESEMPEÑO LABORAL</div>
        </td>
        <td style="border:none; width:16%; text-align:right;">
            <img src="{{ $info['logo'] }}" style="height: 38px;" alt="Logo">
        </td>
    </tr>
</table>

<h2 class="titulo">Evaluación anual {{ $sistema }}</h2>
<div class="subinfo">{{ !empty($info['periodo']->fecha_corte) ? 'Periodo evaluado' : 'Periodo' }}: {{ \Carbon\Carbon::parse($info['periodo']->fecha_inicio)->format('d/m/Y') }} al {{ \Carbon\Carbon::parse($info['periodo']->fecha_fin)->format('d/m/Y') }}</div>
@if(!empty($info['periodo']->fecha_corte))
<div class="subinfo"><b>Evaluación con corte por retiro del servicio el {{ \Carbon\Carbon::parse($info['periodo']->fecha_corte)->format('d/m/Y') }}</b>@if(!empty($info['periodo']->motivo_corte)) — {{ $info['periodo']->motivo_corte }}@endif</div>
@endif
<div class="subinfo" style="color:#64748b; font-style:italic;">Documento generado el {{ $generadoEn->format('d/m/Y') }} a las {{ $generadoEn->format('H:i') }}</div>

{{-- ============ INFORMACIÓN GENERAL (EVALUADO Y EVALUADOR) ============ --}}
<table style="margin-bottom: 10px;">
    <tr>
        <th colspan="2" class="cab" style="width:50%;">Información del Evaluado</th>
        <th colspan="2" class="cab" style="width:50%;">Información del Evaluador</th>
    </tr>
    <tr>
        <td class="info-cell" style="width:16%;"><b>Funcionario</b></td>
        <td class="info-cell" style="width:34%;">{{ $info['evaluado']->nombres }} {{ $info['evaluado']->apellidos }}</td>
        <td class="info-cell" style="width:16%;"><b>Evaluador</b></td>
        <td class="info-cell" style="width:34%;">{{ $info['evaluador']->nombres }} {{ $info['evaluador']->apellidos }}</td>
    </tr>
    <tr>
        <td class="info-cell"><b>Cargo</b></td>
        <td class="info-cell">{{ $info['evaluado']->cargo }}</td>
        <td class="info-cell"><b>Cargo</b></td>
        <td class="info-cell">{{ $info['evaluador']->cargo }}</td>
    </tr>
    <tr>
        <td class="info-cell"><b>Área</b></td>
        <td class="info-cell">{{ $info['evaluado']->area }}</td>
        <td class="info-cell"><b>Área</b></td>
        <td class="info-cell">{{ $info['evaluador']->area }}</td>
    </tr>
    <tr>
        <td class="info-cell"><b>Nivel</b></td>
        <td class="info-cell">{{ $info['evaluado']->nivel_jerarquico }}</td>
        <td class="info-cell"><b>Nivel</b></td>
        <td class="info-cell">{{ $info['evaluador']->nivel_jerarquico }}</td>
    </tr>
    @foreach(($info['delegaciones_texto'] ?? []) as $txt)
    <tr>
        <td class="info-cell" colspan="4"><b>Delegación de funciones:</b> {{ $txt }}</td>
    </tr>
    @endforeach
</table>

{{-- ============ RESULTADO DE LA EVALUACIÓN ============ --}}
<table>
    <tr><th colspan="2" class="cab">Resultado Consolidado Anual</th></tr>
    <tr>
        <td class="info-cell" style="width:50%;"><b>Semestre A (Primer Semestre)</b></td>
        <td class="info-cell resaltado centro">{{ $info['tiene_semestre_a'] ? $formatoNota($info['nota_semestre_a']) : 'N/A' }}</td>
    </tr>
    @if (!empty($info['importada_a']))
        <tr><td colspan="2" class="nota"><b>Nota:</b> La calificación del Semestre A fue cargada por contingencia desde el registro de Talento Humano; los soportes reposan en físico.</td></tr>
    @endif
    @if (!$info['tiene_semestre_a'] && $info['tiene_semestre_b'])
        <tr><td colspan="2" class="nota"><b>Nota:</b> El funcionario ingresó en el Semestre B; por normativa institucional, la calificación obtenida en el Semestre B rige como la calificación definitiva anual.</td></tr>
    @endif
    <tr>
        <td class="info-cell"><b>Semestre B (Segundo Semestre)</b></td>
        <td class="info-cell resaltado centro">{{ $info['tiene_semestre_b'] ? $formatoNota($info['nota_semestre_b']) : 'N/A' }}</td>
    </tr>
    @if (!empty($info['importada_b']))
        <tr><td colspan="2" class="nota"><b>Nota:</b> La calificación del Semestre B fue cargada por contingencia desde el registro de Talento Humano; los soportes reposan en físico.</td></tr>
    @endif
    <tr>
        <td class="info-cell"><b>Categoría Final</b></td>
        <td class="info-cell resaltado centro">{{ $catLabel }}</td>
    </tr>
    <tr>
        <td class="info-cell" style="background:#EAF2EF;"><b>CALIFICACIÓN DEFINITIVA ANUAL</b></td>
        <td class="info-cell resaltado centro" style="background:#EAF2EF; font-size:12px;">{{ $info['nota_anual'] !== null ? $formatoNota($info['nota_anual']) : 'N/A' }}</td>
    </tr>
</table>

{{-- ============ NOTIFICACIÓN DE LA CALIFICACIÓN ============ --}}
<table>
    <tr><th colspan="2" class="cab">Notificación de la Calificación</th></tr>
    <tr>
        <td class="info-cell" style="width:50%;"><b>Semestre A — Constancia de notificación</b></td>
        <td class="info-cell">
            @php $notifA = collect($info['notificaciones'])->firstWhere('semestre', 'A'); @endphp
            @if ($notifA)
                Firmada el <span class="resaltado">{{ \Carbon\Carbon::parse($notifA['fecha_firma'])->format('d/m/Y') }}</span>
                a las {{ \Carbon\Carbon::parse($notifA['fecha_firma'])->format('H:i') }}
                @if (! empty($notifA['documento']))
                    <div><a href="{{ $notifA['documento'] }}" target="_blank">{{ $notifA['documento'] }}</a></div>
                    <span style="font-size:7.5px;color:#64748b;">Enlace registrado por el evaluado a la copia firmada en original y radicada en la Oficina de Talento Humano.</span>
                @endif
            @else
                Pendiente de firma del evaluado
            @endif
        </td>
    </tr>
    <tr>
        <td class="info-cell"><b>Semestre B — Constancia de notificación</b></td>
        <td class="info-cell">
            @php $notifB = collect($info['notificaciones'])->firstWhere('semestre', 'B'); @endphp
            @if ($notifB)
                Firmada el <span class="resaltado">{{ \Carbon\Carbon::parse($notifB['fecha_firma'])->format('d/m/Y') }}</span>
                a las {{ \Carbon\Carbon::parse($notifB['fecha_firma'])->format('H:i') }}
                @if (! empty($notifB['documento']))
                    <div><a href="{{ $notifB['documento'] }}" target="_blank">{{ $notifB['documento'] }}</a></div>
                    <span style="font-size:7.5px;color:#64748b;">Enlace registrado por el evaluado a la copia firmada en original y radicada en la Oficina de Talento Humano.</span>
                @endif
            @else
                Pendiente de firma del evaluado
            @endif
        </td>
    </tr>
</table>

<div style="margin:8px 0;"><b>Capacitaciones sugeridas:</b> {{ $info['capacitaciones'] ?: 'Ninguna registrada' }}</div>

{{-- ============ FIRMAS ============ --}}
<table class="tabla-firmas" style="margin-top:20px;">
    <tr>
        <td style="width:50%; text-align:left;">
            <div class="firma-box">FIRMA EVALUADO</div>
            <div style="font-size:9px; text-align:center; margin-top:2px;">{{ $info['evaluado']->nombres }} {{ $info['evaluado']->apellidos }}</div>
        </td>
        <td style="width:50%; text-align:right;">
            <div class="firma-box">FIRMA EVALUADOR</div>
            <div style="font-size:9px; text-align:center; margin-top:2px;">{{ $info['evaluador']->nombres }} {{ $info['evaluador']->apellidos }}</div>
        </td>
    </tr>
</table>

</body>
</html>
