<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Reportes de la nómina con el formato de Microsip Nómina (menú Reportes del entorno, controllers/NominaEntorno.php).
 * Por ahora leen la nómina calculada en el Microsip de la empresa (solo consulta).
 */
class NominaReportesModel extends CI_Model {

    /** Denominaciones del desglose de moneda (pesos). */
    public static $denominaciones = array(1000, 500, 200, 100, 50, 20, 10, 5, 2, 1, 0.5);

    public function __construct()
    {
        parent::__construct();
        $this->load->model('NominaModel');
    }

    private function oq($empresa, $sql) { return $this->NominaModel->openquery($empresa, $sql); }

    private static function f($v)
    {
        if ($v instanceof DateTime) return $v->format('Y-m-d');
        return $v === null ? null : substr((string) $v, 0, 10);
    }

    private static function t($v) { return is_string($v) ? rtrim($v) : $v; }

    /** Datos para el diálogo "Datos para la impresión": nóminas, grupos de empleados. */
    public function opciones($empresa)
    {
        $sel = "n.NOMINA_ID AS ID, n.FECHA_PAGO AS FP, n.FECHA_INICIAL AS FI, n.FECHA_FINAL AS FF, n.TIPO_NOM AS TN, " .
            "f.NOMBRE AS FREC, (SELECT COUNT(*) FROM PAGOS_NOMINA p WHERE p.NOMINA_ID = n.NOMINA_ID) AS PAGOS " .
            "FROM NOMINAS n LEFT JOIN FRECUENCIAS_PAGO f ON f.FREPAG_ID = n.FREPAG_ID ";
        $nom = $this->oq($empresa, "SELECT FIRST 80 $sel ORDER BY n.FECHA_PAGO DESC, n.NOMINA_ID DESC");
        // Aguinaldo y reparto de utilidades son de una vez al año: las últimas aunque no estén entre las 80 más recientes
        $nom = array_merge($nom, $this->oq($empresa, "SELECT FIRST 12 $sel WHERE n.TIPO_NOM IN ('A', 'R') ORDER BY n.FECHA_PAGO DESC, n.NOMINA_ID DESC"));
        $nominas = array(); $vistas = array();
        foreach ($nom as $n) if ((int) $n['PAGOS'] > 0 && !isset($vistas[(int) $n['ID']]) && ($vistas[(int) $n['ID']] = true))
            $nominas[] = array('id' => (int) $n['ID'], 'pago' => self::f($n['FP']), 'del' => self::f($n['FI']), 'al' => self::f($n['FF']),
                'tipo' => $n['TN'], 'frecuencia' => self::t($n['FREC']), 'pagos' => (int) $n['PAGOS']);
        usort($nominas, function ($a, $b) { return strcmp($b['pago'], $a['pago']) ?: $b['id'] - $a['id']; });
        $lista = function ($sql) use ($empresa) {
            $r = array();
            foreach ($this->oq($empresa, $sql) as $x) $r[] = array('id' => (int) $x['ID'], 'nombre' => self::t($x['NOMBRE']));
            return $r;
        };
        return array(
            'nominas' => $nominas,
            'departamentos' => $lista("SELECT d.DEPTO_NO_ID AS ID, d.NOMBRE AS NOMBRE FROM DEPTOS_NO d ORDER BY d.NOMBRE"),
            'puestos' => $lista("SELECT p.PUESTO_NO_ID AS ID, p.NOMBRE AS NOMBRE FROM PUESTOS_NO p ORDER BY p.NOMBRE"),
            'registros' => $lista("SELECT r.REG_PATRONAL_ID AS ID, TRIM(r.NUM_REG_PATRONAL) || ' ' || COALESCE(r.DESCRIPCION, '') AS NOMBRE FROM REG_PATRONALES r ORDER BY 2"),
            'empleados' => $lista("SELECT e.EMPLEADO_ID AS ID, TRIM(e.NUMERO) || ' ' || e.NOMBRE_COMPLETO AS NOMBRE FROM EMPLEADOS e WHERE EXISTS (SELECT 1 FROM PAGOS_NOMINA p WHERE p.EMPLEADO_ID = e.EMPLEADO_ID AND p.FECHA >= CURRENT_DATE - 400) ORDER BY e.NOMBRE_COMPLETO"),
            'formasPago' => array(array('id' => 'E', 'nombre' => 'Efectivo'), array('id' => 'C', 'nombre' => 'Cheque'), array('id' => 'T', 'nombre' => 'Transferencia')),
            'conceptos' => array_map(function ($c) {
                return array('id' => $c['NAT'] . '|' . trim($c['CLAVE']), 'nombre' => trim($c['CLAVE']) . ' ' . self::t($c['NOMBRE']) . ($c['NAT'] === 'P' ? ' (percepción)' : ' (deducción)'));
            }, $this->oq($empresa, "SELECT c.NATURALEZA AS NAT, c.CLAVE AS CLAVE, c.NOMBRE AS NOMBRE FROM CONCEPTOS_NO c ORDER BY c.NATURALEZA, c.CLAVE")),
        );
    }

