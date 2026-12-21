<?php
/** Vista previa del "Listado de la nómina" (formato de Microsip Nómina). Datos: NominaReportesModel::listado */
$m = function ($v) { return $v === null || $v === '' ? '' : number_format((float) $v, 2); };
$u = function ($v) { return (float) $v == 0 ? '' : rtrim(rtrim(number_format((float) $v, 2), '0'), '.'); };
$fe = function ($v) { return $v ? date('d/m/Y', strtotime($v)) : ''; };
$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$tipos = array('N' => 'Ordinaria', 'A' => 'Aguinaldo', 'L' => 'Liquidación', 'R' => 'Reparto de utilidades', 'I' => 'Indemnización');
$formas = array('E' => 'Efectivo', 'C' => 'Cheque', 'T' => 'Transferencia');
$ramos = array('EM_CUOTA_FIJA' => 'Enf. y mat. cuota fija', 'EM_EXCEDENTE' => 'Enf. y mat. excedente', 'EM_DINERO' => 'Enf. y mat. prestaciones en dinero',
    'EM_PENSIONADOS' => 'Enf. y mat. gastos médicos pensionados', 'INVALIDEZ_VIDA' => 'Invalidez y vida', 'GUARDERIAS' => 'Guarderías y prestaciones sociales',
    'RIESGO_TRABAJO' => 'Riesgo de trabajo', 'RETIRO' => 'Retiro', 'CESANTIA_VEJEZ' => 'Cesantía en edad avanzada y vejez', 'INFONAVIT' => 'INFONAVIT');
