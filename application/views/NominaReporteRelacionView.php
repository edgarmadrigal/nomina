<?php
/**
 * Vista previa de los reportes de la nómina con formato de Microsip (datos de NominaReportesModel::listado):
 *   moneda     = Desglose de moneda (pagos en efectivo, por denominación)
 *   pagos      = Relación de pagos de nómina (neto por empleado, forma de pago, banco/cuenta/cheque, firma)
 *   relaciones = Relaciones de la nómina (por concepto: empleados con unidades e importe)
 *   aguinaldo  = Determinación de los días de aguinaldo (NominaReportesModel::determinacionAguinaldo)
 */
$m = function ($v) { return $v === null || $v === '' ? '' : number_format((float) $v, 2); };
$u = function ($v) { return (float) $v == 0 ? '' : rtrim(rtrim(number_format((float) $v, 2), '0'), '.'); };
$fe = function ($v) { return $v ? date('d/m/Y', strtotime($v)) : ''; };
$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$tipos = array('N' => 'Ordinaria', 'A' => 'Aguinaldo', 'L' => 'Liquidación', 'R' => 'Reparto de utilidades', 'I' => 'Indemnización');
$formas = array('E' => 'Efectivo', 'C' => 'Cheque', 'T' => 'Transferencia');
$titulos = array('moneda' => 'Desglose de moneda', 'pagos' => 'Relación de pagos de nómina', 'relaciones' => 'Relaciones de la nómina',
    'aguinaldo' => 'Determinación de los días de aguinaldo');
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
            <div>Nómina <?php echo $h(isset($tipos[$n['tipo']]) ? $tipos[$n['tipo']] : $n['tipo']); ?> <?php echo $h($n['frecuencia']); ?>
                <?php if ($n['del']) { ?>del <?php echo $fe($n['del']); ?> al <?php echo $fe($n['al']); ?><?php } ?></div>
            <?php if ($grupoTexto) { ?><div><?php echo $h($grupoTexto); ?></div><?php } ?></div>
        <div style="text-align:right">Fecha de pago: <b><?php echo $fe($n['pago']); ?></b><br>Impreso: <?php echo date('d/m/Y H:i'); ?></div>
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

/* =================== RELACIONES DE LA NÓMINA =================== */ if ($reporte === 'relaciones') {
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
    if (!$porConcepto) { ?><div>Ningún empleado tiene <?php echo $o['concepto'] !== '' ? 'ese concepto' : 'conceptos'; ?> en esta nómina.</div><?php }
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
</div>
</body></html>