    /**
     * Determinación de los días de aguinaldo de una nómina de aguinaldo (Microsip): por empleado, el período que
     * se computa (1-ene o el ingreso al 31-dic del año del pago), su antigüedad, los días de aguinaldo por año de la
     * tabla de antigüedades (TABLAS_NO_DET.CUOTA2), los días que pagó Microsip (unidades del concepto de aguinaldo,
     * TIPO_SAT 2) y los días no computables que eso implica: pagados = anual × (período − no computables) / 365.
     */
    public function determinacionAguinaldo($empresa, $nominaId, array $o)
    {
        $d = $this->listado($empresa, $nominaId, $o + array('conceptos' => true));
        $anio = (int) substr($d['nomina']['pago'], 0, 4);
        $finAnio = new DateTime($anio . '-12-31');
        // Tablas de antigüedades de los empleados de la nómina
        $tablas = array();
        $ids = array_values(array_unique(array_filter(array_map(function ($e) { return $e['tablaAntig']; }, $d['empleados']))));
        if ($ids) foreach ($this->oq($empresa, "SELECT d.TABLA_NO_ID AS T, d.LIMITE_INFERIOR AS LI, d.CUOTA2 AS C2 FROM TABLAS_NO_DET d " .
                     "WHERE d.TABLA_NO_ID IN (" . implode(',', array_map('intval', $ids)) . ") ORDER BY d.TABLA_NO_ID, d.LIMITE_INFERIOR") as $r)
            $tablas[(int) $r['T']][] = array('desde' => (float) $r['LI'], 'dias' => (float) $r['C2']);
        $tot = array('empleados' => 0, 'dias' => 0, 'importe' => 0, 'gravable' => 0, 'exento' => 0, 'isr' => 0, 'neto' => 0);
        foreach ($d['empleados'] as &$e) {
            $ag = array('dias' => 0, 'importe' => 0, 'gravable' => 0, 'exento' => 0, 'conceptos' => array());
            foreach ($e['detPercepciones'] as $x) if ($x['tipoSat'] === 2) {   // gratificación anual (aguinaldo)
                $ag['dias'] += $x['unidades']; $ag['importe'] += $x['importe']; $ag['gravable'] += $x['gravable']; $ag['exento'] += $x['exento'];
                $ag['conceptos'][] = $x['clave'];
            }
            $isr = 0; foreach ($e['detDeducciones'] as $x) if ($x['tipoSat'] === 2) $isr += $x['importe'];   // ISR (tipo SAT 002)
            $ing = $e['ingreso'] ? new DateTime($e['ingreso']) : null;
            $ini = ($ing && $ing > new DateTime($anio . '-01-01')) ? $ing : new DateTime($anio . '-01-01');
            $periodo = $ini <= $finAnio ? (int) $ini->diff($finAnio)->days + 1 : 0;
            $antig = $ing ? $ing->diff($finAnio)->y : 0;
            $anual = null;
            if (isset($tablas[$e['tablaAntig']])) foreach ($tablas[$e['tablaAntig']] as $r) if ($r['desde'] <= max($antig, 1)) $anual = $r['dias'];
            $noComp = ($anual && $ag['dias'] > 0) ? round($periodo - $ag['dias'] * 365 / $anual, 2) : null;
            // Microsip guarda los días a pagar con 2 decimales (±0.005 × 365 / 15 ≈ ±0.12 días): 3.89 son 4 días de falta
            if ($noComp !== null && abs($noComp - round($noComp)) <= 0.15) $noComp = (float) round($noComp);
            $e['aguinaldo'] = $ag + array('isr' => round($isr, 2), 'inicio' => $ini->format('Y-m-d'), 'periodo' => $periodo, 'antiguedad' => $antig,
                'diasAnuales' => $anual, 'noComputables' => $noComp !== null && abs($noComp) < 0.01 ? 0 : $noComp);
            $tot['empleados']++; $tot['dias'] += $ag['dias']; $tot['importe'] += $ag['importe']; $tot['gravable'] += $ag['gravable'];
            $tot['exento'] += $ag['exento']; $tot['isr'] += $isr; $tot['neto'] += $e['neto'];
        }
        unset($e);
        $d['aguinaldo'] = array('anio' => $anio, 'totales' => $tot);
        return $d;
    }