$o = $opciones; $n = $nomina;
$porDepto = $o['orden'] === 'departamento';
$titulo = 'Listado de la nómina';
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
    td, th { padding: 0 4px; vertical-align: top; white-space: nowrap; }
    th { text-align: left; border-bottom: 1px solid #000; font-weight: bold; }
    .n { text-align: right; }
    .emp-blq { border-bottom: 1px dashed #777; padding: 4px 0 6px; page-break-inside: avoid; }
    .emp-cab td { font-weight: bold; }
    .emp-dat td { color: #222; }
    .dos { display: flex; gap: 20px; margin-top: 2px; }
    .dos > div { flex: 1; }
    .tot td { border-top: 1px solid #000; font-weight: bold; }
    .grupo { font-weight: bold; font-size: 12px; background: #eee; padding: 3px 4px; margin-top: 10px; border-top: 1px solid #000; border-bottom: 1px solid #000; }
    .sec { font-weight: bold; font-size: 12px; margin: 16px 0 4px; border-bottom: 2px solid #000; }
    .salto { page-break-before: always; }
    .neto { font-weight: bold; }
    .nota { font-family: Tahoma, Arial; font-size: 10px; color: #555; margin-top: 10px; }
    @media print {
        body { background: #fff; }
        .barra { display: none; }
        .hoja { width: auto; margin: 0; padding: 0; box-shadow: none; }
        @page { size: letter; margin: 12mm 10mm; }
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

<?php if (!$o['soloTotales']) {
    $grupoAct = null; $sub = null; $primero = true;
    $cierraGrupo = function ($nombre, $s) use ($m, $h) {
        if ($s === null) return;
        echo '<table><tr class="tot"><td>Total ' . $h($nombre ?: 'Sin departamento') . ' (' . $s['n'] . ' empleados)</td><td class="n">Percepciones ' . $m($s['p']) .
            '</td><td class="n">Deducciones ' . $m($s['d']) . '</td><td class="n">Neto ' . $m($s['p'] - $s['d']) . '</td></tr></table>';
    };
    foreach ($empleados as $i => $e) {
        if ($porDepto && $e['departamento'] !== $grupoAct) {
            if (!$primero) $cierraGrupo($grupoAct, $sub);
            echo '<div class="grupo' . (!$primero && $o['paginaNueva'] ? ' salto' : '') . '">Departamento: ' . $h($e['departamento'] ?: 'Sin departamento') . '</div>';
            $grupoAct = $e['departamento']; $sub = array('n' => 0, 'p' => 0, 'd' => 0);
        }
        $salto = !$porDepto && $o['paginaNueva'] && !$primero;
        $primero = false;
        if ($sub !== null) { $sub['n']++; $sub['p'] += $e['percepciones']; $sub['d'] += $e['deducciones']; } ?>
    <div class="emp-blq<?php echo $salto ? ' salto' : ''; ?>">
        <table>
            <tr class="emp-cab"><td style="width:70px"><?php echo $h($e['numero']); ?></td><td><?php echo $h($e['nombre']); ?></td>
                <td>RFC: <?php echo $h($e['rfc']); ?></td><td>IMSS: <?php echo $h($e['imss']); ?></td><td>CURP: <?php echo $h($e['curp']); ?></td></tr>
        </table>
        <table class="emp-dat"><tr>
            <td><?php echo $h($e['departamento']); ?> / <?php echo $h($e['puesto']); ?></td>
            <td>S.D. <?php echo $m($e['sd']); ?></td><td>S.D.I. <?php echo $m($e['sdi']); ?></td>
            <td>Días <?php echo $u($e['dias']); ?></td><?php if ($e['faltas']) { ?><td>Faltas <?php echo $u($e['faltas']); ?></td><?php } ?>
            <?php if ($e['diasIncap']) { ?><td>Incap. <?php echo $u($e['diasIncap']); ?></td><?php } ?>
            <?php if ($e['diasVac']) { ?><td>Vac. <?php echo $u($e['diasVac']); ?></td><?php } ?>
            <?php if ($e['horasExtra']) { ?><td>H.extra <?php echo $u($e['horasExtra']); ?></td><?php } ?>
            <td><?php echo $h(isset($formas[$e['formaPago']]) ? $formas[$e['formaPago']] : $e['formaPago']); ?></td>
            <?php if ($e['timbrado']) { ?><td>Timbrado</td><?php } ?>
        </tr></table>
        <?php if ($o['conceptos']) { ?>
        <div class="dos">
            <?php foreach (array('detPercepciones' => 'Percepciones', 'detDeducciones' => 'Deducciones') as $campo => $t) { ?>
            <div><table>
                <tr><th style="width:40px">Clave</th><th><?php echo $t; ?></th><th class="n">Unidades</th><th class="n">Importe</th></tr>
                <?php foreach ($e[$campo] as $c) { ?>
                <tr><td><?php echo $h($c['clave']); ?></td><td><?php echo $h($c['concepto']); ?></td><td class="n"><?php echo $u($c['unidades']); ?></td><td class="n"><?php echo $m($c['importe']); ?></td></tr>
                <?php } ?>
            </table></div>
            <?php } ?>
        </div>
        <?php } ?>
        <table><tr class="tot"><td>Total percepciones <?php echo $m($e['percepciones']); ?></td><td>Total deducciones <?php echo $m($e['deducciones']); ?></td>
            <td class="n neto">Neto a pagar <?php echo $m($e['neto']); ?></td></tr></table>
        <?php if (!empty($e['moneda'])) { ?><div>Moneda: <?php $x = array(); foreach ($e['moneda'] as $dn => $c) $x[] = $c . ' × $' . $dn; echo $h(implode(',  ', $x)); ?></div><?php } ?>
    </div>
<?php }
    if ($porDepto) $cierraGrupo($grupoAct, $sub);
} ?>

    <div class="sec<?php echo !$o['soloTotales'] && $o['paginaNueva'] ? ' salto' : ''; ?>">Totales de la nómina</div>
    <table style="width:auto">
        <tr><td>Empleados</td><td class="n"><b><?php echo (int) $totales['empleados']; ?></b></td></tr>
        <tr><td>Total de percepciones</td><td class="n"><?php echo $m($totales['percepciones']); ?></td></tr>
        <tr><td>&nbsp;&nbsp;Gravables</td><td class="n"><?php echo $m($totales['gravable']); ?></td></tr>
        <tr><td>&nbsp;&nbsp;Exentas</td><td class="n"><?php echo $m($totales['exento']); ?></td></tr>
        <?php if ($totales['especie'] != 0) { ?><tr><td>&nbsp;&nbsp;En especie</td><td class="n"><?php echo $m($totales['especie']); ?></td></tr><?php } ?>
        <tr><td>Total de deducciones</td><td class="n"><?php echo $m($totales['deducciones']); ?></td></tr>
        <tr class="tot"><td>Neto a pagar</td><td class="n"><?php echo $m($totales['neto']); ?></td></tr>
    </table>

    <div class="sec">Totales por concepto</div>
    <table>
        <tr><th style="width:50px">Clave</th><th>Concepto</th><th class="n">Empleados</th><th class="n">Unidades</th><th class="n">Gravable</th><th class="n">Exento</th><th class="n">Importe</th></tr>
        <?php foreach (array('P' => 'Percepciones', 'R' => 'Deducciones') as $nat => $t) { $s = 0; ?>
        <tr><td colspan="7" style="font-weight:bold; padding-top:6px"><?php echo $t; ?></td></tr>
        <?php foreach ($conceptos as $c) { if ($c['naturaleza'] !== $nat) continue; $s += $c['importe'];
            $exento = $nat === 'P' && abs($c['exento']) >= 0.005; ?>
        <tr><td><?php echo $h($c['clave']); ?></td><td><?php echo $h($c['concepto']); ?></td><td class="n"><?php echo (int) $c['empleados']; ?></td>
            <td class="n"><?php echo $u($c['unidades']); ?></td><td class="n"><?php echo $exento ? $m($c['gravable']) : ''; ?></td>
            <td class="n"><?php echo $exento ? $m($c['exento']) : ''; ?></td><td class="n"><?php echo $m($c['importe']); ?></td></tr>
        <?php } ?>
        <tr class="tot"><td></td><td>Total <?php echo strtolower($t); ?></td><td colspan="4"></td><td class="n"><?php echo $m($s); ?></td></tr>
        <?php } ?>
    </table>

<?php if ($moneda) { ?>
    <div class="sec">Desglose de moneda (pagos en efectivo)</div>
    <?php if (!$moneda['empleados']) { ?><div>No hay pagos en efectivo en esta nómina.</div><?php } else { ?>
    <table style="width:auto">
        <tr><th>Denominación</th><th class="n">Piezas</th><th class="n">Importe</th></tr>
        <?php foreach ($moneda['denominaciones'] as $dn => $c) { if (!$c) continue; ?>
        <tr><td>$ <?php echo $m($dn); ?></td><td class="n"><?php echo (int) $c; ?></td><td class="n"><?php echo $m($c * (float) $dn); ?></td></tr>
        <?php } ?>
        <tr class="tot"><td><?php echo (int) $moneda['empleados']; ?> empleados</td><td></td><td class="n"><?php echo $m($moneda['total']); ?></td></tr>
    </table>
    <div class="nota">Las percepciones en especie no se incluyen. Los centavos menores a $0.50 no se desglosan.</div>
    <?php } ?>
<?php } ?>

<?php if ($obligaciones) { $ob = $obligaciones; ?>
    <div class="sec">Obligaciones patronales</div>
    <table style="width:auto">
        <tr><th>Concepto</th><th class="n">Cuota patronal</th><th class="n">Cuota obrera</th></tr>
        <?php foreach ($ramos as $k => $t) { if (!isset($ob['detalle'][$k])) continue; $r = $ob['detalle'][$k]; ?>
        <tr><td><?php echo $h($t); ?></td><td class="n"><?php echo $m($r['patron']); ?></td><td class="n"><?php echo $m($r['obrero']); ?></td></tr>
        <?php } ?>
        <?php if ($ob['cuotaObreraPatron'] > 0) { ?><tr><td>Cuota obrera a cargo del patrón por salario mínimo (incluida abajo)</td><td class="n"><?php echo $m($ob['cuotaObreraPatron']); ?></td><td></td></tr><?php } ?>
        <tr class="tot"><td>Seguro social (IMSS)</td><td class="n"><?php echo $m($ob['IMSS']); ?></td><td></td></tr>
        <tr><td><b>SAR (retiro, cesantía y vejez)</b></td><td class="n"><b><?php echo $m($ob['RCV']); ?></b></td><td></td></tr>
        <tr><td><b>INFONAVIT</b></td><td class="n"><b><?php echo $m($ob['INFONAVIT']); ?></b></td><td></td></tr>
        <tr><td><b>Impuesto estatal sobre nóminas</b> (<?php echo $m($ob['pctEstatal']); ?>% sobre <?php echo $m($ob['baseEstatal']); ?>)</td>
            <td class="n"><b><?php echo $ob['ESTATAL'] === null ? 'por tabla' : $m($ob['ESTATAL']); ?></b></td><td></td></tr>
        <tr class="tot"><td>Total de obligaciones patronales</td><td class="n"><?php echo $m($ob['IMSS'] + $ob['RCV'] + $ob['INFONAVIT'] + (float) $ob['ESTATAL']); ?></td><td></td></tr>
    </table>
    <div class="nota">Calculadas con las bases de cotización de cada pago y las preferencias de la empresa en Microsip (prima de riesgo del registro patronal, tasa del impuesto estatal).</div>
<?php } ?>
</div>
</body></html>
