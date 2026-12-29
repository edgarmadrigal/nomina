<?php
/**
 * Vista previa de los reportes de la nómina con formato de Microsip (datos de NominaReportesModel::listado):
 *   moneda     = Desglose de moneda (pagos en efectivo, por denominación)
 *   pagos      = Relación de pagos de nómina (neto por empleado, forma de pago, banco/cuenta/cheque, firma)
 *   relaciones = Relaciones de la nómina (por concepto: empleados con unidades e importe)
 *   aguinaldo  = Determinación de los días de aguinaldo (NominaReportesModel::determinacionAguinaldo)
 *   impuestos  = Impuestos de nómina: ISR retenido, SUBEM entregado e impuesto estatal por período (NominaReportesModel::impuestos)
 *   subsidio   = Subsidio para el empleo aplicado y entregado por período (NominaReportesModel::impuestos)
 *   auxiliares = Auxiliares de los empleados: por empleado y concepto, cada pago del período (NominaReportesModel::auxiliares)
 *   ahorro     = Ahorro de los empleados: estado de cuenta por concepto de ahorro en el período (NominaReportesModel::ahorro)
 *   incidencias = Incidencias: ingresos, reingresos, bajas, cambios de salario y de registro patronal (NominaReportesModel::incidencias)
 *   ptu        = PTU del ejercicio: pagos de las nóminas de reparto de utilidades del año (NominaReportesModel::ptu)
 *   riesgos    = Declaración anual de riesgos de trabajo: prima de riesgo por registro patronal (NominaReportesModel::riesgosTrabajo)
 *   vacaciones = Períodos vacacionales: días de vacaciones por año de servicio, disfrutados y pendientes (NominaReportesModel::periodosVacacionales)
 *   ptudet     = Determinación del reparto de utilidades de una nómina de PTU (NominaReportesModel::determinacionPtu)
 *   isranual   = Impuesto anual de los empleados: cálculo anual del ISR, a cargo / a favor (NominaReportesModel::isrAnual)
 *   periodicos = Relaciones de conceptos periódicos: empleados por concepto con cuota, vigencia y último importe (NominaReportesModel::conceptosPeriodicos)
 *   relperiodo = Relaciones de nómina (otros): por concepto, lo pagado a cada empleado en un período de fechas de pago (NominaReportesModel::relacionesPeriodo)
 *   simsueldos = Simulación de cambio de sueldos: nuevo salario diario, por hora e integrado con un aumento (NominaReportesModel::simulacionSueldos)
 *   ctrvenc    = Contratos LFT vencidos (último contrato de cada empleado) / ctremp = Contratos LFT de los empleados (NominaReportesModel::contratosLft)
 *   viaticos   = Viáticos: entregas, comprobaciones y saldo por comprobar (NominaReportesModel::viaticos) / cfdiviat = CFDI cancelados de viáticos (::cfdiViaticos)
 *   pctinteg   = Actualizar porcentajes de integración (vista previa): % nuevo por antigüedad y SDI (NominaReportesModel::porcentajesIntegracion)
 *   idse       = Exportar información para el IDSE: movimientos afiliatorios y archivo DISPMAG (NominaReportesModel::idse)
 *   cfdicancel = CFDI cancelados de pagos de nómina, por fecha de cancelación (NominaReportesModel::cfdiCancelados)
 */
$m = function ($v) { return $v === null || $v === '' ? '' : number_format((float) $v, 2); };
$u = function ($v) { return (float) $v == 0 ? '' : rtrim(rtrim(number_format((float) $v, 2), '0'), '.'); };
$fe = function ($v) { return $v ? date('d/m/Y', strtotime($v)) : ''; };
$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$tipos = array('N' => 'Ordinaria', 'A' => 'Aguinaldo', 'L' => 'Liquidación', 'R' => 'Reparto de utilidades', 'I' => 'Indemnización');
$formas = array('E' => 'Efectivo', 'C' => 'Cheque', 'T' => 'Transferencia');
$titulos = array('idse' => 'Exportar información para el IDSE', 'pctinteg' => 'Actualizar porcentajes de integración (vista previa)', 'viaticos' => 'Viáticos', 'cfdiviat' => 'CFDI cancelados de viáticos', 'ctrvenc' => 'Contratos LFT vencidos', 'ctremp' => 'Contratos LFT de los empleados', 'relperiodo' => 'Relaciones de nómina', 'simsueldos' => 'Simulación de cambio de sueldos', 'moneda' => 'Desglose de moneda', 'pagos' => 'Relación de pagos de nómina', 'relaciones' => 'Relaciones de la nómina',
    'aguinaldo' => 'Determinación de los días de aguinaldo', 'impuestos' => 'Impuestos de nómina', 'subsidio' => 'Subsidio para el empleo', 'auxiliares' => 'Auxiliares de los empleados', 'ahorro' => 'Ahorro de los empleados', 'incidencias' => 'Incidencias', 'ptu' => 'PTU del ejercicio', 'cfdicancel' => 'CFDI cancelados de pagos de nómina', 'ptudet' => 'Determinación del reparto de utilidades', 'vacaciones' => 'Períodos vacacionales', 'riesgos' => 'Declaración anual de riesgos de trabajo', 'isranual' => 'Impuesto anual de los empleados', 'periodicos' => 'Relaciones de conceptos periódicos');