    /**
     * Listado de la nómina (Reportes > Reportes de la nómina > Listado de la nómina de Microsip).
     * @param array $o grupo (todos|empleado|departamento|puesto|registro|forma), valor, orden (numero|nombre|departamento),
     *                 conceptos (bool), soloTotales (bool), moneda (bool), obligaciones (bool)
     */
    public function listado($empresa, $nominaId, array $o)
    {
        $nominaId = (int) $nominaId;
        $n = $this->oq($empresa, "SELECT n.NOMINA_ID AS ID, n.FECHA_PAGO AS FP, n.FECHA_INICIAL AS FI, n.FECHA_FINAL AS FF, n.TIPO_NOM AS TN, " .
            "n.DIAS_PERIODO AS DP, f.NOMBRE AS FREC FROM NOMINAS n LEFT JOIN FRECUENCIAS_PAGO f ON f.FREPAG_ID = n.FREPAG_ID WHERE n.NOMINA_ID = $nominaId");
        if (!$n) throw new Exception('No se encontró la nómina.');
        $n = $n[0];
        $nomina = array('id' => $nominaId, 'pago' => self::f($n['FP']), 'del' => self::f($n['FI']), 'al' => self::f($n['FF']), 'tipo' => $n['TN'],
            'dias' => (float) $n['DP'], 'frecuencia' => self::t($n['FREC']));

        // Filtro del grupo de empleados
        $w = '';
        $v = isset($o['valor']) ? $o['valor'] : '';
        switch (isset($o['grupo']) ? $o['grupo'] : 'todos') {
            case 'empleado':     $w = ' AND p.EMPLEADO_ID = ' . (int) $v; break;
            case 'departamento': $w = ' AND p.DEPTO_NO_ID = ' . (int) $v; break;
            case 'puesto':       $w = ' AND p.PUESTO_NO_ID = ' . (int) $v; break;
            case 'registro':     $w = ' AND e.REG_PATRONAL_ID = ' . (int) $v; break;
            case 'forma':        $w = " AND p.FORMA_PAGO = '" . (in_array($v, array('E', 'C', 'T'), true) ? $v : 'X') . "'"; break;
        }
        $pagos = $this->oq($empresa,
            "SELECT p.PAGO_NOMINA_ID AS ID, TRIM(e.NUMERO) AS NUMERO, e.NOMBRE_COMPLETO AS NOMBRE, e.RFC AS RFC, e.REG_IMSS AS IMSS, e.CURP AS CURP, " .
            "d.NOMBRE AS DEPTO, pu.NOMBRE AS PUESTO, TRIM(r.NUM_REG_PATRONAL) AS REGPAT, r.PRIMA_RIESGO AS PRIMA, e.SALARIO_DIARIO AS SD, e.PCTJE_INTEG AS PI, " .
            "p.SALARIO_INTEG AS SDI, p.DIAS_TRAB AS DIAS, p.DIAS_COT AS DCOT, p.FALTAS_DEC AS FALTAS, p.HORAS_EXT_DEC AS HEXT, p.DIAS_INCAP AS DINC, p.DIAS_VAC AS DVAC, " .
            "p.FORMA_PAGO AS FPAGO, p.TOTAL_PERCEP AS TP, p.TOTAL_RETEN AS TR, p.TOTAL_PERCEP_ESPECIE AS TPE, p.TOTAL_PERCEP_GRAV AS TG, p.TOTAL_PERCEP_EXEN AS TE, " .
            "p.BASE_IMPTO_ESTATAL AS BIE, p.SBC_EXCED AS B_EXC, p.SBC_SMDF AS B_SMDF, p.SBC_RIESGO AS B_RIE, p.SBC_INFON AS B_INF, p.SBC_DIN AS B_DIN, " .
            "p.SBC_RETIRO AS B_RET, p.SBC_IV_CV AS B_IVCV, p.CFDI_CERTIFICADO AS TIMBRADO, " .
            "e.FECHA_INGRESO AS FING, e.TABLA_ANTIG_ID AS TANT, COALESCE(p.NUM_CTABAN_PAGO_ELECT, e.NUM_CTABAN_PAGO_ELECT) AS CTA, e.TIPO_CTABAN_PAGO_ELECT AS TCTA, g.NOMBRE AS GRUPOPE, p.NUM_CHEQUE AS CHEQUE " .
            "FROM PAGOS_NOMINA p JOIN EMPLEADOS e ON e.EMPLEADO_ID = p.EMPLEADO_ID LEFT JOIN DEPTOS_NO d ON d.DEPTO_NO_ID = p.DEPTO_NO_ID " .
            "LEFT JOIN GRUPOS_PAGOS_ELECT g ON g.GRUPO_PAGO_ELECT_ID = e.GRUPO_PAGO_ELECT_ID " .
            "LEFT JOIN PUESTOS_NO pu ON pu.PUESTO_NO_ID = p.PUESTO_NO_ID LEFT JOIN REG_PATRONALES r ON r.REG_PATRONAL_ID = e.REG_PATRONAL_ID " .
            "WHERE p.NOMINA_ID = $nominaId$w");

        $det = $this->oq($empresa,
            "SELECT d.PAGO_NOMINA_ID AS PID, TRIM(c.CLAVE) AS CLAVE, c.NOMBRE AS CONCEPTO, c.NATURALEZA AS NAT, c.TIPO AS TIPO, c.TIPO_SAT AS TSAT, " .
            "d.UNIDADES AS UNI, d.IMPORTE AS IMP, d.IMPORTE_GRAVABLE AS GRAV, d.IMPORTE_EXENTO AS EXE " .
            "FROM PAGOS_NOMINA_DET d JOIN PAGOS_NOMINA p ON p.PAGO_NOMINA_ID = d.PAGO_NOMINA_ID JOIN EMPLEADOS e ON e.EMPLEADO_ID = p.EMPLEADO_ID " .
            "JOIN CONCEPTOS_NO c ON c.CONCEPTO_NO_ID = d.CONCEPTO_NO_ID WHERE p.NOMINA_ID = $nominaId$w AND d.IMPORTE <> 0");
        $porPago = array();
        foreach ($det as $d) $porPago[(int) $d['PID']][] = $d;

        // Obligaciones patronales con el mismo motor que cuadra al centavo con Microsip
        $motor = null; $sm = 0; $pctEstatal = 0; $tipoEstatal = 'P';
        if (!empty($o['obligaciones'])) {
            $this->load->library('NominaMotor');
            $motor = new NominaMotor($this->NominaModel->configMotor($nomina['al'] ?: $nomina['pago']));
            $sm = $motor->parametro('SALARIO_MINIMO');
            foreach ($this->oq($empresa, "SELECT r.NOMBRE AS N, CAST(r.VALOR AS VARCHAR(40)) AS V FROM REGISTRY r " .
                         "WHERE r.NOMBRE IN ('PCTJE_IMPTO_ESTATAL_NO', 'TIPO_IMPTO_ESTATAL_NO')") as $x) {
                if (trim($x['N']) === 'PCTJE_IMPTO_ESTATAL_NO') $pctEstatal = (float) $x['V'];
                else $tipoEstatal = trim((string) $x['V']);
            }
        }

        $emps = array();
        $tot = array('empleados' => 0, 'percepciones' => 0, 'deducciones' => 0, 'neto' => 0, 'especie' => 0, 'gravable' => 0, 'exento' => 0);
        $conceptos = array();      // clave => totales por concepto
        $moneda = array(); foreach (self::$denominaciones as $dn) $moneda[(string) $dn] = 0;
        $monedaTotal = 0; $monedaEmpleados = 0;
        $oblig = array('IMSS' => 0, 'RCV' => 0, 'INFONAVIT' => 0, 'ESTATAL' => 0, 'baseEstatal' => 0, 'cuotaObreraPatron' => 0, 'detalle' => array());

        foreach ($pagos as $p) {
            $id = (int) $p['ID'];
            $perc = array(); $ded = array();
            foreach (isset($porPago[$id]) ? $porPago[$id] : array() as $d) {
                $fila = array('clave' => $d['CLAVE'], 'concepto' => self::t($d['CONCEPTO']), 'unidades' => (float) $d['UNI'], 'importe' => round((float) $d['IMP'], 2),
                    'gravable' => round((float) $d['GRAV'], 2), 'exento' => round((float) $d['EXE'], 2), 'tipoSat' => (int) $d['TSAT']);
                if ($d['NAT'] === 'P') $perc[] = $fila; else $ded[] = $fila;
                $k = $d['NAT'] . '|' . $d['CLAVE'];
                if (!isset($conceptos[$k])) $conceptos[$k] = array('naturaleza' => $d['NAT'], 'clave' => $d['CLAVE'], 'concepto' => $fila['concepto'],
                    'empleados' => 0, 'unidades' => 0, 'importe' => 0, 'gravable' => 0, 'exento' => 0);
                $conceptos[$k]['empleados']++;
                $conceptos[$k]['unidades'] += $fila['unidades'];
                $conceptos[$k]['importe'] += $fila['importe'];
                $conceptos[$k]['gravable'] += $fila['gravable'];
                $conceptos[$k]['exento'] += $fila['exento'];
            }
            $porClave = function ($a, $b) { return strnatcmp($a['clave'], $b['clave']); };
            usort($perc, $porClave); usort($ded, $porClave);
            $tp = round((float) $p['TP'], 2); $tr = round((float) $p['TR'], 2); $neto = round($tp - $tr, 2);
            $e = array('numero' => $p['NUMERO'], 'nombre' => self::t($p['NOMBRE']), 'rfc' => self::t($p['RFC']), 'imss' => self::t($p['IMSS']),
                'curp' => self::t($p['CURP']), 'departamento' => self::t($p['DEPTO']), 'puesto' => self::t($p['PUESTO']), 'registro' => self::t($p['REGPAT']),
                'sd' => (float) $p['SD'], 'sdi' => (float) $p['SDI'], 'dias' => (float) $p['DIAS'], 'diasCot' => (float) $p['DCOT'], 'faltas' => (float) $p['FALTAS'],
                'horasExtra' => (float) $p['HEXT'], 'diasIncap' => (float) $p['DINC'], 'diasVac' => (float) $p['DVAC'], 'formaPago' => $p['FPAGO'],
                'timbrado' => $p['TIMBRADO'] === 'S', 'cuenta' => self::t($p['CTA']), 'tipoCuenta' => self::t($p['TCTA']),
                'banco' => self::t($p['GRUPOPE']), 'ingreso' => self::f($p['FING']), 'tablaAntig' => (int) $p['TANT'], 'cheque' => self::t($p['CHEQUE']), 'percepciones' => $tp, 'deducciones' => $tr, 'neto' => $neto,
                'detPercepciones' => $perc, 'detDeducciones' => $ded);

            if (!empty($o['moneda']) && $p['FPAGO'] === 'E') {
                $resto = (int) round(($neto - (float) $p['TPE']) * 100);
                if ($resto > 0) {
                    $e['moneda'] = array();
                    foreach (self::$denominaciones as $dn) {
                        $c = (int) floor($resto / (int) round($dn * 100));
                        if ($c > 0) { $moneda[(string) $dn] += $c; $e['moneda'][(string) $dn] = $c; $resto -= $c * (int) round($dn * 100); }
                    }
                    $e['monedaResto'] = $resto / 100;   // centavos que no alcanzan a la moneda más chica
                    $monedaTotal += $neto - (float) $p['TPE'] - $resto / 100; $monedaEmpleados++;
                }
            }

            if ($motor) {
                $bases = array('exc' => $p['B_EXC'], 'smdf' => $p['B_SMDF'], 'rie' => $p['B_RIE'], 'inf' => $p['B_INF'], 'din' => $p['B_DIN'], 'ret' => $p['B_RET'], 'ivcv' => $p['B_IVCV']);
                $im = $motor->imssPorBases($bases, (float) $p['SDI'], (float) $p['PRIMA']);
                $sd = (float) $p['SD'];
                $salMin = $sm > 0 && $sd <= $sm && (float) $p['SDI'] <= round($sd * (1 + (float) $p['PI'] / 100), 2) + 0.01;
                foreach ($im['detalle'] as $ramo => $c) {
                    $grupoOb = in_array($ramo, array('RETIRO', 'CESANTIA_VEJEZ'), true) ? 'RCV' : ($ramo === 'INFONAVIT' ? 'INFONAVIT' : 'IMSS');
                    $pat = $c['patron'] + ($salMin ? $c['obrero'] : 0);   // salario mínimo: el patrón paga también la cuota obrera
                    $oblig[$grupoOb] += $pat;
                    if (!isset($oblig['detalle'][$ramo])) $oblig['detalle'][$ramo] = array('patron' => 0, 'obrero' => 0);
                    $oblig['detalle'][$ramo]['patron'] += $c['patron'];
                    $oblig['detalle'][$ramo]['obrero'] += $c['obrero'];
                    if ($salMin) $oblig['cuotaObreraPatron'] += $c['obrero'];
                }
                $oblig['baseEstatal'] += (float) $p['BIE'];
            }

            $emps[] = $e;
            $tot['empleados']++; $tot['percepciones'] += $tp; $tot['deducciones'] += $tr; $tot['neto'] += $neto;
            $tot['especie'] += (float) $p['TPE']; $tot['gravable'] += (float) $p['TG']; $tot['exento'] += (float) $p['TE'];
        }
        if ($motor) $oblig['ESTATAL'] = $tipoEstatal === 'P' ? round($oblig['baseEstatal'] * $pctEstatal / 100, 2) : null;
        $oblig['pctEstatal'] = $pctEstatal;

        // Orden del reporte
        $ord = isset($o['orden']) ? $o['orden'] : 'numero';
        usort($emps, function ($a, $b) use ($ord) {
            if ($ord === 'nombre') return strcmp($a['nombre'], $b['nombre']);
            if ($ord === 'cuenta') {   // relación de pagos por cuenta bancaria: banco, cheque/cuenta, número
                $c = strcmp((string) $a['banco'], (string) $b['banco']); if ($c) return $c;
                $c = strnatcmp((string) $a['cheque'], (string) $b['cheque']); if ($c) return $c;
            }
            if ($ord === 'departamento') { $c = strcmp((string) $a['departamento'], (string) $b['departamento']); if ($c) return $c; }
            return strnatcmp($a['numero'], $b['numero']);
        });
        uasort($conceptos, function ($a, $b) { return $a['naturaleza'] === $b['naturaleza'] ? strnatcmp($a['clave'], $b['clave']) : ($a['naturaleza'] === 'P' ? -1 : 1); });
        foreach ($tot as $k => $x) if ($k !== 'empleados') $tot[$k] = round($x, 2);

        return array('nomina' => $nomina, 'empleados' => $emps, 'totales' => $tot, 'conceptos' => array_values($conceptos),
            'moneda' => !empty($o['moneda']) ? array('denominaciones' => $moneda, 'total' => round($monedaTotal, 2), 'empleados' => $monedaEmpleados) : null,
            'obligaciones' => $motor ? $oblig : null);
    }
}
