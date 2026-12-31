<?php
defined('BASEPATH') OR exit('No direct script access allowed');
/** Listado y recibos de una nómina guardada (NominaCalculo/imprimir/ID). $nomina, $pagos */
$m = function ($v) { return number_format((float) $v, 2); };
$e = function ($v) { return html_escape((string) $v); };
$fecha = function ($v) { $t = strtotime(substr((string) $v, 0, 10)); return $t ? date('d/m/Y', $t) : ''; };
$cerrada = $nomina['estatus'] === 'C';
// Totales por concepto
$porConcepto = array();
foreach ($pagos as $p) foreach ($p['det'] as $d) {
    $k = $d['naturaleza'] . '|' . $d['clave'];
    if (!isset($porConcepto[$k])) $porConcepto[$k] = array('nat' => $d['naturaleza'], 'clave' => $d['clave'], 'nombre' => $d['nombre'], 'n' => 0, 'importe' => 0, 'gravable' => 0, 'exento' => 0);
    if (abs((float) $d['importe']) < 0.005) continue;
    $porConcepto[$k]['n']++; $porConcepto[$k]['importe'] += $d['importe']; $porConcepto[$k]['gravable'] += $d['gravable']; $porConcepto[$k]['exento'] += $d['exento'];
}
ksort($porConcepto);
$titulo = $nomina['empresa'] . ' · Nómina del ' . $fecha($nomina['fechaInicial']) . ' al ' . $fecha($nomina['fechaFinal']) . ' · pago ' . $fecha($nomina['fechaPago']);
?><!DOCTYPE html>
<html lang="es"><head><meta charset="utf-8"><title><?php echo $e('Nómina ' . $titulo); ?></title>
<style>
body { font-family: Arial, sans-serif; font-size: 11px; margin: 16px; color: #222; }
h2 { font-size: 15px; margin: 0 0 4px; } h3 { font-size: 13px; margin: 14px 0 4px; }
table { border-collapse: collapse; width: 100%; } th, td { border: 1px solid #bbb; padding: 2px 5px; } th { background: #eee; }
td.n { text-align: right; white-space: nowrap; } .muted { color: #777; }
.marca { display: inline-block; padding: 1px 6px; border-radius: 3px; font-weight: bold; color: #fff; background: <?php echo $cerrada ? '#2e7d32' : '#e65100'; ?>; }
.recibo { border: 1px solid #555; padding: 8px; margin: 10px 0; page-break-inside: avoid; }
.recibo .cols { display: flex; gap: 10px; } .recibo .cols > div { flex: 1; }
.recibo table td, .recibo table th { border: 0; border-bottom: 1px solid #ddd; }
.firma { margin-top: 24px; border-top: 1px solid #333; width: 260px; text-align: center; padding-top: 2px; }
.noimp { margin-bottom: 10px; }
@media print { .noimp { display: none; } body { margin: 0; } .salto { page-break-before: always; } }
</style></head><body>
<div class="noimp"><button onclick="window.print()">Imprimir</button>
    <label><input type="checkbox" checked onchange="document.getElementById('recibos').style.display = this.checked ? '' : 'none'"> Con recibos</label></div>

<h2><?php echo $e($titulo); ?></h2>
<div><span class="marca"><?php echo $cerrada ? 'CERRADA' : 'ABIERTA (puede cambiar)'; ?></span>
    <span class="muted">· <?php echo (int) $nomina['empleados']; ?> empleados · entradas: <?php echo $nomina['fuente'] === 'sistema' ? 'del sistema' : 'las de Microsip'; ?>
    · guardada <?php echo $e(substr((string) $nomina['fecha'], 0, 16)); ?><?php echo $cerrada ? ' · cerrada ' . $e(substr((string) $nomina['fechaCierre'], 0, 16)) : ''; ?></span></div>

<h3>Listado</h3>
<table><thead><tr><th>Núm.</th><th>Nombre</th><th>SD</th><th>Días</th><th>Vac.</th><th>Faltas</th><th>H. extra</th><th>Percepciones</th><th>Retenciones</th><th>Neto</th></tr></thead><tbody>
<?php $t = array(0, 0, 0); foreach ($pagos as $p): $t[0] += $p['percep']; $t[1] += $p['reten']; $t[2] += $p['neto']; ?>
<tr><td><?php echo $e($p['numero']); ?></td><td><?php echo $e($p['nombre']); ?></td><td class="n"><?php echo $m($p['sd']); ?></td><td class="n"><?php echo (float) $p['diasTrab']; ?></td>
    <td class="n"><?php echo (float) $p['diasVac'] ?: ''; ?></td><td class="n"><?php echo (float) $p['faltas'] ?: ''; ?></td><td class="n"><?php echo (float) $p['horasExt'] ?: ''; ?></td>
    <td class="n"><?php echo $m($p['percep']); ?></td><td class="n"><?php echo $m($p['reten']); ?></td><td class="n"><b><?php echo $m($p['neto']); ?></b></td></tr>
<?php endforeach; ?>
<tr><th colspan="7" style="text-align:right">Totales</th><th class="n"><?php echo $m($t[0]); ?></th><th class="n"><?php echo $m($t[1]); ?></th><th class="n"><?php echo $m($t[2]); ?></th></tr>
</tbody></table>

<h3>Por concepto</h3>
<table style="width:auto"><thead><tr><th>Tipo</th><th>Clave</th><th>Concepto</th><th>Empleados</th><th>Importe</th><th>Gravable</th><th>Exento</th></tr></thead><tbody>
<?php foreach ($porConcepto as $c): if (!$c['n']) continue; ?>
<tr><td><?php echo $c['nat'] === 'P' ? 'Percepción' : 'Retención'; ?></td><td><?php echo $e($c['clave']); ?></td><td><?php echo $e($c['nombre']); ?></td><td class="n"><?php echo $c['n']; ?></td>
    <td class="n"><?php echo $m($c['importe']); ?></td><td class="n"><?php echo $c['nat'] === 'P' ? $m($c['gravable']) : ''; ?></td><td class="n"><?php echo $c['nat'] === 'P' ? $m($c['exento']) : ''; ?></td></tr>
<?php endforeach; ?>
</tbody></table>

<div id="recibos">
<?php foreach ($pagos as $i => $p):
    $per = array(); $ret = array();
    foreach ($p['det'] as $d) { if (abs((float) $d['importe']) < 0.005) continue; if ($d['naturaleza'] === 'P') $per[] = $d; else $ret[] = $d; } ?>
<div class="recibo<?php echo $i === 0 ? ' salto' : ''; ?>">
    <div><b><?php echo $e($nomina['empresa']); ?></b> · Recibo de nómina del <?php echo $fecha($nomina['fechaInicial']); ?> al <?php echo $fecha($nomina['fechaFinal']); ?> · pago <?php echo $fecha($nomina['fechaPago']); ?></div>
    <div><b><?php echo $e($p['numero']); ?></b> <?php echo $e($p['nombre']); ?> · SD <?php echo $m($p['sd']); ?> · SBC <?php echo $m($p['sbc']); ?>
        · días <?php echo (float) $p['diasTrab']; ?><?php echo (float) $p['diasVac'] ? ' · vacaciones ' . (float) $p['diasVac'] : ''; ?><?php echo (float) $p['faltas'] ? ' · faltas ' . (float) $p['faltas'] : ''; ?><?php echo (float) $p['horasExt'] ? ' · horas extra ' . (float) $p['horasExt'] : ''; ?></div>
    <div class="cols">
        <div><table><thead><tr><th style="text-align:left">Percepciones</th><th></th></tr></thead><tbody>
        <?php foreach ($per as $d): ?><tr><td><?php echo $e($d['clave'] . ' ' . $d['nombre']); ?></td><td class="n"><?php echo $m($d['importe']); ?></td></tr><?php endforeach; ?>
        <tr><th style="text-align:right">Total</th><th class="n"><?php echo $m($p['percep']); ?></th></tr></tbody></table></div>
        <div><table><thead><tr><th style="text-align:left">Deducciones</th><th></th></tr></thead><tbody>
        <?php foreach ($ret as $d): ?><tr><td><?php echo $e($d['clave'] . ' ' . $d['nombre']); ?></td><td class="n"><?php echo $m($d['importe']); ?></td></tr><?php endforeach; ?>
        <tr><th style="text-align:right">Total</th><th class="n"><?php echo $m($p['reten']); ?></th></tr></tbody></table></div>
    </div>
    <div style="display:flex; justify-content:space-between; align-items:flex-end;">
        <div class="firma">Recibí de conformidad</div>
        <div style="font-size:13px;"><b>Neto a pagar: $<?php echo $m($p['neto']); ?></b></div>
    </div>
</div>
<?php endforeach; ?>
</div>
</body></html>