$porPeriodo = isset($periodo);
$o = $opciones; $n = $nomina; $titulo = $titulos[$reporte];
$porDepto = $o['orden'] === 'departamento';
$denoms = NominaReportesModel::$denominaciones;
// Cortes por departamento (orden por departamento) o por banco (relación de pagos por cuenta bancaria)
$clave = $porDepto ? 'departamento' : ($reporte === 'pagos' && $o['orden'] === 'cuenta' ? 'banco' : null);
$etiqCorte = $clave === 'banco' ? 'Banco' : 'Departamento';
$grupos = array();
foreach ($empleados as $e) $grupos[$clave ? (string) $e[$clave] : ''][] = $e;
?><!DOCTYPE html>
<html lang="es"><head><meta charset="utf-8"><title><?php echo $h($titulo . ' ' . $fe($n['pago'])); ?></title>
<style>
    body { font-family: 'Courier New', Consolas, monospace; font-size: 11px; color: #000; margin: 0; background: #808080; }
    .hoja { background: #fff; width: 1000px; margin: 46px auto 20px; padding: 24px 30px; box-shadow: 0 0 8px rgba(0,0,0,.5); }
    .barra { position: fixed; top: 0; left: 0; right: 0; background: #eef1f6; border-bottom: 1px solid #9fb2d1; padding: 5px 10px; font-family: Tahoma, Arial; font-size: 12px; z-index: 5; }
    .barra button { font-family: Tahoma, Arial; font-size: 12px; margin-right: 4px; }
    .enc { display: flex; justify-content: space-between; border-bottom: 2px solid #000; padding-bottom: 4px; margin-bottom: 6px; }
    .enc .emp { font-size: 15px; font-weight: bold; }
    .enc .tit { font-size: 13px; font-weight: bold; }
    table { border-collapse: collapse; width: 100%; }
    td, th { padding: 1px 4px; vertical-align: top; white-space: nowrap; }
    th { text-align: left; border-bottom: 1px solid #000; font-weight: bold; }
    th.n, .n { text-align: right; }
    .tot td { border-top: 1px solid #000; font-weight: bold; }
    .grupo { font-weight: bold; font-size: 12px; background: #eee; padding: 3px 4px; margin-top: 10px; border-top: 1px solid #000; border-bottom: 1px solid #000; }
    .sec { font-weight: bold; font-size: 12px; margin: 16px 0 4px; border-bottom: 2px solid #000; }
    .firma { border-bottom: 1px solid #000; width: 170px; display: inline-block; height: 14px; }
    tr.fila td { padding-top: 5px; padding-bottom: 5px; }
    .salto { page-break-before: always; }
    .nota { font-family: Tahoma, Arial; font-size: 10px; color: #555; margin-top: 10px; }
    table.chica td, table.chica th { font-size: 10px; padding: 1px 3px; }
    @media print {
        body { background: #fff; }
        .barra { display: none; }
        .hoja { width: auto; margin: 0; padding: 0; box-shadow: none; }
        @page { size: letter; margin: 12mm 10mm; }
        thead { display: table-header-group; }
    }
</style></head><body>
<div class="barra">
    <button onclick="window.print()">&#128424; Imprimir</button>
    <button onclick="window.close()">Cerrar</button>
    <span style="margin-left:12px; color:#555;">Vista previa — <?php echo $h($titulo); ?></span>
</div>
<div class="hoja">
    <div class="enc">
        <div><div class="emp"><?php echo $h($empresa); ?></div>
            <div class="tit"><?php echo $h($titulo); ?></div>
            <?php if ($porPeriodo) { ?><div>Período del <?php echo $fe($periodo['del']); ?> al <?php echo $fe($periodo['al']); ?> (<?php echo $reporte === 'incidencias' ? 'fecha de la incidencia' : ($reporte === 'cfdicancel' || $reporte === 'cfdiviat' ? 'fecha de cancelación' : ($reporte === 'viaticos' ? 'fecha del viático' : ($reporte === 'idse' ? 'fecha del movimiento' : 'fecha de pago'))); ?>)</div>
            <?php if ($reporte === 'incidencias' && $o['tipoInc'] !== '' && isset(NominaReportesModel::$tiposIncidencia[$o['tipoInc']])) { ?><div>Tipo de incidencia: <?php echo $h(NominaReportesModel::$tiposIncidencia[$o['tipoInc']]); ?></div><?php } ?>
            <?php } elseif ($reporte === 'riesgos') { ?><div>Período del 01/01/<?php echo (int) $riesgos['anio']; ?> al 31/12/<?php echo (int) $riesgos['anio']; ?><?php echo $riesgos['todas'] ? ' — todas las empresas con el mismo registro patronal' : ' — solo esta empresa'; ?></div>
            <?php } elseif ($reporte === 'isranual') { ?><div>Ejercicio <?php echo (int) $isrAnual['anio']; ?> (pagos del 01/01 al 31/12)<?php echo $isrAnual['soloAplican'] ? ' — solo empleados con cálculo anual' : ''; ?></div>
            <?php } elseif ($reporte === 'periodicos') { ?><div>Empleados <?php echo $periodicos['estatus'] === 'A' ? 'activos' : ($periodicos['estatus'] === 'AI' ? 'activos e inactivos' : 'activos, inactivos y bajas'); ?><?php echo $periodicos['suspendidos'] ? ', incluye suspendidos' : ', sin suspendidos'; ?><?php echo $periodicos['vencidos'] ? ' y vigencias terminadas' : ''; ?> — al <?php echo date('d/m/Y'); ?></div>
            <?php } elseif ($reporte === 'simsueldos') { $SI = $simulacion; ?><div>Empleados <?php echo $SI['estatus'] === 'AI' ? 'activos e inactivos' : 'activos'; ?> — aumento: <b><?php echo $SI['tipo'] === 'P' ? number_format($SI['valor'], 2) . ' %' : ($SI['tipo'] === 'I' ? '$' . number_format($SI['valor'], 2) . ' diarios' : 'llevar al salario mínimo'); ?></b><?php echo $SI['minimo'] > 0 ? ' — salario mínimo garantizado $' . number_format($SI['minimo'], 2) : ''; ?><?php echo $SI['tope'] > 0 ? ' — solo a quien gana hasta $' . number_format($SI['tope'], 2) : ''; ?><?php echo array('c' => '', 'p' => ' — redondeo al peso', 's' => ' — redondeo al peso superior')[$SI['redondeo']]; ?></div>
            <?php } elseif ($reporte === 'vacaciones') { ?><div>Al <?php echo $fe($vacaciones['corte']); ?> — <?php echo $vacaciones['periodos'] > 0 ? ($vacaciones['periodos'] == 1 ? 'el último período' : 'los ' . (int) $vacaciones['periodos'] . ' últimos períodos') : 'todos los períodos'; ?></div>
            <?php } elseif ($reporte === 'pctinteg') { ?><div>Al <?php echo $fe($intOpc['corte']); ?> — empleados <?php echo $intOpc['estatus'] === 'AI' ? 'activos e inactivos' : 'activos'; ?><?php echo $intOpc['soloCambios'] ? ', solo los que cambian' : ''; ?></div>
            <?php } elseif ($reporte === 'ctrvenc' || $reporte === 'ctremp') { $CL = $contratosLft; ?><div><?php echo $CL['vencidos'] ? 'Vencidos al ' . $fe($CL['corte']) . ($CL['dias'] ? ' y los que vencen en los próximos ' . (int) $CL['dias'] . ' días' : '') : 'Estado al ' . $fe($CL['corte']); ?> — empleados <?php echo $CL['estatus'] === 'A' ? 'activos' : ($CL['estatus'] === 'AI' ? 'activos e inactivos' : 'activos, inactivos y bajas'); ?></div>
            <?php } elseif ($reporte === 'ptu') { ?><div>Ejercicio de pago <?php echo (int) $ejercicio; ?> (nóminas de reparto de utilidades)</div>
            <?php } else { ?><div>Nómina <?php echo $h(isset($tipos[$n['tipo']]) ? $tipos[$n['tipo']] : $n['tipo']); ?> <?php echo $h($n['frecuencia']); ?>
                <?php if ($n['del']) { ?>del <?php echo $fe($n['del']); ?> al <?php echo $fe($n['al']); ?><?php } ?></div><?php } ?>
            <?php if ($grupoTexto) { ?><div><?php echo $h($grupoTexto); ?></div><?php } ?></div>
        <div style="text-align:right"><?php if (!$porPeriodo && !in_array($reporte, array('ptu', 'vacaciones', 'riesgos', 'isranual', 'periodicos', 'simsueldos', 'ctrvenc', 'ctremp', 'pctinteg'), true)) { ?>Fecha de pago: <b><?php echo $fe($n['pago']); ?></b><br><?php } ?>Impreso: <?php echo date('d/m/Y H:i'); ?></div>
    </div>

<?php /* =================== DESGLOSE DE MONEDA =================== */ if ($reporte === 'moneda') {
    // Solo pagos en efectivo con algo que desglosar
    $sum = function ($lista) use ($denoms) {
        $t = array('n' => 0, 'importe' => 0, 'resto' => 0, 'd' => array_fill_keys(array_map('strval', $denoms), 0));
        foreach ($lista as $e) { if (empty($e['moneda'])) continue; $t['n']++; $t['resto'] += $e['monedaResto'];
            foreach ($e['moneda'] as $dn => $c) { $t['d'][(string) $dn] += $c; $t['importe'] += $c * (float) $dn; } }
        return $t;
    };
    $usadas = array();   // columnas: solo las denominaciones que se usan
    foreach ($empleados as $e) if (!empty($e['moneda'])) foreach ($e['moneda'] as $dn => $c) $usadas[(string) $dn] = true;
    $cols = array_values(array_filter(array_map('strval', $denoms), function ($dn) use ($usadas) { return isset($usadas[$dn]); }));
    $totalGral = $sum($empleados);
    if (!$totalGral['n']) { ?><div>No hay pagos en efectivo en esta nómina<?php echo $grupoTexto ? ' para ' . $h($grupoTexto) : ''; ?>.</div><?php }
    else {
        $cabeza = '<thead><tr><th style="width:70px">Número</th><th>Nombre</th>';
        foreach ($cols as $dn) $cabeza .= '<th class="n">$' . $h((float) $dn >= 1 ? number_format((float) $dn) : number_format((float) $dn, 2)) . '</th>';
        $cabeza .= '<th class="n">Importe</th></tr></thead>';
        $filaTot = function ($txt, $t) use ($cols, $m) {
            $r = '<tr class="tot"><td></td><td>' . $txt . ' (' . $t['n'] . ' empleados)</td>';
            foreach ($cols as $dn) $r .= '<td class="n">' . ($t['d'][$dn] ?: '') . '</td>';
            return $r . '<td class="n">' . $m($t['importe']) . '</td></tr>';
        };
        if (!$o['soloTotales']) { $primero = true;
            foreach ($grupos as $g => $lista) { $t = $sum($lista); if (!$t['n']) continue; ?>
    <?php if ($clave) { ?><div class="grupo<?php echo !$primero && $o['paginaNueva'] ? ' salto' : ''; ?>"><?php echo $etiqCorte . ': ' . $h($g ?: 'Sin ' . strtolower($etiqCorte)); ?></div><?php } ?>
    <table><?php echo $cabeza; ?>
        <?php foreach ($lista as $e) { if (empty($e['moneda'])) continue; ?>
        <tr><td><?php echo $h($e['numero']); ?></td><td><?php echo $h($e['nombre']); ?></td>
            <?php foreach ($cols as $dn) { ?><td class="n"><?php echo isset($e['moneda'][$dn]) ? (int) $e['moneda'][$dn] : ''; ?></td><?php } ?>
            <td class="n"><?php echo $m($e['neto'] - $e['monedaResto']); ?></td></tr>
        <?php } ?>
        <?php if ($clave) echo $filaTot('Total ' . $h($g ?: 'sin ' . strtolower($etiqCorte)), $t); ?>
    </table>
    <?php $primero = false; } } ?>
    <div class="sec<?php echo !$o['soloTotales'] && $o['paginaNueva'] ? ' salto' : ''; ?>">Resumen del desglose</div>
    <table style="width:auto">
        <tr><th>Denominación</th><th class="n">Piezas</th><th class="n">Importe</th></tr>
        <?php foreach ($totalGral['d'] as $dn => $c) { if (!$c) continue; ?>
        <tr><td>$ <?php echo $m($dn); ?></td><td class="n"><?php echo (int) $c; ?></td><td class="n"><?php echo $m($c * (float) $dn); ?></td></tr>
        <?php } ?>
        <tr class="tot"><td><?php echo (int) $totalGral['n']; ?> empleados</td><td></td><td class="n"><?php echo $m($totalGral['importe']); ?></td></tr>
    </table>
    <?php if ($totalGral['resto'] > 0.004) { ?><div class="nota">Centavos que no alcanzan a la moneda de $0.50 (no desglosados): <?php echo $m($totalGral['resto']); ?>.</div><?php } ?>
    <div class="nota">Solo los empleados que cobran en efectivo. Las percepciones en especie no se incluyen.</div>
<?php } }

/* =================== RELACIÓN DE PAGOS DE NÓMINA =================== */ if ($reporte === 'pagos') {
    $porCuenta = $o['orden'] === 'cuenta';
    $gral = array('n' => 0, 'neto' => 0, 'f' => array());
    if (!$empleados) { ?><div>No hay pagos<?php echo $porCuenta ? ' con cheque o transferencia' : ''; ?> en esta nómina.</div><?php }
    $primero = true;
    foreach ($grupos as $g => $lista) {
        $t = array('n' => 0, 'neto' => 0);
        if (!$o['soloTotales']) { ?>
    <?php if ($clave) { ?><div class="grupo<?php echo !$primero && $o['paginaNueva'] ? ' salto' : ''; ?>"><?php echo $etiqCorte . ': ' . $h($g ?: 'Sin ' . strtolower($etiqCorte)); ?></div><?php } ?>
    <table>
        <thead><tr><th style="width:70px">Número</th><th>Nombre</th><th>RFC</th><th>Forma de pago</th><th>Banco</th><th>Cuenta / cheque</th><th class="n">Neto</th><th style="width:180px">Firma</th></tr></thead>
        <?php }
        foreach ($lista as $e) {
            $t['n']++; $t['neto'] += $e['neto'];
            $f = $e['formaPago']; if (!isset($gral['f'][$f])) $gral['f'][$f] = array('n' => 0, 'neto' => 0);
            $gral['f'][$f]['n']++; $gral['f'][$f]['neto'] += $e['neto'];
            if ($o['soloTotales']) continue; ?>
        <tr class="fila"><td><?php echo $h($e['numero']); ?></td><td><?php echo $h($e['nombre']); ?></td><td><?php echo $h($e['rfc']); ?></td>
            <td><?php echo $h(isset($formas[$f]) ? $formas[$f] : $f); ?></td>
            <td><?php echo $f === 'E' ? '' : $h($e['banco']); ?></td>
            <td><?php echo $f === 'C' ? $h($e['cheque'] ? 'Cheque ' . $e['cheque'] : '') : ($f === 'T' ? $h($e['cuenta']) : ''); ?></td>
            <td class="n"><b><?php echo $m($e['neto']); ?></b></td><td><span class="firma"></span></td></tr>
        <?php }
        $gral['n'] += $t['n']; $gral['neto'] += $t['neto'];
        if (!$o['soloTotales']) { ?>
        <?php if ($clave) { ?><tr class="tot"><td></td><td colspan="5">Total <?php echo $h($g ?: 'sin ' . strtolower($etiqCorte)); ?> (<?php echo $t['n']; ?> empleados)</td><td class="n"><?php echo $m($t['neto']); ?></td><td></td></tr><?php } ?>
    </table>
        <?php }
        $primero = false;
    } ?>
    <div class="sec<?php echo !$o['soloTotales'] && $o['paginaNueva'] ? ' salto' : ''; ?>">Totales de la relación</div>
    <table style="width:auto">
        <tr><th>Forma de pago</th><th class="n">Empleados</th><th class="n">Neto</th></tr>
        <?php foreach (array('E', 'C', 'T') as $f) { if (!isset($gral['f'][$f])) continue; ?>
        <tr><td><?php echo $formas[$f]; ?></td><td class="n"><?php echo (int) $gral['f'][$f]['n']; ?></td><td class="n"><?php echo $m($gral['f'][$f]['neto']); ?></td></tr>
        <?php } ?>
        <tr class="tot"><td>Total</td><td class="n"><?php echo (int) $gral['n']; ?></td><td class="n"><?php echo $m($gral['neto']); ?></td></tr>
    </table>
<?php }

/* =================== RELACIONES DE LA NÓMINA (y de un período: relperiodo) =================== */ if ($reporte === 'relaciones' || $reporte === 'relperiodo') {
    // Por concepto: los empleados que lo tienen en esta nómina
    $porConcepto = array();
    foreach ($conceptos as $c) {
        $k = $c['naturaleza'] . '|' . $c['clave'];
        if ($o['concepto'] !== '' && $o['concepto'] !== $k) continue;
        $porConcepto[$k] = array('c' => $c, 'filas' => array());
    }
    foreach ($empleados as $e) foreach (array('P' => 'detPercepciones', 'R' => 'detDeducciones') as $nat => $campo) foreach ($e[$campo] as $x) {
        $k = $nat . '|' . $x['clave'];
        if (!isset($porConcepto[$k])) continue;
        $porConcepto[$k]['filas'][] = array('e' => $e, 'x' => $x);
    }
    if (!$porConcepto) { ?><div>Ningún empleado tiene <?php echo $o['concepto'] !== '' ? 'ese concepto' : 'conceptos'; ?> <?php echo $reporte === 'relperiodo' ? 'en el período' : 'en esta nómina'; ?>.</div><?php }
    $primero = true; $totNat = array('P' => 0, 'R' => 0);
    foreach ($porConcepto as $k => $pc) { $c = $pc['c']; $exento = $c['naturaleza'] === 'P' && abs($c['exento']) >= 0.005; ?>
    <div class="grupo<?php echo !$primero && $o['paginaNueva'] ? ' salto' : ''; ?>"><?php echo $h($c['clave'] . ' ' . $c['concepto']); ?> — <?php echo $c['naturaleza'] === 'P' ? 'Percepción' : 'Deducción'; ?></div>
    <table>
        <?php if (!$o['soloTotales']) { ?>
        <thead><tr><th style="width:70px">Número</th><th>Nombre</th><th>Departamento</th><th class="n">Unidades</th>
            <?php if ($exento) { ?><th class="n">Gravable</th><th class="n">Exento</th><?php } ?><th class="n">Importe</th></tr></thead>
        <?php
            $filas = $pc['filas'];
            if ($porDepto) usort($filas, function ($a, $b) { $c = strcmp((string) $a['e']['departamento'], (string) $b['e']['departamento']); return $c ?: strnatcmp($a['e']['numero'], $b['e']['numero']); });
            foreach ($filas as $f) { ?>
        <tr><td><?php echo $h($f['e']['numero']); ?></td><td><?php echo $h($f['e']['nombre']); ?></td><td><?php echo $h($f['e']['departamento']); ?></td>
            <td class="n"><?php echo $u($f['x']['unidades']); ?></td>
            <?php if ($exento) { ?><td class="n"><?php echo $m($f['x']['gravable']); ?></td><td class="n"><?php echo $m($f['x']['exento']); ?></td><?php } ?>
            <td class="n"><?php echo $m($f['x']['importe']); ?></td></tr>
        <?php } } ?>
        <tr class="tot"><td></td><td colspan="2">Total del concepto (<?php echo (int) $c['empleados']; ?> empleados)</td><td class="n"><?php echo $u($c['unidades']); ?></td>
            <?php if ($exento) { ?><td class="n"><?php echo $m($c['gravable']); ?></td><td class="n"><?php echo $m($c['exento']); ?></td><?php } ?>
            <td class="n"><?php echo $m($c['importe']); ?></td></tr>
    </table>
    <?php $totNat[$c['naturaleza']] += $c['importe']; $primero = false; }
    if ($o['concepto'] === '' && $porConcepto) { ?>
    <div class="sec">Totales</div>
    <table style="width:auto">
        <tr><td>Total de percepciones</td><td class="n"><?php echo $m($totNat['P']); ?></td></tr>
        <tr><td>Total de deducciones</td><td class="n"><?php echo $m($totNat['R']); ?></td></tr>
        <tr class="tot"><td>Neto</td><td class="n"><?php echo $m($totNat['P'] - $totNat['R']); ?></td></tr>
    </table>
    <?php }
}

/* =================== DETERMINACIÓN DE LOS DÍAS DE AGUINALDO =================== */ if ($reporte === 'aguinaldo') {
    $ag = $aguinaldo; $T = $ag['totales'];
    if ($n['tipo'] !== 'A') { ?><div class="nota" style="color:#a00">La nómina seleccionada no es de aguinaldo.</div><?php }
    $cab = '<thead><tr><th style="width:60px">Número</th><th>Nombre</th><th>Ingreso</th><th class="n">Antig.</th><th>Computa desde</th>'
         . '<th class="n">Días del período</th><th class="n">No computables</th><th class="n">Días por año</th><th class="n">Días a pagar</th>'
         . '<th class="n">Sal. aguinaldo</th><th class="n">Aguinaldo</th><th class="n">Exento</th><th class="n">Gravable</th><th class="n">ISR</th><th class="n">Neto</th></tr></thead>';
    $sumG = function ($lista) { $t = array('n' => 0, 'dias' => 0, 'importe' => 0, 'exento' => 0, 'gravable' => 0, 'isr' => 0, 'neto' => 0);
        foreach ($lista as $e) { $a = $e['aguinaldo']; $t['n']++; $t['dias'] += $a['dias']; $t['importe'] += $a['importe']; $t['exento'] += $a['exento'];
            $t['gravable'] += $a['gravable']; $t['isr'] += $a['isr']; $t['neto'] += $e['neto']; } return $t; };
    $filaT = function ($txt, $t) use ($m) {
        return '<tr class="tot"><td></td><td colspan="7">' . $txt . ' (' . $t['n'] . ' empleados)</td><td class="n">' . number_format($t['dias'], 2) . '</td><td></td>'
            . '<td class="n">' . $m($t['importe']) . '</td><td class="n">' . $m($t['exento']) . '</td><td class="n">' . $m($t['gravable']) . '</td>'
            . '<td class="n">' . $m($t['isr']) . '</td><td class="n">' . $m($t['neto']) . '</td></tr>';
    };
    if (!$o['soloTotales']) { $primero = true;
        foreach ($grupos as $g => $lista) { ?>
    <?php if ($clave) { ?><div class="grupo<?php echo !$primero && $o['paginaNueva'] ? ' salto' : ''; ?>"><?php echo $etiqCorte . ': ' . $h($g ?: 'Sin ' . strtolower($etiqCorte)); ?></div><?php } ?>
    <table class="chica"><?php echo $cab; ?>
        <?php foreach ($lista as $e) { $a = $e['aguinaldo']; ?>
        <tr><td><?php echo $h($e['numero']); ?></td><td><?php echo $h($e['nombre']); ?></td><td><?php echo $fe($e['ingreso']); ?></td>
            <td class="n"><?php echo (int) $a['antiguedad']; ?></td><td><?php echo $fe($a['inicio']); ?></td><td class="n"><?php echo (int) $a['periodo']; ?></td>
            <td class="n"><?php echo $a['noComputables'] === null ? '' : number_format($a['noComputables'], 2); ?></td>
            <td class="n"><?php echo $a['diasAnuales'] === null ? '' : $u($a['diasAnuales']); ?></td><td class="n"><b><?php echo number_format($a['dias'], 2); ?></b></td>
            <td class="n"><?php echo $m($a['dias'] > 0 ? $a['importe'] / $a['dias'] : $e['sd']); ?></td><td class="n"><?php echo $m($a['importe']); ?></td><td class="n"><?php echo $m($a['exento']); ?></td>
            <td class="n"><?php echo $m($a['gravable']); ?></td><td class="n"><?php echo $m($a['isr']); ?></td><td class="n"><?php echo $m($e['neto']); ?></td></tr>
        <?php } ?>
        <?php if ($clave) echo $filaT('Total ' . $h($g ?: 'sin ' . strtolower($etiqCorte)), $sumG($lista)); ?>
    </table>
    <?php $primero = false; } } ?>
    <div class="sec<?php echo !$o['soloTotales'] && $o['paginaNueva'] ? ' salto' : ''; ?>">Totales del aguinaldo <?php echo (int) $ag['anio']; ?></div>
    <table style="width:auto">
        <tr><td>Empleados</td><td class="n"><b><?php echo (int) $T['empleados']; ?></b></td></tr>
        <tr><td>Días de aguinaldo pagados</td><td class="n"><?php echo number_format($T['dias'], 2); ?></td></tr>
        <tr><td>Aguinaldo</td><td class="n"><?php echo $m($T['importe']); ?></td></tr>
        <tr><td>&nbsp;&nbsp;Exento</td><td class="n"><?php echo $m($T['exento']); ?></td></tr>
        <tr><td>&nbsp;&nbsp;Gravable</td><td class="n"><?php echo $m($T['gravable']); ?></td></tr>
        <tr><td>ISR retenido</td><td class="n"><?php echo $m($T['isr']); ?></td></tr>
        <tr class="tot"><td>Neto a pagar</td><td class="n"><?php echo $m($T['neto']); ?></td></tr>
    </table>
    <div class="nota">Días a pagar = días por año (tabla de antigüedades del empleado) × (días del período − no computables) ÷ 365. El período va del 1 de enero
        (o de la fecha de ingreso) al 31 de diciembre; los días a pagar y los importes son los que calculó Microsip y los no computables (faltas e
        incapacidades que descuentan) se deducen de ellos.</div>
<?php } ?>
<?php
/* =================== IMPUESTOS DE NÓMINA / SUBSIDIO PARA EL EMPLEO =================== */ if ($reporte === 'impuestos' || $reporte === 'subsidio') {
    $T = $totales; $esSub = $reporte === 'subsidio';
    $cols = $esSub
        ? array('gravable' => 'Percepciones gravables', 'isr' => 'ISR retenido', 'subeAplicado' => 'SUBEM aplicado', 'subeEntregado' => 'SUBEM entregado')
        : array('gravable' => 'Percepciones gravables', 'isr' => 'ISR retenido', 'subeEntregado' => 'SUBEM entregado', 'baseEstatal' => 'Base impuesto estatal', 'estatal' => 'Impuesto estatal');
    $cab = '<thead><tr><th style="width:60px">Número</th><th>Nombre</th><th>RFC</th><th class="n">Pagos</th>';
    foreach ($cols as $t) $cab .= '<th class="n">' . $t . '</th>';
    $cab .= '</tr></thead>';
    $sumG = function ($lista) use ($cols) { $t = array('n' => 0, 'pagos' => 0); foreach ($cols as $k => $x) $t[$k] = 0;
        foreach ($lista as $e) { $t['n']++; $t['pagos'] += $e['pagos']; foreach ($cols as $k => $x) $t[$k] += $e[$k]; } return $t; };
    $filaT = function ($txt, $t) use ($cols, $m) {
        $r = '<tr class="tot"><td></td><td colspan="2">' . $txt . ' (' . $t['n'] . ' empleados)</td><td class="n">' . (int) $t['pagos'] . '</td>';
        foreach ($cols as $k => $x) $r .= '<td class="n">' . $m($t[$k]) . '</td>';
        return $r . '</tr>';
    };
    if (!$empleados) { ?><div class="nota" style="color:#a00">No hay pagos<?php echo $esSub ? ' con subsidio para el empleo' : ''; ?> en el período.</div><?php }
    elseif (!$o['soloTotales']) { $primero = true;
        foreach ($grupos as $g => $lista) { ?>
    <?php if ($clave) { ?><div class="grupo<?php echo !$primero && $o['paginaNueva'] ? ' salto' : ''; ?>"><?php echo $etiqCorte . ': ' . $h($g ?: 'Sin ' . strtolower($etiqCorte)); ?></div><?php } ?>
    <table class="chica"><?php echo $cab; ?>
        <?php foreach ($lista as $e) { ?>
        <tr><td><?php echo $h($e['numero']); ?></td><td><?php echo $h($e['nombre']); ?></td><td><?php echo $h($e['rfc']); ?></td><td class="n"><?php echo (int) $e['pagos']; ?></td>
            <?php foreach ($cols as $k => $x) { ?><td class="n"><?php echo $m($e[$k]); ?></td><?php } ?></tr>
        <?php } ?>
        <?php if ($clave) echo $filaT('Total ' . $h($g ?: 'sin ' . strtolower($etiqCorte)), $sumG($lista)); ?>
        <?php if (!$clave) echo $filaT('Total', $sumG($lista)); ?>
    </table>
    <?php $primero = false; } } ?>
    <div class="sec<?php echo !$o['soloTotales'] && $o['paginaNueva'] ? ' salto' : ''; ?>">Totales del período</div>
    <table style="width:auto">
        <tr><td>Empleados</td><td class="n"><b><?php echo count($empleados); ?></b></td></tr>
        <?php if ($esSub) { $sa = 0; $se = 0; foreach ($empleados as $e) { $sa += $e['subeAplicado']; $se += $e['subeEntregado']; } ?>
        <tr><td>Subsidio para el empleo aplicado</td><td class="n"><?php echo $m($sa); ?></td></tr>
        <tr class="tot"><td>Subsidio para el empleo entregado</td><td class="n"><?php echo $m($se); ?></td></tr>
        <?php } else { ?>
        <tr><td>Percepciones</td><td class="n"><?php echo $m($T['percepciones']); ?></td></tr>
        <tr><td>&nbsp;&nbsp;Gravables</td><td class="n"><?php echo $m($T['gravable']); ?></td></tr>
        <tr><td>ISR retenido</td><td class="n"><?php echo $m($T['isr']); ?></td></tr>
        <tr><td>Subsidio para el empleo entregado</td><td class="n"><?php echo $m($T['subeEntregado']); ?></td></tr>
        <tr><td>(Subsidio para el empleo aplicado)</td><td class="n"><?php echo $m($T['subeAplicado']); ?></td></tr>
        <tr class="tot"><td>ISR a enterar (retenido − SUBEM entregado)</td><td class="n"><?php echo $m($T['isr'] - $T['subeEntregado']); ?></td></tr>
        <?php } ?>
    </table>
    <?php if (!$esSub) { ?>
    <div class="sec">Impuesto estatal sobre nóminas por registro patronal</div>
    <table style="width:auto">
        <thead><tr><th>Registro patronal</th><th class="n">Empleados</th><th class="n">Base</th><th class="n">Tasa</th><th class="n">Impuesto</th></tr></thead>
        <?php foreach ($porRegistro as $r) { ?>
        <tr><td><?php echo $h($r['registro'] ?: 'Sin registro'); ?></td><td class="n"><?php echo (int) $r['empleados']; ?></td><td class="n"><?php echo $m($r['base']); ?></td>
            <td class="n"><?php echo rtrim(rtrim(number_format($r['pct'], 4), '0'), '.'); ?>%</td><td class="n"><?php echo $m($r['impuesto']); ?></td></tr>
        <?php } ?>
        <tr class="tot"><td>Total</td><td></td><td class="n"><?php echo $m($T['baseEstatal']); ?></td><td></td><td class="n"><?php echo $m($T['estatal']); ?></td></tr>
    </table>
    <?php } ?>
    <div class="nota">Pagos con fecha de pago dentro del período, de todas las nóminas calculadas en Microsip<?php echo $noAplicados ? ' (' . (int) $noAplicados . ' pagos de nóminas que aún no están aplicadas)' : ''; ?>.
        No entran los empleados marcados para no aplicarles impuestos.
        <?php if (!$esSub) { ?>La base del impuesto estatal son las percepciones de los conceptos que integran el impuesto estatal; el impuesto se calcula por
        registro patronal con la tasa de su tipo de ISN (o la de las preferencias de la empresa); en el renglón de cada empleado es solo informativo.<?php } ?></div>
<?php } ?>
<?php
/* =================== AUXILIARES DE LOS EMPLEADOS =================== */ if ($reporte === 'auxiliares') {
    $T = $totales; $primero = true; $deptoAnt = null;
    $per = function ($mv) use ($fe) { return $mv['del'] ? $fe($mv['del']) . ' – ' . $fe($mv['al']) : ''; };
    if (!$empleados) { ?><div class="nota" style="color:#a00">No hay pagos<?php echo $o['concepto'] !== '' ? ' con ese concepto' : ''; ?> en el período.</div><?php }
    foreach ($empleados as $e) {
        if ($porDepto && $e['departamento'] !== $deptoAnt) { ?>
    <div class="grupo<?php echo !$primero && $o['paginaNueva'] ? ' salto' : ''; ?>">Departamento: <?php echo $h($e['departamento'] ?: 'Sin departamento'); ?></div>
        <?php $deptoAnt = $e['departamento']; } ?>
    <div class="sec<?php echo !$primero && $o['paginaNueva'] && !$porDepto ? ' salto' : ''; ?>" style="margin-top:10px"><?php echo $h($e['numero'] . '  ' . $e['nombre']); ?>
        <span style="font-weight:normal">&nbsp; RFC <?php echo $h($e['rfc']); ?><?php echo !$porDepto && $e['departamento'] ? ' &nbsp; ' . $h($e['departamento']) : ''; ?> &nbsp; (<?php echo (int) $e['pagos']; ?> pagos)</span></div>
    <table class="chica">
        <thead><tr><th style="width:300px">Concepto</th><?php if (!$o['soloTotales']) { ?><th>Fecha de pago</th><th>Nómina</th><th>Período</th><?php } ?><th class="n">Unidades</th><th class="n">Importe</th></tr></thead>
        <?php foreach ($e['conceptos'] as $c) { $nomC = $c['clave'] . ' ' . $c['concepto'] . ($c['naturaleza'] === 'P' ? '' : ' (ded.)');
            if ($o['soloTotales']) { ?>
        <tr><td><?php echo $h($nomC); ?></td><td class="n"><?php echo $u($c['unidades']); ?></td><td class="n"><?php echo $m($c['importe']); ?></td></tr>
            <?php continue; }
            $i = 0; foreach ($c['movimientos'] as $mv) { ?>
        <tr><td><?php echo $i++ ? '' : $h($nomC); ?></td><td><?php echo $fe($mv['fecha']); ?></td><td><?php echo $h(isset($tipos[$mv['tipo']]) ? $tipos[$mv['tipo']] : $mv['tipo']); ?></td>
            <td><?php echo $per($mv); ?></td><td class="n"><?php echo $u($mv['unidades']); ?></td><td class="n"><?php echo $m($mv['importe']); ?></td></tr>
            <?php } if (count($c['movimientos']) > 1) { ?>
        <tr><td></td><td colspan="3" style="font-style:italic">Total del concepto</td><td class="n" style="border-top:1px solid #999"><?php echo $u($c['unidades']); ?></td><td class="n" style="border-top:1px solid #999"><?php echo $m($c['importe']); ?></td></tr>
        <?php } } $cs = $o['soloTotales'] ? 1 : 4; ?>
        <tr class="tot"><td colspan="<?php echo $cs; ?>">Percepciones <?php echo $m($e['percepciones']); ?> &nbsp; − &nbsp; Deducciones <?php echo $m($e['deducciones']); ?></td>
            <td class="n">Neto</td><td class="n"><?php echo $m($e['neto']); ?></td></tr>
    </table>
    <?php $primero = false; }
    if ($empleados) { ?>
    <div class="sec<?php echo $o['paginaNueva'] ? ' salto' : ''; ?>">Totales del período por concepto</div>
    <table class="chica" style="width:auto">
        <thead><tr><th>Concepto</th><th class="n">Empleados</th><th class="n">Unidades</th><th class="n">Importe</th></tr></thead>
        <?php foreach (array('P' => 'Percepciones', 'R' => 'Deducciones') as $nat => $tn) { $hay = false;
            foreach ($conceptos as $c) { if ($c['naturaleza'] !== $nat) continue; $hay = true; ?>
        <tr><td><?php echo $h($c['clave'] . ' ' . $c['concepto']); ?></td><td class="n"><?php echo (int) $c['empleados']; ?></td><td class="n"><?php echo $u($c['unidades']); ?></td><td class="n"><?php echo $m($c['importe']); ?></td></tr>
            <?php } if ($hay) { ?>
        <tr class="tot"><td colspan="3">Total <?php echo strtolower($tn); ?></td><td class="n"><?php echo $m($T[$nat === 'P' ? 'percepciones' : 'deducciones']); ?></td></tr>
        <?php } } ?>
        <tr class="tot"><td colspan="3">Neto (<?php echo (int) $T['empleados']; ?> empleados, <?php echo (int) $T['pagos']; ?> pagos)</td><td class="n"><?php echo $m($T['neto']); ?></td></tr>
    </table>
    <?php } ?>
    <div class="nota">Pagos con fecha de pago dentro del período, de todas las nóminas calculadas en Microsip (ordinarias, aguinaldo, liquidaciones, PTU…).</div>
<?php } ?>
<?php
/* =================== AHORRO DE LOS EMPLEADOS =================== */ if ($reporte === 'ahorro') {
    $T = $totales;
    $colsA = array('anterior' => 'Saldo anterior', 'empleado' => 'Aport. empleado', 'empresa' => 'Aport. empresa', 'retiros' => 'Retiros', 'saldo' => 'Saldo');
    $cabA = '<thead><tr><th style="width:60px">Número</th><th>Nombre</th><th>Concepto de ahorro</th>';
    foreach ($colsA as $t) $cabA .= '<th class="n">' . $t . '</th>';
    $cabA .= '</tr></thead>';
    $sumA = function ($lista) use ($colsA) { $t = array('n' => 0); foreach ($colsA as $k => $x) $t[$k] = 0;
        foreach ($lista as $e) { $t['n']++; foreach ($colsA as $k => $x) $t[$k] += $e[$k]; } return $t; };
    $filaA = function ($txt, $t) use ($colsA, $m) {
        $r = '<tr class="tot"><td></td><td colspan="2">' . $txt . ' (' . $t['n'] . ' empleados)</td>';
        foreach ($colsA as $k => $x) $r .= '<td class="n">' . $m($t[$k]) . '</td>';
        return $r . '</tr>';
    };
    if (!$empleados) { ?><div class="nota" style="color:#a00">Ningún empleado tiene ahorro<?php echo $o['concepto'] !== '' ? ' en ese concepto' : ''; ?> con saldo o movimientos en el período.</div><?php }
    elseif (!$o['soloTotales']) { $primero = true;
        foreach ($grupos as $g => $lista) { ?>
    <?php if ($clave) { ?><div class="grupo<?php echo !$primero && $o['paginaNueva'] ? ' salto' : ''; ?>"><?php echo $etiqCorte . ': ' . $h($g ?: 'Sin ' . strtolower($etiqCorte)); ?></div><?php } ?>
    <table class="chica"><?php echo $cabA; ?>
        <?php foreach ($lista as $e) { $i = 0; foreach ($e['cuentas'] as $c) { ?>
        <tr><td><?php echo $i ? '' : $h($e['numero']); ?></td><td><?php echo $i ? '' : $h($e['nombre']) . ($e['estatus'] === 'B' ? ' <i>(baja)</i>' : ''); ?></td>
            <td><?php echo $h($c['clave'] . ' ' . $c['concepto']); ?></td>
            <?php foreach ($colsA as $k => $x) { ?><td class="n"<?php echo $k === 'saldo' && $c[$k] < 0 ? ' style="color:#a00"' : ''; ?>><?php echo $m($c[$k]); ?></td><?php } ?></tr>
        <?php $i++; } if (count($e['cuentas']) > 1) { ?>
        <tr><td></td><td colspan="2" style="font-style:italic">Total del empleado</td><?php foreach ($colsA as $k => $x) { ?><td class="n" style="border-top:1px solid #999"><?php echo $m($e[$k]); ?></td><?php } ?></tr>
        <?php } } ?>
        <?php echo $filaA($clave ? 'Total ' . $h($g ?: 'sin ' . strtolower($etiqCorte)) : 'Total', $sumA($lista)); ?>
    </table>
    <?php $primero = false; } }
    if ($empleados) { ?>
    <div class="sec<?php echo !$o['soloTotales'] && $o['paginaNueva'] ? ' salto' : ''; ?>">Totales por concepto de ahorro</div>
    <table class="chica" style="width:auto">
        <thead><tr><th>Concepto</th><th class="n">Empleados</th><?php foreach ($colsA as $t) { ?><th class="n"><?php echo $t; ?></th><?php } ?></tr></thead>
        <?php foreach ($conceptos as $c) { ?>
        <tr><td><?php echo $h($c['clave'] . ' ' . $c['concepto']); ?></td><td class="n"><?php echo (int) $c['empleados']; ?></td>
            <?php foreach ($colsA as $k => $x) { ?><td class="n"><?php echo $m($c[$k]); ?></td><?php } ?></tr>
        <?php } ?>
        <tr class="tot"><td>Total</td><td class="n"><?php echo (int) $T['empleados']; ?></td><?php foreach ($colsA as $k => $x) { ?><td class="n"><?php echo $m($T[$k]); ?></td><?php } ?></tr>
    </table>
    <?php } ?>
    <div class="nota">Conceptos de ahorro de Microsip. Aportaciones de los pagos aplicados con fecha de pago hasta el final del período (empleado = la deducción,
        empresa = la aportación de la empresa en el mismo concepto); retiros = liquidaciones y retiros del ahorro; el saldo anterior incluye los saldos iniciales capturados.
        Salen los empleados con movimientos en el período o con saldo distinto de cero. Un saldo negativo indica retiros sin las aportaciones registradas en esta base.</div>
<?php } ?>
<?php
/* =================== INCIDENCIAS =================== */ if ($reporte === 'incidencias') {
    $varios = !empty($varios);
    $cabI = '<thead><tr><th style="width:62px">Fecha</th><th style="width:55px">Número</th><th>Nombre</th><th>Tipo de incidencia</th>'
        . ($varios ? '<th>Reg. patronal</th>' : '') . '<th class="n">Sueldo diario</th><th class="n">Salario integrado</th><th class="n">Variable diario</th>'
        . '<th>Tipo salario</th><th>Causa de baja / nuevo registro</th><th>Usuario</th></tr></thead>';
    $filaI = function ($e) use ($h, $m, $fe, $varios) {
        $extra = $e['tipo'] === 'B' ? $e['causa'] . ($e['defuncion'] ? ' (' . $fe($e['defuncion']) . ')' : '') : ($e['tipo'] === 'P' ? 'Nuevo: ' . $e['nuevoRegistro'] : '');
        return '<tr><td>' . $fe($e['fecha']) . '</td><td>' . $h($e['numero']) . '</td><td>' . $h($e['nombre']) . ($e['estatus'] === 'B' ? ' <i>(baja)</i>' : '') . '</td>'
            . '<td' . ($e['tipo'] === 'B' ? ' style="color:#a00"' : '') . '>' . $h($e['tipoNombre']) . '</td>' . ($varios ? '<td>' . $h($e['registro']) . '</td>' : '')
            . '<td class="n">' . $m($e['sd']) . '</td><td class="n">' . $m($e['sdi']) . '</td><td class="n">' . ($e['variable'] ? $m($e['variable']) : '') . '</td>'
            . '<td>' . $h($e['tipoSalario']) . '</td><td>' . $h($extra) . '</td><td>' . $h($e['usuario']) . '</td></tr>';
    };
    $cuenta = function ($lista) { $t = array(); foreach ($lista as $e) $t[$e['tipoNombre']] = (isset($t[$e['tipoNombre']]) ? $t[$e['tipoNombre']] : 0) + 1;
        $r = array(); foreach ($t as $k => $n) $r[] = $k . ': ' . $n; return implode(' · ', $r); };
    $cols = $varios ? 11 : 10;
    if (!$empleados) { ?><div class="nota" style="color:#a00">No hay incidencias en el período<?php echo $grupoTexto ? ' para ' . $h($grupoTexto) : ''; ?>.</div><?php }
    elseif (!$o['soloTotales']) { $primero = true;
        foreach ($grupos as $g => $lista) { ?>
    <?php if ($clave) { ?><div class="grupo<?php echo !$primero && $o['paginaNueva'] ? ' salto' : ''; ?>"><?php echo $etiqCorte . ': ' . $h($g ?: 'Sin ' . strtolower($etiqCorte)); ?></div><?php } ?>
    <table class="chica"><?php echo $cabI; ?>
        <?php foreach ($lista as $e) echo $filaI($e); ?>
        <tr class="tot"><td colspan="<?php echo $cols; ?>"><?php echo ($clave ? 'Total ' . $h($g ?: 'sin ' . strtolower($etiqCorte)) : 'Total') . ': ' . count($lista) . ' incidencias — ' . $h($cuenta($lista)); ?></td></tr>
    </table>
    <?php $primero = false; } }
    if ($empleados) { ?>
    <div class="sec<?php echo !$o['soloTotales'] && $o['paginaNueva'] ? ' salto' : ''; ?>">Totales por tipo de incidencia</div>
    <table class="chica" style="width:auto">
        <thead><tr><th>Tipo de incidencia</th><th class="n">Incidencias</th></tr></thead>
        <?php foreach (NominaReportesModel::$tiposIncidencia as $k => $t) if (!empty($porTipo[$k])) { ?>
        <tr><td><?php echo $h($t); ?></td><td class="n"><?php echo (int) $porTipo[$k]; ?></td></tr>
        <?php } ?>
        <tr class="tot"><td>Total</td><td class="n"><?php echo count($empleados); ?></td></tr>
    </table>
    <?php } ?>
    <div class="nota">Incidencias registradas en Microsip con fecha dentro del período, ordenadas por fecha. En las bajas no aplican los salarios;
        la causa es la del catálogo del IMSS. El registro patronal de los filtros es el de la incidencia.</div>
<?php } ?>
<?php
/* =================== PTU DEL EJERCICIO =================== */ if ($reporte === 'ptu') {
    $T = $totales;
    $colsP = array('ptu' => 'PTU', 'exento' => 'Exento', 'gravable' => 'Gravable', 'otrasPercep' => 'Otras percep.', 'isr' => 'ISR retenido', 'otrasDeduc' => 'Otras deduc.', 'neto' => 'Neto');
    $cabP = '<thead><tr><th style="width:60px">Número</th><th>Nombre</th><th>RFC</th><th>Fecha de pago</th><th>Forma</th>';
    foreach ($colsP as $t) $cabP .= '<th class="n">' . $t . '</th>';
    $cabP .= '</tr></thead>';
    $sumP = function ($lista) use ($colsP) { $t = array('n' => 0); foreach ($colsP as $k => $x) $t[$k] = 0;
        foreach ($lista as $e) { $t['n']++; foreach ($colsP as $k => $x) $t[$k] += $e[$k]; } return $t; };
    $filaP = function ($txt, $t) use ($colsP, $m) {
        $r = '<tr class="tot"><td></td><td colspan="4">' . $txt . ' (' . $t['n'] . ' empleados)</td>';
        foreach ($colsP as $k => $x) $r .= '<td class="n">' . $m($t[$k]) . '</td>';
        return $r . '</tr>';
    };
    if (!$empleados) { ?><div class="nota" style="color:#a00">No hay pagos de reparto de utilidades en el ejercicio <?php echo (int) $ejercicio; ?><?php echo $grupoTexto ? ' para ' . $h($grupoTexto) : ''; ?>.</div><?php }
    elseif (!$o['soloTotales']) { $primero = true;
        foreach ($grupos as $g => $lista) { ?>
    <?php if ($clave) { ?><div class="grupo<?php echo !$primero && $o['paginaNueva'] ? ' salto' : ''; ?>"><?php echo $etiqCorte . ': ' . $h($g ?: 'Sin ' . strtolower($etiqCorte)); ?></div><?php } ?>
    <table class="chica"><?php echo $cabP; ?>
        <?php foreach ($lista as $e) { ?>
        <tr><td><?php echo $h($e['numero']); ?></td><td><?php echo $h($e['nombre']) . ($e['estatus'] === 'B' ? ' <i>(baja)</i>' : ''); ?></td><td><?php echo $h($e['rfc']); ?></td>
            <td><?php echo implode(', ', array_map($fe, $e['fechas'])); ?></td><td><?php echo $h(isset($formas[$e['formaPago']]) ? $formas[$e['formaPago']] : $e['formaPago']); ?></td>
            <?php foreach ($colsP as $k => $x) { ?><td class="n"><?php echo $m($e[$k]); ?></td><?php } ?></tr>
        <?php } ?>
        <?php echo $filaP($clave ? 'Total ' . $h($g ?: 'sin ' . strtolower($etiqCorte)) : 'Total', $sumP($lista)); ?>
    </table>
    <?php $primero = false; } }
    if ($empleados) { ?>
    <div class="sec<?php echo !$o['soloTotales'] && $o['paginaNueva'] ? ' salto' : ''; ?>">Totales del ejercicio <?php echo (int) $ejercicio; ?></div>
    <table class="chica" style="width:auto">
        <thead><tr><th>Empleados</th><th class="n">Pagos</th><?php foreach ($colsP as $t) { ?><th class="n"><?php echo $t; ?></th><?php } ?></tr></thead>
        <tr class="tot"><td><?php echo (int) $T['empleados']; ?></td><td class="n"><?php echo (int) $T['pagos']; ?></td><?php foreach ($colsP as $k => $x) { ?><td class="n"><?php echo $m($T[$k]); ?></td><?php } ?></tr>
    </table>
    <?php if ($nominasPtu) { ?>
    <div class="sec">Nóminas de reparto de utilidades</div>
    <table class="chica" style="width:auto">
        <thead><tr><th>Fecha de pago</th><th class="n">Importe a repartir</th><th class="n">% por ingresos</th><th class="n">% por días</th><th class="n">Días mínimos</th><th class="n">Ingreso máximo</th><th class="n">Pagos</th><th class="n">PTU pagada</th></tr></thead>
        <?php foreach ($nominasPtu as $x) { ?>
        <tr><td><?php echo $fe($x['pago']); ?></td><td class="n"><?php echo $m($x['importe']); ?></td><td class="n"><?php echo $u($x['pctIngresos']); ?>%</td>
            <td class="n"><?php echo $u(100 - $x['pctIngresos']); ?>%</td><td class="n"><?php echo (int) $x['diasMinimos']; ?></td>
            <td class="n"><?php echo $x['ingresoMaximo'] > 0 ? $m($x['ingresoMaximo']) : 'Sin tope'; ?></td><td class="n"><?php echo (int) $x['pagos']; ?></td><td class="n"><?php echo $m($x['pagado']); ?></td></tr>
        <?php } ?>
    </table>
    <?php } } ?>
    <div class="nota">Pagos de las nóminas de reparto de utilidades (tipo R) de Microsip con fecha de pago en el ejercicio. PTU = percepciones de tipo SAT 003;
        otras percepciones y otras deducciones = el resto del pago (subsidio, pensión alimenticia, etc.); neto = percepciones − deducciones.
        <?php if (!empty($noAplicados)) { ?><b><?php echo (int) $noAplicados; ?> pago(s) todavía no están aplicados.</b><?php } ?></div>
<?php } ?>
<?php
/* =================== DECLARACIÓN ANUAL DE RIESGOS DE TRABAJO =================== */ if ($reporte === 'riesgos') {
    $p5 = function ($v) { return $v === null ? '—' : number_format((float) $v, 5) . '%'; };
    $primero = true;
    foreach ($registros as $R) { ?>
    <div class="grupo<?php echo !$primero ? ' salto' : ''; ?>">Registro patronal <?php echo $h($R['numero']); ?> — <?php echo $h($R['descripcion']); ?><?php echo $R['clase'] ? ' (clase ' . $h($R['clase']) . ')' : ''; ?></div>
    <table class="chica" style="width:auto; margin-top:4px">
        <thead><tr><th>Empresa de Microsip</th><th class="n">Empleados con pagos</th><th class="n">Días cotizados</th><th class="n">Prima vigente en Microsip</th></tr></thead>
        <?php foreach ($R['empresas'] as $e) { ?><tr><td><?php echo $h($e['nombre']); ?></td><td class="n"><?php echo (int) $e['empleados']; ?></td><td class="n"><?php echo number_format($e['diasCotizados'], 2); ?></td><td class="n"><?php echo $p5($e['prima']); ?></td></tr><?php } ?>
        <tr class="tot"><td>Total</td><td></td><td class="n"><?php echo number_format($R['diasCotizados'], 2); ?></td><td></td></tr>
    </table>
    <table class="chica" style="width:auto; margin-top:8px">
        <tr><td>S = días subsidiados por incapacidad temporal</td><td class="n"><b><?php echo (int) $R['S']; ?></b></td></tr>
        <tr><td>I = suma de los porcentajes de incapacidad permanente / 100</td><td class="n"><b><?php echo number_format($R['I'], 4); ?></b></td></tr>
        <tr><td>D = defunciones</td><td class="n"><b><?php echo (int) $R['D']; ?></b></td></tr>
        <tr><td>N = trabajadores promedio expuestos al riesgo (días cotizados / 365)</td><td class="n"><b><?php echo number_format($R['N'], 4); ?></b></td></tr>
        <tr><td>V = 28 · F = 2.3 · M = 0.005</td><td></td></tr>
        <tr><td>Prima = [(S / 365) + V × (I + D)] × (F / N) + M</td><td class="n"><b><?php echo $p5($R['primaCalculada']); ?></b></td></tr>
        <tr><td>Prima anterior (la del registro en esta empresa)</td><td class="n"><?php echo $p5($R['primaAnterior']); ?></td></tr>
        <tr class="tot"><td>Prima a declarar (máximo ±1 punto contra la anterior, entre 0.5% y 15%)</td><td class="n"><?php echo $p5($R['primaNueva']); ?></td></tr>
    </table>
    <div class="sec">Casos de riesgo de trabajo en <?php echo (int) $riesgos['anio']; ?> (<?php echo count($R['casos']); ?>)</div>
    <?php if (!$R['casos']) { ?><div class="nota">Sin incapacidades por riesgo de trabajo capturadas en Microsip en el año.</div><?php } else { ?>
    <table class="chica">
        <thead><tr><?php if ($riesgos['todas']) { ?><th>Empresa</th><?php } ?><th>Número</th><th>Nombre / NSS</th><th>Fecha</th><th>Folio</th><th>Tipo de riesgo</th><th>Secuela</th><th>Control</th>
            <th class="n">Días</th><th class="n">Días en el año</th><th class="n">% IP</th></tr></thead>
        <?php $sd = 0; foreach ($R['casos'] as $c) { if ($c['cuenta']) $sd += $c['diasAnio']; ?>
        <tr<?php echo $c['cuenta'] ? '' : ' style="color:#888"'; ?>><?php if ($riesgos['todas']) { ?><td><?php echo $h($c['empresa']); ?></td><?php } ?><td><?php echo $h($c['numero']); ?></td>
            <td><?php echo $h($c['nombre']); ?><br><?php echo $h($c['imss']); ?></td><td><?php echo $fe($c['fecha']); ?></td><td><?php echo $h($c['folio']); ?></td>
            <td><?php echo $h($c['tipo']) . ($c['cuenta'] ? '' : ' <i>(no cuenta)</i>'); ?></td><td><?php echo $h($c['secuela']); ?></td><td><?php echo $h($c['control']); ?></td>
            <td class="n"><?php echo (int) $c['dias']; ?></td><td class="n"><?php echo (int) $c['diasAnio']; ?></td><td class="n"><?php echo $c['porcentaje'] > 0 ? $u($c['porcentaje']) . '%' : ''; ?></td></tr>
        <?php } ?>
        <tr class="tot"><td colspan="<?php echo $riesgos['todas'] ? 9 : 8; ?>">Días subsidiados que cuentan (sin accidentes de trayecto)</td><td class="n"><?php echo (int) $sd; ?></td><td></td></tr>
    </table>
    <?php } $primero = false; } ?>
    <?php if ($riesgos['errores']) { ?><div class="nota" style="color:#a00">No se pudo leer: <?php echo $h(implode('; ', $riesgos['errores'])); ?></div><?php } ?>
    <div class="nota">Estimación con los datos de Microsip (LSS art. 72 y 74): días cotizados de los pagos de nómina del año e incapacidades por riesgo de trabajo
        capturadas, según el registro patronal que tiene hoy cada empleado. Los accidentes de trayecto no cuentan. El IMSS determina la prima con sus propios
        registros (avisos ST-1/ST-2/ST-3 y días cotizados del SUA): compárala con la relación de casos que envía el IMSS antes de presentar la declaración en febrero.</div>
<?php } ?>
<?php
/* =================== PERÍODOS VACACIONALES =================== */ if ($reporte === 'vacaciones') {
    $T = $totales;
    $d2 = function ($v) { return $v === null ? '' : (rtrim(rtrim(number_format((float) $v, 2), '0'), '.') ?: '0'); };
    $cabV = '<thead><tr><th style="width:55px">Número</th><th>Nombre</th><th>Ingreso</th><th class="n">Años</th><th>Período (año de servicio)</th>'
        . '<th class="n">Derecho</th><th class="n">Prima vac.</th><th class="n">Disfrutados</th><th class="n">Pendientes</th></tr></thead>';
    $filasV = function ($e) use ($h, $fe, $d2) {
        $n = max(1, count($e['periodos'])); $r = '';
        $cab = '<td rowspan="' . $n . '">' . $h($e['numero']) . '</td><td rowspan="' . $n . '">' . $h($e['nombre']) . ($e['estatus'] === 'I' ? ' <i>(inactivo)</i>' : '')
            . ($e['sinTabla'] ? '<br><span style="color:#a00">Sin tabla de antigüedades</span>' : '') . '</td><td rowspan="' . $n . '">' . $fe($e['ingreso']) . '</td>'
            . '<td class="n" rowspan="' . $n . '">' . (int) $e['antiguedad'] . '</td>';
        if (!$e['periodos']) return '<tr>' . $cab . '<td colspan="5"><i>Menos de un año: todavía sin derecho' . ($e['adelantados'] > 0 ? ' (' . $d2($e['adelantados']) . ' días adelantados)' : '') . '</i></td></tr>';
        foreach ($e['periodos'] as $i => $p) {
            $pe = $p['pendientes'];
            $r .= '<tr>' . ($i === 0 ? $cab : '') . '<td>Año ' . (int) $p['anio'] . ': ' . $fe($p['inicio']) . ' – ' . $fe($p['fin']) . ($p['enCurso'] ? ' <i>(en curso)</i>' : '') . '</td>'
                . '<td class="n">' . $d2($p['derecho']) . '</td><td class="n">' . ($p['prima'] !== null ? $d2($p['prima']) . '%' : '') . '</td><td class="n">' . $d2($p['disfrutados']) . '</td>'
                . '<td class="n"' . ($pe !== null && $pe < 0 ? ' style="color:#a00"' : '') . '>' . ($pe !== null && $pe > 0 ? '<b>' . $d2($pe) . '</b>' : $d2($pe)) . '</td></tr>';
        }
        return $r;
    };
    $sumV = function ($lista) { $t = array('n' => 0, 'derecho' => 0, 'disfrutados' => 0, 'pendientes' => 0);
        foreach ($lista as $e) { $t['n']++; $t['pendientes'] += $e['pendientes']; foreach ($e['periodos'] as $p) { $t['derecho'] += (float) $p['derecho']; $t['disfrutados'] += $p['disfrutados']; } } return $t; };
    $filaTV = function ($txt, $t) use ($d2) {
        return '<tr class="tot"><td colspan="5">' . $txt . ' (' . $t['n'] . ' empleados)</td><td class="n">' . $d2($t['derecho']) . '</td><td></td><td class="n">' . $d2($t['disfrutados']) . '</td><td class="n">' . $d2($t['pendientes']) . '</td></tr>';
    };
    if (!$empleados) { ?><div class="nota" style="color:#a00">No hay empleados<?php echo $grupoTexto ? ' para ' . $h($grupoTexto) : ''; ?> con los filtros indicados.</div><?php }
    elseif (!$o['soloTotales']) { $primero = true;
        foreach ($grupos as $g => $lista) { ?>
    <?php if ($clave) { ?><div class="grupo<?php echo !$primero && $o['paginaNueva'] ? ' salto' : ''; ?>"><?php echo $etiqCorte . ': ' . $h($g ?: 'Sin ' . strtolower($etiqCorte)); ?></div><?php } ?>
    <table class="chica"><?php echo $cabV; ?>
        <?php foreach ($lista as $e) echo $filasV($e); ?>
        <?php echo $filaTV($clave ? 'Total ' . $h($g ?: 'sin ' . strtolower($etiqCorte)) : 'Total', $sumV($lista)); ?>
    </table>
    <?php $primero = false; } }
    if ($empleados) { ?>
    <div class="sec<?php echo !$o['soloTotales'] && $o['paginaNueva'] ? ' salto' : ''; ?>">Totales</div>
    <table class="chica" style="width:auto">
        <thead><tr><th class="n">Empleados</th><th class="n">Días de derecho</th><th class="n">Disfrutados</th><th class="n">Pendientes</th></tr></thead>
        <tr class="tot"><td class="n"><?php echo (int) $T['empleados']; ?></td><td class="n"><?php echo $d2($T['derecho']); ?></td><td class="n"><?php echo $d2($T['disfrutados']); ?></td><td class="n"><?php echo $d2($T['pendientes']); ?></td></tr>
    </table>
    <?php if ($T['sinTabla']) { ?><div class="nota" style="color:#a00"><?php echo (int) $T['sinTabla']; ?> empleado(s) sin tabla de antigüedades: no se puede calcular su derecho.</div><?php } ?>
    <?php } ?>
    <div class="nota">Cada aniversario de la fecha de ingreso da los días de vacaciones de la tabla de antigüedades del empleado para ese año de servicio;
        se cuentan como disfrutadas las vacaciones capturadas en Microsip con fecha inicial dentro del año que sigue al aniversario. Pendientes negativos = días adelantados.
        La tabla vigente aplica a todos los períodos (para los anteriores a 2023 la ley daba menos días); las vacaciones capturadas en Microsip empiezan en 2013.</div>
<?php } ?>
<?php
/* =================== DETERMINACIÓN DEL REPARTO DE UTILIDADES =================== */ if ($reporte === 'ptudet') {
    $R = $reparto; $T = $totales;
    $d4 = function ($v) { return rtrim(rtrim(number_format((float) $v, 2), '0'), '.') ?: '0'; };
    $cabD = '<thead><tr><th style="width:55px">Número</th><th>Nombre</th><th>Ingreso</th><th class="n">Días trab.</th><th class="n">Vacaciones</th>'
        . '<th class="n">Incap. M/RT</th><th class="n">Días</th><th class="n">Ingresos</th><th class="n">PTU por días</th><th class="n">PTU por ingresos</th>'
        . '<th class="n">PTU</th><th class="n">Pagado</th><th class="n">Diferencia</th></tr></thead>';
    $filaD = function ($e) use ($h, $m, $fe, $d4) {
        $dif = $e['diferencia'] === null ? ($e['ptu'] > 0 ? '<span style="color:#a00">sin pago</span>' : '') : (abs($e['diferencia']) >= 0.005 ? '<b style="color:#a00">' . $m($e['diferencia']) . '</b>' : '');
        return '<tr><td>' . $h($e['numero']) . '</td><td>' . $h($e['nombre']) . ($e['estatus'] === 'B' ? ' <i>(baja)</i>' : '') . ($e['contrato'] === 'E' ? ' <i>(eventual)</i>' : '')
            . ($e['motivo'] ? '<br><span style="color:#a00">No participa: ' . $h($e['motivo']) . '</span>' : '') . '</td><td>' . $fe($e['ingreso']) . '</td>'
            . '<td class="n">' . $d4($e['diasTrab']) . '</td><td class="n">' . $d4($e['diasVac']) . '</td><td class="n">' . ($e['diasIncap'] ? (int) $e['diasIncap'] : '') . '</td>'
            . '<td class="n">' . $d4($e['dias']) . '</td><td class="n">' . $m($e['ingresos']) . '</td><td class="n">' . $m($e['ptuDias']) . '</td><td class="n">' . $m($e['ptuIngresos']) . '</td>'
            . '<td class="n"><b>' . $m($e['ptu']) . '</b></td><td class="n">' . ($e['pagado'] === null ? '' : $m($e['pagado'])) . '</td><td class="n">' . $dif . '</td></tr>';
    };
    $sumD = function ($lista) { $t = array('n' => 0, 'dias' => 0, 'ingresos' => 0, 'ptuDias' => 0, 'ptuIngresos' => 0, 'ptu' => 0, 'pagado' => 0);
        foreach ($lista as $e) { $t['n']++; if ($e['motivo'] === '') { $t['dias'] += $e['dias']; $t['ingresos'] += $e['ingresos']; }
            $t['ptuDias'] += $e['ptuDias']; $t['ptuIngresos'] += $e['ptuIngresos']; $t['ptu'] += $e['ptu']; $t['pagado'] += (float) $e['pagado']; } return $t; };
    $filaTD = function ($txt, $t) use ($m, $d4) {
        return '<tr class="tot"><td colspan="6">' . $txt . ' (' . $t['n'] . ' empleados)</td><td class="n">' . $d4($t['dias']) . '</td><td class="n">' . $m($t['ingresos']) . '</td>'
            . '<td class="n">' . $m($t['ptuDias']) . '</td><td class="n">' . $m($t['ptuIngresos']) . '</td><td class="n">' . $m($t['ptu']) . '</td><td class="n">' . $m($t['pagado']) . '</td><td></td></tr>';
    }; ?>
    <table class="chica" style="width:auto; margin-bottom:8px">
        <tr><td>Ejercicio</td><td class="n"><b><?php echo (int) $R['ejercicio']; ?></b></td><td style="width:30px"></td><td>Importe a repartir</td><td class="n"><b><?php echo $m($R['importe']); ?></b></td></tr>
        <tr><td>% por días trabajados</td><td class="n"><?php echo $u($R['pctDias']); ?>%</td><td></td><td>% por ingresos</td><td class="n"><?php echo $u($R['pctIngresos']); ?>%</td></tr>
        <tr><td>Total de días</td><td class="n"><?php echo $d4($R['sumaDias']); ?></td><td></td><td>Total de ingresos</td><td class="n"><?php echo $m($R['sumaIngresos']); ?></td></tr>
        <tr><td>Factor por día</td><td class="n"><?php echo number_format($R['factorDias'], 8); ?></td><td></td><td>Factor por peso de ingreso</td><td class="n"><?php echo number_format($R['factorIngresos'], 8); ?></td></tr>
        <tr><td>Días mínimos (eventuales)</td><td class="n"><?php echo (int) $R['diasMinimos']; ?></td><td></td><td>Ingreso máximo</td><td class="n"><?php echo $R['ingresoMaximo'] > 0 ? $m($R['ingresoMaximo']) : 'Sin tope'; ?></td></tr>
    </table>
    <?php if (!$empleados) { ?><div class="nota" style="color:#a00">No hay empleados con pagos en el ejercicio <?php echo (int) $R['ejercicio']; ?><?php echo $grupoTexto ? ' para ' . $h($grupoTexto) : ''; ?>.</div><?php }
    elseif (!$o['soloTotales']) { $primero = true;
        foreach ($grupos as $g => $lista) { ?>
    <?php if ($clave) { ?><div class="grupo<?php echo !$primero && $o['paginaNueva'] ? ' salto' : ''; ?>"><?php echo $etiqCorte . ': ' . $h($g ?: 'Sin ' . strtolower($etiqCorte)); ?></div><?php } ?>
    <table class="chica"><?php echo $cabD; ?>
        <?php foreach ($lista as $e) echo $filaD($e); ?>
        <?php echo $filaTD($clave ? 'Total ' . $h($g ?: 'sin ' . strtolower($etiqCorte)) : 'Total', $sumD($lista)); ?>
    </table>
    <?php $primero = false; } }
    if ($empleados) { ?>
    <div class="sec<?php echo !$o['soloTotales'] && $o['paginaNueva'] ? ' salto' : ''; ?>">Totales del reparto<?php echo $R['grupo'] ? ' (del grupo)' : ''; ?></div>
    <table class="chica" style="width:auto">
        <thead><tr><th class="n">Empleados</th><th class="n">Participan</th><th class="n">PTU por días</th><th class="n">PTU por ingresos</th><th class="n">PTU calculada</th><th class="n">Pagado en la nómina</th><th class="n">Con diferencia</th></tr></thead>
        <tr class="tot"><td class="n"><?php echo (int) $T['empleados']; ?></td><td class="n"><?php echo (int) $T['participan']; ?></td><td class="n"><?php echo $m($T['ptuDias']); ?></td>
            <td class="n"><?php echo $m($T['ptuIngresos']); ?></td><td class="n"><?php echo $m($T['ptu']); ?></td><td class="n"><?php echo $m($T['pagado']); ?></td><td class="n"><?php echo (int) $T['diferencias']; ?></td></tr>
    </table>
    <?php } ?>
    <div class="nota">Reparto de la nómina de PTU con sus parámetros de Microsip entre los empleados con pagos en el ejercicio.
        Días = días trabajados + vacaciones + incapacidades por maternidad o riesgo de trabajo (la enfermedad general no cuenta); ingresos = base de PTU acumulada.
        No participan los eventuales con menos de los días mínimos, ni los marcados sin PTU o como director, administrador o gerente general.
        "Sin pago" = le corresponde PTU pero no tiene pago en la nómina. Los filtros de grupo solo limitan la lista: el reparto es entre todos.</div>
<?php } ?>
<?php
/* =================== CFDI CANCELADOS DE PAGOS DE NÓMINA =================== */ if ($reporte === 'cfdicancel') {
    $cabC = '<thead><tr><th style="width:62px">Cancelado</th><th style="width:55px">Número</th><th>Nombre / RFC</th><th>Pago</th><th>Nómina</th>'
        . '<th>UUID / timbrado</th><th>Motivo / UUID sustituto</th><th class="n">Percepciones</th><th class="n">Deducciones</th><th class="n">Neto</th></tr></thead>';
    $filaC = function ($e) use ($h, $m, $fe) {
        return '<tr class="fila"><td>' . $fe($e['fecha']) . ($e['hora'] ? '<br>' . $h($e['hora']) : '') . '</td><td>' . $h($e['numero']) . '</td>'
            . '<td>' . $h($e['nombre']) . ($e['estatus'] === 'B' ? ' <i>(baja)</i>' : '') . '<br>' . $h($e['rfc']) . '</td>'
            . '<td>' . $fe($e['pago']) . '</td><td>' . $h($e['tipoNom']) . '<br>' . $h($e['frecuencia']) . '</td>'
            . '<td>' . $h($e['uuid']) . '<br>' . $fe($e['timbrado']) . ($e['pac'] ? ' · ' . $h($e['pac']) : '') . '</td>'
            . '<td style="white-space:normal; max-width:230px">' . $h($e['motivoNombre'] ?: '—') . ($e['sustituto'] ? '<br>' . $h($e['sustituto']) : '') . '</td>'
            . '<td class="n">' . $m($e['percepciones']) . '</td><td class="n">' . $m($e['deducciones']) . '</td><td class="n">' . $m($e['neto']) . '</td></tr>';
    };
    $sumC = function ($lista) { $t = array('n' => 0, 'percepciones' => 0, 'deducciones' => 0, 'neto' => 0);
        foreach ($lista as $e) { $t['n']++; $t['percepciones'] += $e['percepciones']; $t['deducciones'] += $e['deducciones']; $t['neto'] += $e['neto']; } return $t; };
    $filaTC = function ($txt, $t) use ($m) {
        return '<tr class="tot"><td colspan="7">' . $txt . ' (' . $t['n'] . ' CFDI)</td><td class="n">' . $m($t['percepciones']) . '</td><td class="n">'
            . $m($t['deducciones']) . '</td><td class="n">' . $m($t['neto']) . '</td></tr>';
    };
    if (!$empleados) { ?><div class="nota" style="color:#a00">No hay CFDI de nómina cancelados en el período<?php echo $grupoTexto ? ' para ' . $h($grupoTexto) : ''; ?>.</div><?php }
    elseif (!$o['soloTotales']) { $primero = true;
        foreach ($grupos as $g => $lista) { ?>
    <?php if ($clave) { ?><div class="grupo<?php echo !$primero && $o['paginaNueva'] ? ' salto' : ''; ?>"><?php echo $etiqCorte . ': ' . $h($g ?: 'Sin ' . strtolower($etiqCorte)); ?></div><?php } ?>
    <table class="chica"><?php echo $cabC; ?>
        <?php foreach ($lista as $e) echo $filaC($e); ?>
        <?php echo $filaTC($clave ? 'Total ' . $h($g ?: 'sin ' . strtolower($etiqCorte)) : 'Total', $sumC($lista)); ?>
    </table>
    <?php $primero = false; } }
    if ($empleados) { $T = $totales; ?>
    <div class="sec<?php echo !$o['soloTotales'] && $o['paginaNueva'] ? ' salto' : ''; ?>">Totales del período</div>
    <table class="chica" style="width:auto">
        <thead><tr><th>Motivo de cancelación</th><th class="n">CFDI</th></tr></thead>
        <?php foreach ($porMotivo as $k => $cn) { ?><tr><td><?php echo $h($k); ?></td><td class="n"><?php echo (int) $cn; ?></td></tr><?php } ?>
        <tr class="tot"><td>Total</td><td class="n"><?php echo (int) $T['n']; ?></td></tr>
    </table>
    <table class="chica" style="width:auto; margin-top:8px">
        <thead><tr><th class="n">Percepciones</th><th class="n">Deducciones</th><th class="n">Neto</th></tr></thead>
        <tr class="tot"><td class="n"><?php echo $m($T['percepciones']); ?></td><td class="n"><?php echo $m($T['deducciones']); ?></td><td class="n"><?php echo $m($T['neto']); ?></td></tr>
    </table>
    <?php } ?>
    <div class="nota">Timbres de pagos de nómina cancelados en Microsip con fecha de cancelación dentro del período (el pago ya no está en la nómina).
        Los importes son los del CFDI cancelado. Departamento y filtros son los datos actuales del empleado. El SAT pide el motivo de cancelación desde 2022; antes no se registraba.</div>
<?php } ?>
<?php
/* =================== IMPUESTO ANUAL DE LOS EMPLEADOS =================== */ if ($reporte === 'isranual') {
    $A = $isrAnual; $T = $totales; $hayCalc = !empty($A['calculo']);
    $cabA = '<thead><tr><th style="width:50px">Número</th><th>Nombre / RFC</th><th class="n">Percepciones</th><th class="n">Exento</th><th class="n">Gravable</th>'
        . '<th class="n">ISR anual</th><th class="n">Subsidio causado</th><th class="n">ISR del ejercicio</th><th class="n">ISR retenido</th>'
        . '<th class="n">A cargo</th><th class="n">A favor</th>' . ($hayCalc ? '<th class="n">Pagado Microsip</th>' : '') . '<th>Observaciones</th></tr></thead>';
    $filaA = function ($e) use ($h, $m, $fe, $hayCalc) {
        $obs = array();
        if (!$e['aplica']) $obs[] = 'No aplica: ' . $h($e['motivo']);
        else {
            if ($e['sinAjuste']) $obs[] = 'Subsidio mayor al ISR: sin ajuste';
            if ($hayCalc) {
                if (!$e['enCalculo']) $obs[] = '<span style="color:#a00">No cobró en la nómina del cálculo</span>';
                elseif (abs($e['aFavor'] - $e['pagadoMicrosip']) >= 0.02) $obs[] = '<span style="color:#a00">Microsip: ' . ($e['pagadoMicrosip'] > 0 ? 'pagó ' . $m($e['pagadoMicrosip']) : 'no lo compensó') . '</span>';
                elseif ($e['aCargo'] >= 0.02) $obs[] = '<span style="color:#a00">Microsip no retuvo el ISR a cargo</span>';
            }
        }
        if ($e['alta']) $obs[] = 'Alta en la empresa el ' . $fe($e['alta']);
        $ap = $e['aplica'];
        return '<tr' . ($ap ? '' : ' style="color:#888"') . '><td>' . $h($e['numero']) . '</td><td>' . $h($e['nombre']) . '<br>' . $h($e['rfc']) . '</td>'
            . '<td class="n">' . $m($e['percepciones']) . '</td><td class="n">' . $m($e['exento']) . '</td><td class="n">' . $m($e['gravable']) . '</td>'
            . '<td class="n">' . ($ap ? $m($e['isrAnual']) : '') . '</td><td class="n">' . $m($e['subsidio']) . '</td><td class="n">' . ($ap ? $m($e['isrEjercicio']) : '') . '</td>'
            . '<td class="n">' . $m($e['retenido']) . '</td><td class="n">' . ($ap && $e['aCargo'] > 0 ? '<b>' . $m($e['aCargo']) . '</b>' : '') . '</td>'
            . '<td class="n">' . ($ap && $e['aFavor'] > 0 ? '<b>' . $m($e['aFavor']) . '</b>' : '') . '</td>'
            . ($hayCalc ? '<td class="n">' . ($e['pagadoMicrosip'] > 0 ? $m($e['pagadoMicrosip']) : '') . '</td>' : '')
            . '<td style="white-space:normal">' . implode('<br>', $obs) . '</td></tr>';
    };
    $sumA = function ($lista) { $t = array('n' => 0, 'percepciones' => 0, 'exento' => 0, 'gravable' => 0, 'isrAnual' => 0, 'subsidio' => 0, 'isrEjercicio' => 0,
            'retenido' => 0, 'aCargo' => 0, 'aFavor' => 0, 'pagadoMicrosip' => 0);
        foreach ($lista as $e) { $t['n']++; foreach (array('percepciones', 'exento', 'gravable', 'subsidio', 'retenido', 'pagadoMicrosip') as $k) $t[$k] += $e[$k];
            if ($e['aplica']) foreach (array('isrAnual', 'isrEjercicio', 'aCargo', 'aFavor') as $k) $t[$k] += $e[$k]; }
        return $t; };
    $filaTA = function ($txt, $t) use ($m, $hayCalc) {
        return '<tr class="tot"><td colspan="2">' . $txt . ' (' . $t['n'] . ' empleados)</td><td class="n">' . $m($t['percepciones']) . '</td><td class="n">' . $m($t['exento']) . '</td>'
            . '<td class="n">' . $m($t['gravable']) . '</td><td class="n">' . $m($t['isrAnual']) . '</td><td class="n">' . $m($t['subsidio']) . '</td><td class="n">' . $m($t['isrEjercicio']) . '</td>'
            . '<td class="n">' . $m($t['retenido']) . '</td><td class="n">' . $m($t['aCargo']) . '</td><td class="n">' . $m($t['aFavor']) . '</td>'
            . ($hayCalc ? '<td class="n">' . $m($t['pagadoMicrosip']) . '</td>' : '') . '<td></td></tr>';
    };
    if (!$empleados) { ?><div class="nota" style="color:#a00">No hay empleados con pagos en <?php echo (int) $A['anio']; ?><?php echo $grupoTexto ? ' para ' . $h($grupoTexto) : ''; ?>.</div><?php }
    elseif (!$o['soloTotales']) { $primero = true;
        foreach ($grupos as $g => $lista) { ?>
    <?php if ($clave) { ?><div class="grupo<?php echo !$primero && $o['paginaNueva'] ? ' salto' : ''; ?>"><?php echo $etiqCorte . ': ' . $h($g ?: 'Sin ' . strtolower($etiqCorte)); ?></div><?php } ?>
    <table class="chica"><?php echo $cabA; ?>
        <?php foreach ($lista as $e) echo $filaA($e); ?>
        <?php echo $filaTA($clave ? 'Total ' . $h($g ?: 'sin ' . strtolower($etiqCorte)) : 'Total', $sumA($lista)); ?>
    </table>
    <?php $primero = false; } }
    if ($empleados) { ?>
    <div class="sec<?php echo !$o['soloTotales'] && $o['paginaNueva'] ? ' salto' : ''; ?>">Totales del ejercicio <?php echo (int) $A['anio']; ?></div>
    <table class="chica" style="width:auto">
        <tr><td>Empleados con pagos en el año</td><td class="n"><?php echo (int) $T['empleados']; ?></td></tr>
        <tr><td>Con cálculo anual</td><td class="n"><?php echo (int) $T['aplican']; ?></td></tr>
        <tr><td>ISR anual (tarifa) de quienes tienen cálculo</td><td class="n"><?php echo $m($T['isrAnual']); ?></td></tr>
        <tr><td>Subsidio causado de quienes tienen cálculo</td><td class="n"><?php echo $m($T['subsidio']); ?></td></tr>
        <tr><td>ISR del ejercicio</td><td class="n"><?php echo $m($T['isrEjercicio']); ?></td></tr>
        <tr><td>ISR a cargo (<?php echo (int) $T['conCargo']; ?> empleados)</td><td class="n"><?php echo $m($T['aCargo']); ?></td></tr>
        <tr><td>Saldo a favor (<?php echo (int) $T['conFavor']; ?> empleados)</td><td class="n"><?php echo $m($T['aFavor']); ?></td></tr>
        <?php if ($hayCalc) { ?><tr><td>Saldo a favor pagado por Microsip (concepto de compensación anual)</td><td class="n"><?php echo $m($T['pagadoMicrosip']); ?></td></tr><?php } ?>
    </table>
    <?php } ?>
    <div class="nota">Tarifa: <?php echo $h($A['tarifa']); ?> de Microsip<?php echo $A['tarifaAnio'] != $A['anio'] ? ' <b style="color:#a00">(no hay tarifa anual de ' . (int) $A['anio'] . ' en Microsip)</b>' : ''; ?>.
        <?php if ($hayCalc) { ?>Microsip hizo el cálculo anual en la nómina pagada el <?php echo implode(', ', array_map(function ($c) use ($fe) { return $fe($c['pago']); }, $A['calculo'])); ?>: el ISR a cargo
        lo retiene en esa nómina (ya queda dentro del ISR retenido) y el saldo a favor lo paga con el concepto de compensación anual.
        <?php } else { ?>Microsip todavía no hace el cálculo anual de este ejercicio (ninguna nómina marcada "Calcular ISR anual"): las cifras son lo que resultaría con lo pagado hasta hoy.<?php } ?><br>
        ISR anual = tarifa anual sobre el total gravado del año; ISR del ejercicio = ISR anual − subsidio causado; diferencia = ISR retenido − ISR del ejercicio
        (si el subsidio es mayor que el ISR, desde 2024 se devuelve lo retenido; antes no había ajuste). No aplica (art. 97 LISR) a quien no trabajó todo el año
        (fecha de ingreso después del 1 de enero o baja antes del 1 de diciembre), con ingresos mayores a $400,000 o que presenta su propia declaración.</div>
<?php } ?>
<?php
/* =================== RELACIONES DE CONCEPTOS PERIÓDICOS =================== */ if ($reporte === 'periodicos') {
    $CP = $conceptosPer;
    $cuotaTxt = function ($v, $s) use ($m) {
        if ($s === '$') return $m($v);
        $t = rtrim(rtrim(number_format((float) $v, 4), '0'), '.');
        if ($s === '%') return $t . ' %';
        if ($s === 'UMA' || $s === 'VSM') return $t . ' ' . $s;
        return (float) $v == 0 ? 'Fórmula' : $t;
    };
    $estTxt = array('B' => 'Baja', 'I' => 'Inactivo');
    if (!$CP) { ?><div class="nota" style="color:#a00">Ningún empleado tiene <?php echo $o['concepto'] !== '' ? 'ese concepto periódico' : 'conceptos periódicos'; ?><?php echo $grupoTexto ? ' en ' . $h($grupoTexto) : ''; ?>.</div><?php }
    if (!$o['soloTotales']) { $primero = true;
        foreach ($CP as $c) { $s = $c['simbolo']; $ah = $c['ahorro']; ?>
    <div class="grupo<?php echo !$primero && $o['paginaNueva'] ? ' salto' : ''; ?>"><?php echo $h($c['clave'] . ' ' . $c['concepto']); ?> — <?php echo $c['naturaleza'] === 'P' ? 'Percepción' : 'Deducción'; ?><?php echo $ah ? ' de ahorro' : ''; ?> (cuota en <?php echo $h($s); ?>)</div>
    <table class="chica">
        <thead><tr><th style="width:55px">Número</th><th>Nombre</th><th>Departamento</th><th class="n">Cuota</th><?php if ($ah) { ?><th class="n">Ahorro empresa</th><?php } ?>
            <th>Vigencia</th><th>Último pago</th><th class="n">Importe aplicado</th><th>Observaciones</th></tr></thead>
        <?php foreach ($c['empleados'] as $e) { $obs = array();
            if ($e['suspendido']) $obs[] = '<b>Suspendido</b>';
            if ($e['vencido']) $obs[] = 'Vigencia terminada';
            if (isset($estTxt[$e['estatus']])) $obs[] = $estTxt[$e['estatus']];
            if ($e['ultFecha'] === null) $obs[] = 'Nunca aplicado'; ?>
        <tr<?php echo $e['suspendido'] || $e['estatus'] !== 'A' ? ' style="color:#888"' : ''; ?>><td><?php echo $h($e['numero']); ?></td><td><?php echo $h($e['nombre']); ?></td><td><?php echo $h($e['departamento']); ?></td>
            <td class="n"><?php echo $cuotaTxt($e['cuota'], $s); ?></td><?php if ($ah) { ?><td class="n"><?php echo $m($e['ahorroEmpresa']); ?></td><?php } ?>
            <td><?php echo $e['vigencia'] ? ($e['vigDel'] ? $fe($e['vigDel']) : '…') . ' – ' . ($e['vigAl'] ? $fe($e['vigAl']) : '…') : 'Indefinida'; ?></td>
            <td><?php echo $fe($e['ultFecha']); ?></td><td class="n"><?php echo $e['ultImporte'] === null ? '' : $m($e['ultImporte']); ?></td>
            <td><?php echo implode(', ', $obs); ?></td></tr>
        <?php } ?>
        <tr class="tot"><td></td><td colspan="2">Total del concepto (<?php echo (int) $c['n']; ?> empleados<?php echo $c['suspendidos'] ? ', ' . (int) $c['suspendidos'] . ' suspendidos' : ''; ?>)</td>
            <td class="n"><?php echo $s === '$' ? $m($c['cuota']) : ''; ?></td><?php if ($ah) { ?><td class="n"><?php echo $m($c['ahorroEmpresa']); ?></td><?php } ?>
            <td></td><td></td><td class="n"><?php echo $m($c['ultimo']); ?></td><td></td></tr>
    </table>
    <?php $primero = false; } }
    if ($CP) { $P = $periodicos; ?>
    <div class="sec<?php echo !$o['soloTotales'] && $o['paginaNueva'] ? ' salto' : ''; ?>">Resumen por concepto</div>
    <table class="chica" style="width:auto">
        <thead><tr><th>Clave</th><th>Concepto</th><th>Tipo</th><th>Cuota en</th><th class="n">Empleados</th><th class="n">Suspendidos</th><th class="n">Total de cuotas ($)</th><th class="n">Total aplicado (último pago)</th></tr></thead>
        <?php foreach ($CP as $c) { ?><tr><td><?php echo $h($c['clave']); ?></td><td><?php echo $h($c['concepto']); ?></td><td><?php echo $c['naturaleza'] === 'P' ? 'Percepción' : 'Deducción'; ?></td>
            <td><?php echo $h($c['simbolo']); ?></td><td class="n"><?php echo (int) $c['n']; ?></td><td class="n"><?php echo $c['suspendidos'] ? (int) $c['suspendidos'] : ''; ?></td>
            <td class="n"><?php echo $c['simbolo'] === '$' ? $m($c['cuota']) : ''; ?></td><td class="n"><?php echo $m($c['ultimo']); ?></td></tr><?php } ?>
        <tr class="tot"><td colspan="4">Total (<?php echo (int) $P['empleados']; ?> empleados distintos)</td><td class="n"><?php echo (int) $P['asignaciones']; ?></td><td colspan="3"></td></tr>
    </table>
    <?php } ?>
    <div class="nota">Conceptos asignados a cada empleado en Microsip (Crear y cambiar conceptos periódicos). La cuota se interpreta según el concepto: importe fijo ($), porcentaje (%),
        veces la UMA o por fórmula (la cuota no se usa). "Último pago" e "Importe aplicado" son del pago de nómina más reciente que trae el concepto, para comparar con la cuota
        (p. ej. el crédito Infonavit de cuota fija es mensual y se descuenta proporcional a la semana). Departamento y filtros son los datos actuales del empleado.</div>
<?php } ?>
<?php /* =================== SIMULACIÓN DE CAMBIO DE SUELDOS =================== */ if ($reporte === 'simsueldos') {
    $SE = $simEmpleados; $ST = $simTotales; $SI = $simulacion;
    $pc = function ($v) { return number_format((float) $v, 2) . ' %'; };
    $gruposSim = array();
    foreach ($SE as $e) $gruposSim[$porDepto ? (string) $e['departamento'] : ''][] = $e;
    $encSim = '<thead><tr><th style="width:55px">Número</th><th>Nombre</th><th class="n">Salario diario</th><th class="n">Nuevo salario</th><th class="n">Aumento</th><th class="n">%</th>'
        . '<th class="n">Nuevo sal. hora</th><th class="n">SDI actual</th><th class="n">Nuevo SDI</th><th class="n">Costo mensual</th><th>Observaciones</th></tr></thead>';
    $filaTot = function ($t, $txt) use ($m, $pc) {
        $aum = round($t['sdNuevo'] - $t['sd'], 2);
        return '<tr class="tot"><td></td><td>' . $txt . '</td><td class="n">' . $m($t['sd']) . '</td><td class="n">' . $m($t['sdNuevo']) . '</td><td class="n">' . $m($aum) . '</td>'
            . '<td class="n">' . ($t['sd'] > 0 ? $pc($aum / $t['sd'] * 100) : '') . '</td><td></td><td class="n">' . $m($t['sdi']) . '</td><td class="n">' . $m($t['sdiNuevo']) . '</td>'
            . '<td class="n">' . $m(round($aum * 30.4, 2)) . '</td><td></td></tr>';
    };
    if (!$SE) { ?><div class="nota" style="color:#a00">No hay empleados<?php echo $grupoTexto ? ' en ' . $h($grupoTexto) : ''; ?>.</div><?php }
    if ($SE && !$o['soloTotales']) { $primero = true;
        foreach ($gruposSim as $g => $lista) {
            if ($porDepto) { ?><div class="grupo<?php echo !$primero && $o['paginaNueva'] ? ' salto' : ''; ?>">Departamento: <?php echo $h($g !== '' ? $g : '(sin departamento)'); ?></div><?php } ?>
    <table class="chica"><?php echo $encSim; ?>
        <?php $tg = array('sd' => 0, 'sdNuevo' => 0, 'sdi' => 0, 'sdiNuevo' => 0);
        foreach ($lista as $e) { foreach ($tg as $k => $v) $tg[$k] += $e[$k]; ?>
        <tr<?php echo $e['aumento'] == 0 ? ' style="color:#888"' : ''; ?>><td><?php echo $h($e['numero']); ?></td><td><?php echo $h($e['nombre']); ?><?php echo $e['estatus'] !== 'A' ? ' (inactivo)' : ''; ?></td>
            <td class="n"><?php echo $m($e['sd']); ?></td><td class="n"><b><?php echo $m($e['sdNuevo']); ?></b></td><td class="n"><?php echo $e['aumento'] != 0 ? $m($e['aumento']) : ''; ?></td>
            <td class="n"><?php echo $e['aumento'] != 0 ? $pc($e['pctAumento']) : ''; ?></td><td class="n"><?php echo $m($e['shNuevo']); ?></td>
            <td class="n"><?php echo $m($e['sdi']); ?></td><td class="n"><?php echo $m($e['sdiNuevo']); ?></td><td class="n"><?php echo $e['mensual'] != 0 ? $m($e['mensual']) : ''; ?></td>
            <td><?php echo $h(implode(', ', $e['obs'])); ?></td></tr>
        <?php } echo $filaTot($tg, $porDepto ? 'Total del departamento (' . count($lista) . ')' : 'Total (' . count($lista) . ' empleados)'); ?>
    </table>
    <?php $primero = false; } }
    if ($SE) { ?>
    <div class="sec<?php echo !$o['soloTotales'] && $o['paginaNueva'] ? ' salto' : ''; ?>">Resumen por departamento</div>
    <table class="chica" style="width:auto">
        <thead><tr><th>Departamento</th><th class="n">Empleados</th><th class="n">Con aumento</th><th class="n">Salarios diarios</th><th class="n">Nuevos salarios</th><th class="n">Aumento diario</th>
            <th class="n">%</th><th class="n">Costo mensual</th><th class="n">Costo anual</th><th class="n">SDI actual</th><th class="n">Nuevo SDI</th></tr></thead>
        <?php foreach ($simDeptos as $d) { ?><tr><td><?php echo $h($d['departamento'] !== '' ? $d['departamento'] : '(sin departamento)'); ?></td><td class="n"><?php echo (int) $d['empleados']; ?></td><td class="n"><?php echo (int) $d['conAumento']; ?></td>
            <td class="n"><?php echo $m($d['sd']); ?></td><td class="n"><?php echo $m($d['sdNuevo']); ?></td><td class="n"><?php echo $m($d['aumento']); ?></td><td class="n"><?php echo $d['sd'] > 0 ? $pc($d['aumento'] / $d['sd'] * 100) : ''; ?></td>
            <td class="n"><?php echo $m($d['mensual']); ?></td><td class="n"><?php echo $m($d['anual']); ?></td><td class="n"><?php echo $m($d['sdi']); ?></td><td class="n"><?php echo $m($d['sdiNuevo']); ?></td></tr><?php } ?>
        <tr class="tot"><td>Total</td><td class="n"><?php echo (int) $ST['empleados']; ?></td><td class="n"><?php echo (int) $ST['conAumento']; ?></td><td class="n"><?php echo $m($ST['sd']); ?></td><td class="n"><?php echo $m($ST['sdNuevo']); ?></td>
            <td class="n"><?php echo $m($ST['aumento']); ?></td><td class="n"><?php echo $pc($ST['pctAumento']); ?></td><td class="n"><?php echo $m($ST['mensual']); ?></td><td class="n"><?php echo $m($ST['anual']); ?></td>
            <td class="n"><?php echo $m($ST['sdi']); ?></td><td class="n"><?php echo $m($ST['sdiNuevo']); ?></td></tr>
    </table>
    <?php if ($ST['alMinimo'] || $ST['bajoMinimo'] || $ST['topados']) { ?><div style="margin-top:6px"><?php
        $av = array();
        if ($ST['alMinimo']) $av[] = (int) $ST['alMinimo'] . ' empleado(s) subidos al mínimo garantizado';
        if ($ST['bajoMinimo']) $av[] = '<b style="color:#a00">' . (int) $ST['bajoMinimo'] . ' empleado(s) quedarían por debajo del salario mínimo vigente en Microsip</b>';
        if ($ST['topados']) $av[] = (int) $ST['topados'] . ' con SDI topado a 25 UMA';
        echo implode(' · ', $av); ?></div><?php } ?>
    <?php } ?>
    <div class="nota">Simulación: no cambia ningún salario en Microsip. Nuevo SDI = nuevo salario × (1 + % de integración del empleado) + la parte variable que ya tiene en su SDI,
        con tope de 25 UMA<?php echo $SI['uma'] ? ' (UMA $' . number_format($SI['uma']['sd'], 2) . ' vigente desde ' . $fe($SI['uma']['fecha']) . ': tope $' . number_format($SI['topeSdi'], 2) . ')' : ''; ?>.
        El salario por hora guarda la proporción que tiene hoy. Costo mensual = aumento diario × 30.4 días; anual × 365 (solo salario, sin cuotas IMSS, INFONAVIT ni impuesto estatal).
        <?php echo $SI['minimoVigente'] ? 'Salario mínimo vigente en Microsip: $' . number_format($SI['minimoVigente']['sd'], 2) . ' desde ' . $fe($SI['minimoVigente']['fecha']) . '.' : ''; ?>
        El % de integración es el actual; si el empleado cumple años de antigüedad, Microsip lo recalcula al actualizar los porcentajes de integración.</div>
<?php } ?>
<?php /* =================== CONTRATOS LFT (vencidos / de los empleados) =================== */ if ($reporte === 'ctrvenc' || $reporte === 'ctremp') {
    $CL = $contratosLft; $CT = $contratos; $venc = $CL['vencidos'];
    $estTxt = array('B' => 'Baja', 'I' => 'Inactivo');
    $colEst = array('Vencido' => '#a00', 'Por vencer' => '#b36b00', 'Por iniciar' => '#555');
    $gruposCt = array();
    foreach ($CT as $c) $gruposCt[$porDepto ? (string) $c['departamento'] : ''][] = $c;
    if (!$CT) { ?><div class="nota" style="color:#a00"><?php echo $venc ? 'No hay contratos vencidos ni por vencer' : 'Ningún empleado tiene contratos LFT capturados'; ?><?php echo $grupoTexto ? ' en ' . $h($grupoTexto) : ''; ?>.</div><?php }
    if ($CT && !$o['soloTotales']) { $primero = true;
        foreach ($gruposCt as $g => $lista) {
            if ($porDepto) { ?><div class="grupo<?php echo !$primero && $o['paginaNueva'] ? ' salto' : ''; ?>">Departamento: <?php echo $h($g !== '' ? $g : '(sin departamento)'); ?></div><?php } ?>
    <table class="chica">
        <thead><tr><th style="width:55px">Número</th><th>Nombre</th><?php if (!$porDepto) { ?><th>Departamento</th><?php } ?><th>Puesto</th><th>Ingreso</th><th>Tipo de contrato</th>
            <th>Inicio</th><th>Fin</th><th class="n">Días</th><th class="n"><?php echo $venc ? 'Días vencido / por vencer' : 'Días restantes'; ?></th><th>Estado</th></tr></thead>
        <?php $ant = null; foreach ($lista as $c) { $mismo = !$venc && $ant === $c['numero']; $ant = $c['numero'];
            $rest = $c['restantes']; ?>
        <tr<?php echo $c['estatus'] !== 'A' ? ' style="color:#888"' : ''; ?>><td><?php echo $mismo ? '' : $h($c['numero']); ?></td>
            <td><?php echo $mismo ? '' : $h($c['nombre']) . (isset($estTxt[$c['estatus']]) ? ' (' . $estTxt[$c['estatus']] . ')' : ''); ?></td>
            <?php if (!$porDepto) { ?><td><?php echo $mismo ? '' : $h($c['departamento']); ?></td><?php } ?><td><?php echo $mismo ? '' : $h($c['puesto']); ?></td>
            <td><?php echo $mismo ? '' : $fe($c['ingreso']); ?></td><td><?php echo $h($c['tipo']); ?></td><td><?php echo $fe($c['inicio']); ?></td><td><?php echo $c['determinado'] ? $fe($c['fin']) : ''; ?></td>
            <td class="n"><?php echo $c['duracion'] === null ? '' : (int) $c['duracion']; ?></td>
            <td class="n"><?php echo $rest === null || $c['estado'] === 'Por iniciar' ? '' : ($rest < 0 ? 'vencido hace ' . (-$rest) : ($venc ? 'en ' . $rest : $rest)); ?></td>
            <td<?php echo isset($colEst[$c['estado']]) ? ' style="color:' . $colEst[$c['estado']] . ';font-weight:bold"' : ''; ?>><?php echo $h($c['estado']); ?></td></tr>
        <?php } ?>
        <tr class="tot"><td></td><td colspan="<?php echo $porDepto ? 9 : 10; ?>"><?php echo count($lista); ?> contrato(s)<?php echo $porDepto ? ' del departamento' : ''; ?></td></tr>
    </table>
    <?php $primero = false; } }
    if ($CT) { ?>
    <div class="sec<?php echo !$o['soloTotales'] && $o['paginaNueva'] ? ' salto' : ''; ?>">Resumen por tipo de contrato</div>
    <table class="chica" style="width:auto">
        <thead><tr><th>Tipo de contrato</th><th>Estado</th><th class="n">Contratos</th></tr></thead>
        <?php $tt = 0; foreach ($CL['resumen'] as $r) { $tt += $r['n']; ?><tr><td><?php echo $h($r['tipo']); ?></td><td><?php echo $h($r['estado']); ?></td><td class="n"><?php echo (int) $r['n']; ?></td></tr><?php } ?>
        <tr class="tot"><td colspan="2">Total (<?php echo (int) $CL['empleados']; ?> empleados)</td><td class="n"><?php echo $tt; ?></td></tr>
    </table>
    <?php } ?>
    <div class="nota">Contratos capturados en Microsip en el expediente del empleado (botón Contrato LFT). <?php echo $venc
        ? 'Solo se toma el último contrato de cada empleado y solo los de tiempo determinado (obra, temporada, prueba, capacitación inicial, tiempo determinado): si ya tiene un contrato más reciente, el anterior no aparece como vencido.'
        : 'Se listan todos los contratos de cada empleado, del más antiguo al más reciente; los de tiempo indeterminado no tienen fecha de fin.'; ?>
        Días = duración del contrato contando el día de inicio y el de fin; los días restantes se cuentan a partir del <?php echo $fe($CL['corte']); ?>.</div>
<?php } ?>
<?php /* =================== VIÁTICOS =================== */ if ($reporte === 'viaticos') {
    $VL = $viaticos; $VT = $viaTotales; $EV = NominaReportesModel::$estatusViatico; $MV = NominaReportesModel::$movtosViatico; $CV = NominaReportesModel::$comprobacionesViatico;
    if (!$VL) { ?><div class="nota" style="color:#a00">No hay viáticos en el período<?php echo $grupoTexto ? ' en ' . $h($grupoTexto) : ''; ?>.</div><?php }
    $gruposVia = array();
    foreach ($VL as $v) $gruposVia[$porDepto ? (string) $v['departamento'] : ''][] = $v;
    if ($VL && !$o['soloTotales']) { $primero = true;
        foreach ($gruposVia as $g => $lista) {
            if ($porDepto) { ?><div class="grupo<?php echo !$primero && $o['paginaNueva'] ? ' salto' : ''; ?>">Departamento: <?php echo $h($g !== '' ? $g : '(sin departamento)'); ?></div><?php } ?>
    <table class="chica">
        <thead><tr><th style="width:70px">Fecha</th><th style="width:55px">Número</th><th>Nombre</th><th>Descripción</th><th>Estatus</th><th class="n">Entregado</th><th class="n">Comprobado</th><th class="n">Por comprobar</th></tr></thead>
        <?php $tg = array('entregado' => 0, 'comprobado' => 0, 'saldo' => 0); foreach ($lista as $v) { foreach ($tg as $k => $x) $tg[$k] += $v[$k]; ?>
        <tr class="fila"><td><?php echo $fe($v['fecha']); ?></td><td><?php echo $h($v['numero']); ?></td><td><?php echo $h($v['nombre']); ?></td>
            <td><?php echo $h($v['descripcion']); ?><?php echo $v['uuid'] ? '<br><span style="color:#555">UUID ' . $h($v['uuid']) . '</span>' : ''; ?></td>
            <td><?php echo $h(isset($EV[$v['estatus']]) ? $EV[$v['estatus']] : $v['estatus']); ?></td>
            <td class="n"><?php echo $m($v['entregado']); ?></td><td class="n"><?php echo $m($v['comprobado']); ?></td><td class="n"><b><?php echo $m($v['saldo']); ?></b></td></tr>
        <?php foreach ($v['movimientos'] as $d) { ?>
        <tr style="color:#444"><td></td><td></td><td style="padding-left:16px"><?php echo $fe($d['fecha']); ?> <?php echo $h(isset($MV[$d['tipo']]) ? $MV[$d['tipo']] : $d['tipo']); ?><?php echo $d['comprobacion'] !== '' ? ' — ' . $h(isset($CV[$d['comprobacion']]) ? $CV[$d['comprobacion']] : $d['comprobacion']) : ''; ?></td>
            <td><?php echo $h(trim($d['referencia'] . ' ' . $d['observaciones'])); ?><?php echo $d['cfdi'] ? ' (en CFDI)' : ''; ?></td><td></td>
            <td class="n"><?php echo $d['tipo'] === 'E' ? $m($d['importe']) : ''; ?></td><td class="n"><?php echo $d['tipo'] !== 'E' ? $m($d['importe']) : ''; ?></td><td></td></tr>
        <?php } } ?>
        <tr class="tot"><td></td><td></td><td colspan="3"><?php echo $porDepto ? 'Total del departamento' : 'Total'; ?> (<?php echo count($lista); ?> viáticos)</td>
            <td class="n"><?php echo $m($tg['entregado']); ?></td><td class="n"><?php echo $m($tg['comprobado']); ?></td><td class="n"><?php echo $m($tg['saldo']); ?></td></tr>
    </table>
    <?php $primero = false; } }
    if ($VL) { ?>
    <div class="sec<?php echo !$o['soloTotales'] && $o['paginaNueva'] ? ' salto' : ''; ?>">Resumen</div>
    <table class="chica" style="width:auto">
        <tr><td>Viáticos</td><td class="n"><?php echo (int) $VT['n']; ?></td></tr>
        <tr><td>Entregado</td><td class="n"><?php echo $m($VT['entregado']); ?></td></tr>
        <?php foreach ($VT['porComprobacion'] as $k => $imp) { ?><tr><td style="padding-left:14px">Comprobado: <?php echo $h(isset($CV[$k]) ? $CV[$k] : ($k === '-' ? 'sin tipo' : $k)); ?></td><td class="n"><?php echo $m($imp); ?></td></tr><?php } ?>
        <tr class="tot"><td>Por comprobar</td><td class="n"><?php echo $m($VT['saldo']); ?></td></tr>
    </table>
    <?php } ?>
    <div class="nota">Viáticos capturados en Microsip con fecha dentro del período. Entregado = movimientos de entrega; comprobado = comprobaciones (facturas, devoluciones,
        descuentos o reembolsos); por comprobar = entregado − comprobado. El UUID es el del CFDI de la entrega.</div>
<?php } ?>
<?php /* =================== CFDI CANCELADOS DE VIÁTICOS =================== */ if ($reporte === 'cfdiviat') {
    $CVL = $cfdiViat; $CVT = $cfdiViatTot;
    if (!$CVL) { ?><div class="nota" style="color:#a00">No hay CFDI de viáticos cancelados en el período<?php echo $grupoTexto ? ' en ' . $h($grupoTexto) : ''; ?>.</div><?php }
    if ($CVL && !$o['soloTotales']) { ?>
    <table class="chica">
        <thead><tr><th style="width:70px">Fecha</th><th style="width:55px">Número</th><th>Nombre</th><th>RFC</th><th>Cancelación de</th><th>Descripción</th><th>UUID</th><th>Timbrado</th><th class="n">Importe</th></tr></thead>
        <?php $dep = null; foreach ($CVL as $c) {
            if ($porDepto && $dep !== $c['departamento']) { $dep = $c['departamento']; ?><tr><td colspan="9" class="grupo">Departamento: <?php echo $h($dep !== '' ? $dep : '(sin departamento)'); ?></td></tr><?php } ?>
        <tr><td><?php echo $fe($c['fecha']); ?></td><td><?php echo $h($c['numero']); ?></td><td><?php echo $h($c['nombre']); ?></td><td><?php echo $h($c['rfc']); ?></td>
            <td><?php echo $c['tipo'] === 'E' ? 'Entrega' : ($c['tipo'] === 'C' ? 'Comprobación' : $h($c['tipo'])); ?></td><td><?php echo $h($c['descripcion']); ?></td>
            <td><?php echo $h($c['uuid']); ?></td><td><?php echo $fe($c['timbrado']); ?></td><td class="n"><?php echo $m($c['importe']); ?></td></tr>
        <?php } ?>
        <tr class="tot"><td></td><td colspan="7">Total (<?php echo (int) $CVT['n']; ?> cancelaciones)</td><td class="n"><?php echo $m($CVT['importe']); ?></td></tr>
    </table>
    <?php } elseif ($CVL) { ?><div class="sec">Resumen</div><div><?php echo (int) $CVT['n']; ?> cancelaciones por <?php echo $m($CVT['importe']); ?></div><?php } ?>
    <div class="nota">Cancelaciones de entregas o comprobaciones de viáticos registradas en Microsip con fecha dentro del período, con el UUID del timbre cancelado.</div>
<?php } ?>
<?php /* =================== ACTUALIZAR PORCENTAJES DE INTEGRACIÓN (vista previa) =================== */ if ($reporte === 'pctinteg') {
    $IL = $integracion; $IO = $intOpc; $IT = $IO['totales'];
    $p3 = function ($v) { return $v === null ? '' : number_format((float) $v, 3); };
    $gruposInt = array();
    foreach ($IL as $x) $gruposInt[$porDepto ? (string) $x['departamento'] : ''][] = $x;
    if (!$IL) { ?><div class="nota" style="color:#060"><?php echo $IO['soloCambios'] ? 'Todos los empleados tienen el porcentaje de integración que les corresponde.' : 'No hay empleados.'; ?></div><?php }
    if ($IL && !$o['soloTotales']) { $primero = true;
        foreach ($gruposInt as $g => $lista) {
            if ($porDepto) { ?><div class="grupo<?php echo !$primero && $o['paginaNueva'] ? ' salto' : ''; ?>">Departamento: <?php echo $h($g !== '' ? $g : '(sin departamento)'); ?></div><?php } ?>
    <table class="chica">
        <thead><tr><th style="width:55px">Número</th><th>Nombre</th><th>Ingreso</th><th class="n">Años</th><th class="n">Año en curso</th><th class="n">Vac.</th><th class="n">Prima</th><th class="n">Aguin.</th>
            <th class="n">% actual</th><th class="n">% nuevo</th><th class="n">Salario diario</th><th class="n">SDI actual</th><th class="n">SDI nuevo</th><th class="n">Diferencia</th><th>Le corresponde desde</th><th>Observaciones</th></tr></thead>
        <?php $dg = 0; foreach ($lista as $x) { $dg += $x['cambia'] ? $x['dif'] : 0; ?>
        <tr<?php echo !$x['cambia'] ? ' style="color:#888"' : ''; ?>><td><?php echo $h($x['numero']); ?></td><td><?php echo $h($x['nombre']); ?><?php echo $x['estatus'] !== 'A' ? ' (inactivo)' : ''; ?></td>
            <td><?php echo $fe($x['ingreso']); ?></td><td class="n"><?php echo (int) $x['anios']; ?></td><td class="n"><?php echo (int) $x['curso']; ?></td>
            <td class="n"><?php echo $u($x['vac']); ?></td><td class="n"><?php echo $x['prima'] === null ? '' : $u($x['prima']) . '%'; ?></td><td class="n"><?php echo $u($x['agui']); ?></td>
            <td class="n"><?php echo $p3($x['pct']); ?></td><td class="n"><?php echo $x['cambia'] ? '<b>' . $p3($x['pctNuevo']) . '</b>' : $p3($x['pctNuevo']); ?></td>
            <td class="n"><?php echo $m($x['sd']); ?></td><td class="n"><?php echo $m($x['sdi']); ?></td><td class="n"><?php echo $x['cambia'] ? '<b>' . $m($x['sdiNuevo']) . '</b>' : $m($x['sdiNuevo']); ?></td>
            <td class="n"><?php echo $x['cambia'] && $x['dif'] != 0 ? $m($x['dif']) : ''; ?></td><td><?php echo $x['cambia'] ? $fe($x['desde']) : ''; ?></td><td><?php echo $h(implode(', ', $x['obs'])); ?></td></tr>
        <?php } ?>
        <tr class="tot"><td></td><td colspan="12"><?php echo $porDepto ? 'Total del departamento' : 'Total'; ?> (<?php echo count($lista); ?> empleados)</td><td class="n"><?php echo $m($dg); ?></td><td colspan="2"></td></tr>
    </table>
    <?php $primero = false; } } ?>
    <div class="sec<?php echo !$o['soloTotales'] && $o['paginaNueva'] ? ' salto' : ''; ?>">Resumen</div>
    <table class="chica" style="width:auto">
        <tr><td>Empleados revisados</td><td class="n"><?php echo (int) $IT['revisados']; ?></td></tr>
        <tr><td>Con porcentaje por actualizar</td><td class="n"><b><?php echo (int) $IT['cambian']; ?></b></td></tr>
        <tr><td style="padding-left:14px">suben</td><td class="n"><?php echo (int) $IT['suben']; ?></td></tr>
        <tr><td style="padding-left:14px">bajan</td><td class="n"><?php echo (int) $IT['bajan']; ?></td></tr>
        <?php if ($IT['sinTabla']) { ?><tr><td>Sin tabla de antigüedades</td><td class="n"><?php echo (int) $IT['sinTabla']; ?></td></tr><?php } ?>
        <?php if ($IT['topados']) { ?><tr><td>SDI topado a 25 UMA</td><td class="n"><?php echo (int) $IT['topados']; ?></td></tr><?php } ?>
        <tr class="tot"><td>Diferencia diaria de SDI (los que cambian)</td><td class="n"><?php echo $m($IT['difSdi']); ?></td></tr>
    </table>
    <div class="nota">Vista previa: no cambia nada en Microsip. % de integración = (días de aguinaldo + días de vacaciones × prima vacacional) ÷ 365, con los días del año de servicio
        en curso al <?php echo $fe($IO['corte']); ?> según la tabla de antigüedades del empleado, truncado a 3 decimales como lo guarda Microsip. SDI nuevo = salario diario × (1 + % nuevo)
        + la parte variable que ya trae<?php echo $IO['uma'] ? ', con tope de 25 UMA ($' . number_format($IO['topeSdi'], 2) . ')' : ''; ?>. "Le corresponde desde" es el aniversario en que el empleado entró al renglón de la tabla
        que le toca (si la tabla se cambió después, como con la reforma de vacaciones de 2023, cuenta desde ese cambio); el aviso de modificación al IMSS va dentro de los 5 días hábiles siguientes. Para aplicarlo, en Microsip:
        Herramientas &gt; Actualizar porcentajes de integración.</div>
<?php } ?>
<?php /* =================== EXPORTAR INFORMACIÓN PARA EL IDSE (lista) =================== */ if ($reporte === 'idse') {
    $IL = $idse; $conAviso = 0; $porMov = array(); $regsIdse = array();
    foreach ($IL as $x) { if ($x['avisos']) $conAviso++; $porMov[$x['movimientoNombre']] = (isset($porMov[$x['movimientoNombre']]) ? $porMov[$x['movimientoNombre']] : 0) + 1; $regsIdse[$x['registro']] = true; }
    if (!$IL) { ?><div class="nota" style="color:#a00">No hay movimientos afiliatorios en el período<?php echo $grupoTexto ? ' en ' . $h($grupoTexto) : ''; ?>.</div><?php }
    if ($IL) { ?>
    <form method="post" action="<?php echo site_url('NominaEntorno/reporte'); ?>" style="margin:4px 0 10px">
        <?php foreach ($postOriginal as $k => $v) if (!is_array($v) && $k !== 'vistaIdse') { ?><input type="hidden" name="<?php echo $h($k); ?>" value="<?php echo $h($v); ?>"><?php } ?>
        <input type="hidden" name="descargarIdse" value="1">
        <button type="submit" style="font-family:Tahoma;font-size:12px">&#11015; Descargar archivo para el IDSE<?php echo count($regsIdse) > 1 ? ' (ZIP, uno por registro patronal)' : ''; ?></button>
        <?php if ($conAviso) { ?><span style="color:#a00;margin-left:8px"><?php echo $conAviso; ?> movimiento(s) con avisos: corrígelos en Microsip o el IDSE los rechazará.</span><?php } ?>
    </form>
    <?php if (!$o['soloTotales']) { $reg = null; ?>
    <table class="chica">
        <thead><tr><th>Fecha</th><th style="width:55px">Número</th><th>Nombre</th><th>NSS</th><th>CURP</th><th>Movimiento</th><th class="n">SBC</th><th>UMF</th><th>Causa de baja</th><th>Avisos</th></tr></thead>
        <?php foreach ($IL as $x) { if ($reg !== $x['registro']) { $reg = $x['registro']; ?><tr><td colspan="10" class="grupo">Registro patronal: <?php echo $h($reg !== '' ? $reg : '(sin registro)'); ?></td></tr><?php } ?>
        <tr><td><?php echo $fe($x['fecha']); ?></td><td><?php echo $h($x['numero']); ?></td><td><?php echo $h($x['nombre']); ?></td><td><?php echo $h($x['nss']); ?></td><td><?php echo $h($x['curp']); ?></td>
            <td><?php echo $h($x['movimiento'] . ' ' . $x['movimientoNombre']); ?></td><td class="n"><?php echo $x['movimiento'] === '02' ? '' : $m($x['sbc']) . ($x['topado'] ? '*' : ''); ?></td>
            <td><?php echo $x['movimiento'] === '08' ? $h($x['umf']) : ''; ?></td><td><?php echo $h($x['causaNombre']); ?></td><td style="color:#a00"><?php echo $h(implode(', ', $x['avisos'])); ?></td></tr>
        <?php } ?>
    </table>
    <?php } ?>
    <div class="sec">Resumen</div>
    <table class="chica" style="width:auto">
        <?php foreach ($porMov as $k => $n) { ?><tr><td><?php echo $h($k); ?></td><td class="n"><?php echo (int) $n; ?></td></tr><?php } ?>
        <tr class="tot"><td>Total de movimientos</td><td class="n"><?php echo count($IL); ?></td></tr>
        <?php if ($conAviso) { ?><tr><td style="color:#a00">Con avisos</td><td class="n" style="color:#a00"><?php echo $conAviso; ?></td></tr><?php } ?>
    </table>
    <?php } ?>
    <div class="nota">Movimientos afiliatorios capturados en Microsip con fecha en el período: altas y reingresos (08), modificaciones de salario (07) y bajas (02); el cambio de registro
        patronal sale como baja en el anterior y reingreso en el nuevo. SBC = salario integrado del movimiento (* = topado a 25 UMA). El archivo sigue el formato DISPMAG del IMSS
        (168 posiciones por renglón, ANSI): <b>todavía no se ha comparado con un archivo generado por Microsip</b>, revísalo con el IDSE antes de enviarlo. Nombres en mayúsculas
        y sin acentos; el tipo de trabajador sale permanente (1) si el contrato es de planta y eventual (2) si no.</div>
<?php } ?>
</div>
</body></html>
