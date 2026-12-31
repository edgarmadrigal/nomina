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

    /** Filtro del grupo de empleados (alias p = PAGOS_NOMINA, e = EMPLEADOS). */
    private static function filtroGrupo(array $o)
    {
        $v = isset($o['valor']) ? $o['valor'] : '';
        switch (isset($o['grupo']) ? $o['grupo'] : 'todos') {
            case 'empleado':     return ' AND p.EMPLEADO_ID = ' . (int) $v;
            case 'departamento': return ' AND p.DEPTO_NO_ID = ' . (int) $v;
            case 'puesto':       return ' AND p.PUESTO_NO_ID = ' . (int) $v;
            case 'registro':     return ' AND e.REG_PATRONAL_ID = ' . (int) $v;
            case 'forma':        return " AND p.FORMA_PAGO = '" . (in_array($v, array('E', 'C', 'T'), true) ? $v : 'X') . "'";
        }
        return '';
    }

    /** Valida un período de fechas de pago (AAAA-MM-DD, mismo año); lo voltea si viene al revés. */
    private static function periodo(&$del, &$al)
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $del) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $al)) throw new Exception('Indica el período (fechas).');
        if ($del > $al) list($del, $al) = array($al, $del);
        if (substr($del, 0, 4) !== substr($al, 0, 4)) throw new Exception('El período debe ser del mismo año.');
    }

    /**
     * Auxiliares de los empleados (como Microsip): por empleado y concepto, cada pago con fecha dentro del período
     * (fecha, tipo de nómina, período, unidades e importe) con sus totales; neto = percepciones − deducciones.
     * @param array $o grupo/valor, orden (numero|nombre|departamento), concepto ("P|clave" / "R|clave" o '' = todos)
     */
    public function auxiliares($empresa, $del, $al, array $o)
    {
        self::periodo($del, $al);
        $w = self::filtroGrupo($o);
        $solo = !empty($o['soloTotales']);
        // Catálogos aparte y un detalle delgado: un año completo con nombres repetidos rebasa el búfer de sqlsrv
        $cat = array();
        foreach ($this->oq($empresa, "SELECT c.CONCEPTO_NO_ID AS ID, TRIM(c.CLAVE) AS CLAVE, c.NOMBRE AS NOMBRE, c.NATURALEZA AS NAT FROM CONCEPTOS_NO c") as $c)
            $cat[(int) $c['ID']] = array('naturaleza' => $c['NAT'], 'clave' => $c['CLAVE'], 'concepto' => self::t($c['NOMBRE']));
        $wc = '';
        if (!empty($o['concepto'])) {   // un concepto: "P|clave" / "R|clave"
            $ids = array();
            foreach ($cat as $id => $c) if ($c['naturaleza'] . '|' . $c['clave'] === $o['concepto']) $ids[] = $id;
            $wc = ' AND d.CONCEPTO_NO_ID IN (' . ($ids ? implode(',', $ids) : '0') . ')';
        }
        $desde = "FROM PAGOS_NOMINA_DET d JOIN PAGOS_NOMINA p ON p.PAGO_NOMINA_ID = d.PAGO_NOMINA_ID JOIN EMPLEADOS e ON e.EMPLEADO_ID = p.EMPLEADO_ID " .
            "WHERE p.FECHA BETWEEN '$del' AND '$al' AND d.IMPORTE <> 0$w$wc";

        $emps = array(); $conceptos = array(); $totPagos = 0;
        foreach ($this->oq($empresa, "SELECT p.EMPLEADO_ID AS EID, COUNT(DISTINCT p.PAGO_NOMINA_ID) AS N $desde GROUP BY p.EMPLEADO_ID") as $r) {
            $emps[(int) $r['EID']] = array('numero' => '', 'nombre' => '', 'rfc' => '', 'departamento' => '', 'pagos' => (int) $r['N'],
                'percepciones' => 0, 'deducciones' => 0, 'neto' => 0, 'conceptos' => array());
            $totPagos += (int) $r['N'];
        }
        if ($emps) {
            foreach ($this->oq($empresa, "SELECT e.EMPLEADO_ID AS EID, TRIM(e.NUMERO) AS NUMERO, e.NOMBRE_COMPLETO AS NOMBRE, e.RFC AS RFC, dp.NOMBRE AS DEPTO " .
                     "FROM EMPLEADOS e LEFT JOIN DEPTOS_NO dp ON dp.DEPTO_NO_ID = e.DEPTO_NO_ID WHERE EXISTS (SELECT 1 FROM PAGOS_NOMINA p " .
                     "WHERE p.EMPLEADO_ID = e.EMPLEADO_ID AND p.FECHA BETWEEN '$del' AND '$al')") as $r) {
                $id = (int) $r['EID'];
                if (!isset($emps[$id])) continue;
                $emps[$id]['numero'] = $r['NUMERO']; $emps[$id]['nombre'] = self::t($r['NOMBRE']);
                $emps[$id]['rfc'] = self::t($r['RFC']); $emps[$id]['departamento'] = self::t($r['DEPTO']);
            }
            if ($solo) {
                $det = $this->oq($empresa, "SELECT p.EMPLEADO_ID AS EID, d.CONCEPTO_NO_ID AS CID, SUM(d.UNIDADES) AS UNI, SUM(d.IMPORTE) AS IMP $desde " .
                    "GROUP BY p.EMPLEADO_ID, d.CONCEPTO_NO_ID");
                $cab = array();
            } else {
                $n = $this->oq($empresa, "SELECT COUNT(*) AS N $desde");
                if ((int) $n[0]['N'] > 60000) throw new Exception('Son ' . number_format((int) $n[0]['N']) . ' movimientos: marca "Sólo totales" o acorta el período, o elige un concepto o un grupo de empleados.');
                $cab = array();
                foreach ($this->oq($empresa, "SELECT p.PAGO_NOMINA_ID AS PID, p.FECHA AS F, p.TIPO_NOM AS TN, n.FECHA_INICIAL AS FI, n.FECHA_FINAL AS FF " .
                         "FROM PAGOS_NOMINA p JOIN EMPLEADOS e ON e.EMPLEADO_ID = p.EMPLEADO_ID LEFT JOIN NOMINAS n ON n.NOMINA_ID = p.NOMINA_ID " .
                         "WHERE p.FECHA BETWEEN '$del' AND '$al'$w") as $r)
                    $cab[(int) $r['PID']] = array('fecha' => self::f($r['F']), 'tipo' => $r['TN'], 'del' => self::f($r['FI']), 'al' => self::f($r['FF']));
                $det = $this->oq($empresa, "SELECT p.EMPLEADO_ID AS EID, d.PAGO_NOMINA_ID AS PID, d.CONCEPTO_NO_ID AS CID, d.UNIDADES AS UNI, d.IMPORTE AS IMP $desde");
            }
        } else $det = array();

        foreach ($det as $r) {
            $id = (int) $r['EID']; $cid = (int) $r['CID'];
            if (!isset($emps[$id], $cat[$cid])) continue;
            $c0 = $cat[$cid]; $k = $c0['naturaleza'] . '|' . $c0['clave'];
            $x = &$emps[$id];
            if (!isset($x['conceptos'][$k])) $x['conceptos'][$k] = $c0 + array('unidades' => 0, 'importe' => 0, 'movimientos' => array());
            $imp = round((float) $r['IMP'], 2);
            if (!$solo) {
                $cb = isset($cab[(int) $r['PID']]) ? $cab[(int) $r['PID']] : array('fecha' => '', 'tipo' => '', 'del' => '', 'al' => '');
                $x['conceptos'][$k]['movimientos'][] = $cb + array('unidades' => (float) $r['UNI'], 'importe' => $imp);
            }
            $x['conceptos'][$k]['unidades'] += (float) $r['UNI'];
            $x['conceptos'][$k]['importe'] += $imp;
            if ($c0['naturaleza'] === 'P') $x['percepciones'] += $imp; else $x['deducciones'] += $imp;
            unset($x);
            if (!isset($conceptos[$k])) $conceptos[$k] = $c0 + array('empleados' => array(), 'unidades' => 0, 'importe' => 0);
            $conceptos[$k]['empleados'][$id] = 1; $conceptos[$k]['unidades'] += (float) $r['UNI']; $conceptos[$k]['importe'] += $imp;
        }
        unset($det, $cab);
        $ordC = function ($a, $b) { return $a['naturaleza'] === $b['naturaleza'] ? strnatcmp($a['clave'], $b['clave']) : ($a['naturaleza'] === 'P' ? -1 : 1); };
        $porFecha = function ($a, $b) { return strcmp($a['fecha'], $b['fecha']); };
        $tot = array('empleados' => 0, 'pagos' => $totPagos, 'percepciones' => 0, 'deducciones' => 0, 'neto' => 0);
        foreach ($emps as &$x) {
            foreach ($x['conceptos'] as &$c) { usort($c['movimientos'], $porFecha); $c['importe'] = round($c['importe'], 2); }
            unset($c);
            uasort($x['conceptos'], $ordC);
            $x['conceptos'] = array_values($x['conceptos']);
            $x['percepciones'] = round($x['percepciones'], 2); $x['deducciones'] = round($x['deducciones'], 2);
            $x['neto'] = round($x['percepciones'] - $x['deducciones'], 2);
            $tot['empleados']++; $tot['percepciones'] += $x['percepciones']; $tot['deducciones'] += $x['deducciones'];
        }
        unset($x);
        $tot['percepciones'] = round($tot['percepciones'], 2); $tot['deducciones'] = round($tot['deducciones'], 2);
        $tot['neto'] = round($tot['percepciones'] - $tot['deducciones'], 2);
        foreach ($conceptos as &$c) { $c['empleados'] = count($c['empleados']); $c['importe'] = round($c['importe'], 2); }
        unset($c);
        uasort($conceptos, $ordC);

        $emps = array_values($emps);
        $ord = isset($o['orden']) ? $o['orden'] : 'numero';
        usort($emps, function ($a, $b) use ($ord) {
            if ($ord === 'nombre') return strcmp($a['nombre'], $b['nombre']);
            if ($ord === 'departamento') { $c = strcmp((string) $a['departamento'], (string) $b['departamento']); if ($c) return $c; }
            return strnatcmp($a['numero'], $b['numero']);
        });
        return array('nomina' => array('id' => 0, 'pago' => $al, 'del' => $del, 'al' => $al, 'tipo' => '', 'dias' => 0, 'frecuencia' => ''),
            'periodo' => array('del' => $del, 'al' => $al), 'empleados' => $emps, 'totales' => $tot, 'conceptos' => array_values($conceptos));
    }

    /**
     * Relaciones de nómina (Microsip, menú otros): por concepto, los empleados que lo tuvieron en los pagos con fecha dentro del
     * período (varias nóminas sumadas), con unidades e importe. Usa los totales de auxiliares() y los acomoda como
     * "Relaciones de la nómina" (detPercepciones / detDeducciones por empleado) para la misma vista.
     */
    public function relacionesPeriodo($empresa, $del, $al, array $o)
    {
        $o['soloTotales'] = true;   // auxiliares sumado por empleado y concepto (sin movimientos)
        $a = $this->auxiliares($empresa, $del, $al, $o);
        $emps = array();
        foreach ($a['empleados'] as $e) {
            $x = array('numero' => $e['numero'], 'nombre' => $e['nombre'], 'departamento' => $e['departamento'], 'pagos' => $e['pagos'],
                'detPercepciones' => array(), 'detDeducciones' => array());
            foreach ($e['conceptos'] as $c)
                $x[$c['naturaleza'] === 'P' ? 'detPercepciones' : 'detDeducciones'][] = array('clave' => $c['clave'], 'concepto' => $c['concepto'],
                    'unidades' => round($c['unidades'], 4), 'importe' => $c['importe'], 'gravable' => 0, 'exento' => 0);
            $emps[] = $x;
        }
        $conceptos = array();
        foreach ($a['conceptos'] as $c)
            $conceptos[] = array('naturaleza' => $c['naturaleza'], 'clave' => $c['clave'], 'concepto' => $c['concepto'], 'empleados' => $c['empleados'],
                'unidades' => round($c['unidades'], 4), 'importe' => $c['importe'], 'gravable' => 0, 'exento' => 0);
        return array('nomina' => $a['nomina'], 'periodo' => $a['periodo'], 'empleados' => $emps, 'conceptos' => $conceptos, 'totales' => $a['totales']);
    }

    /**
     * Ahorro de los empleados (como Microsip): estado de cuenta por empleado y concepto de ahorro (CONCEPTOS_NO.TIPO = 'A').
     * Saldo anterior = todo lo anterior al período (+ saldos iniciales "S" hasta el final del período); aportación del
     * empleado = importe de la deducción, de la empresa = IMPORTE_AHORRO_EMPRESA (solo pagos aplicados); retiros =
     * MOVTOS_AHORRO_EMP tipo "R" (liquidaciones). Salen quienes tienen movimientos en el período o saldo distinto de cero.
     * El grupo se toma del empleado (departamento, puesto, registro y forma de pago actuales).
     */
    public function ahorro($empresa, $del, $al, array $o)
    {
        self::periodo($del, $al);
        $we = str_replace('p.', 'e.', self::filtroGrupo($o));
        if (!empty($o['concepto']) && preg_match('/^([PR])\|(.{1,20})$/', $o['concepto'], $mc))
            $we .= " AND c.NATURALEZA = '{$mc[1]}' AND TRIM(c.CLAVE) = '" . str_replace("'", "''", $mc[2]) . "'";
        $aport = $this->oq($empresa,
            "SELECT d.EMPLEADO_ID AS EID, d.CONCEPTO_NO_ID AS CID, " .
            "SUM(CASE WHEN p.FECHA < '$del' THEN d.IMPORTE + d.IMPORTE_AHORRO_EMPRESA ELSE 0 END) AS ANT, " .
            "SUM(CASE WHEN p.FECHA >= '$del' THEN d.IMPORTE ELSE 0 END) AS EMP, SUM(CASE WHEN p.FECHA >= '$del' THEN d.IMPORTE_AHORRO_EMPRESA ELSE 0 END) AS EMPR " .
            "FROM PAGOS_NOMINA_DET d JOIN PAGOS_NOMINA p ON p.PAGO_NOMINA_ID = d.PAGO_NOMINA_ID JOIN EMPLEADOS e ON e.EMPLEADO_ID = d.EMPLEADO_ID " .
            "JOIN CONCEPTOS_NO c ON c.CONCEPTO_NO_ID = d.CONCEPTO_NO_ID WHERE c.TIPO = 'A' AND p.APLICADO = 'S' AND p.FECHA <= '$al'$we GROUP BY 1, 2");
        $movs = $this->oq($empresa,
            "SELECT m.EMPLEADO_ID AS EID, m.CONCEPTO_NO_ID AS CID, " .
            "SUM(CASE WHEN m.TIPO_MOVTO = 'R' THEN (CASE WHEN m.FECHA < '$del' THEN -m.IMPORTE ELSE 0 END) ELSE m.IMPORTE END) AS ANT, " .
            "SUM(CASE WHEN m.TIPO_MOVTO = 'R' AND m.FECHA >= '$del' THEN m.IMPORTE ELSE 0 END) AS RET " .
            "FROM MOVTOS_AHORRO_EMP m JOIN EMPLEADOS e ON e.EMPLEADO_ID = m.EMPLEADO_ID JOIN CONCEPTOS_NO c ON c.CONCEPTO_NO_ID = m.CONCEPTO_NO_ID " .
            "WHERE m.FECHA <= '$al'$we GROUP BY 1, 2");
        $cat = array();
        foreach ($this->oq($empresa, "SELECT c.CONCEPTO_NO_ID AS ID, TRIM(c.CLAVE) AS CLAVE, c.NOMBRE AS NOMBRE FROM CONCEPTOS_NO c WHERE c.TIPO = 'A'") as $c)
            $cat[(int) $c['ID']] = array('clave' => $c['CLAVE'], 'concepto' => self::t($c['NOMBRE']));

        $filas = array();   // "eid|cid" => importes
        $suma = function ($r, $campos) use (&$filas) {
            $k = (int) $r['EID'] . '|' . (int) $r['CID'];
            if (!isset($filas[$k])) $filas[$k] = array('eid' => (int) $r['EID'], 'cid' => (int) $r['CID'], 'anterior' => 0, 'empleado' => 0, 'empresa' => 0, 'retiros' => 0);
            foreach ($campos as $de => $a) $filas[$k][$a] += (float) $r[$de];
        };
        foreach ($aport as $r) $suma($r, array('ANT' => 'anterior', 'EMP' => 'empleado', 'EMPR' => 'empresa'));
        foreach ($movs as $r) $suma($r, array('ANT' => 'anterior', 'RET' => 'retiros'));

        $emps = array();
        foreach ($filas as $f) {
            foreach (array('anterior', 'empleado', 'empresa', 'retiros') as $k) $f[$k] = round($f[$k], 2);
            $f['saldo'] = round($f['anterior'] + $f['empleado'] + $f['empresa'] - $f['retiros'], 2);
            if (abs($f['saldo']) < 0.005 && abs($f['empleado']) < 0.005 && abs($f['empresa']) < 0.005 && abs($f['retiros']) < 0.005) continue;
            $c = isset($cat[$f['cid']]) ? $cat[$f['cid']] : array('clave' => '', 'concepto' => '(concepto ' . $f['cid'] . ')');
            if (!isset($emps[$f['eid']])) $emps[$f['eid']] = array('numero' => '', 'nombre' => '', 'rfc' => '', 'departamento' => '', 'estatus' => '', 'cuentas' => array());
            $emps[$f['eid']]['cuentas'][] = $c + array_intersect_key($f, array_flip(array('anterior', 'empleado', 'empresa', 'retiros', 'saldo')));
        }
        if ($emps) foreach (array_chunk(array_keys($emps), 900) as $ids)
            foreach ($this->oq($empresa, "SELECT e.EMPLEADO_ID AS EID, TRIM(e.NUMERO) AS NUMERO, e.NOMBRE_COMPLETO AS NOMBRE, e.RFC AS RFC, e.ESTATUS AS EST, dp.NOMBRE AS DEPTO " .
                     "FROM EMPLEADOS e LEFT JOIN DEPTOS_NO dp ON dp.DEPTO_NO_ID = e.DEPTO_NO_ID WHERE e.EMPLEADO_ID IN (" . implode(',', $ids) . ")") as $r) {
                $x = &$emps[(int) $r['EID']];
                $x['numero'] = $r['NUMERO']; $x['nombre'] = self::t($r['NOMBRE']); $x['rfc'] = self::t($r['RFC']);
                $x['departamento'] = self::t($r['DEPTO']); $x['estatus'] = self::t($r['EST']);
                unset($x);
            }

        $cero = array('anterior' => 0, 'empleado' => 0, 'empresa' => 0, 'retiros' => 0, 'saldo' => 0);
        $tot = $cero + array('empleados' => 0); $porConcepto = array();
        foreach ($emps as &$x) {
            usort($x['cuentas'], function ($a, $b) { return strnatcmp($a['clave'], $b['clave']); });
            $x += $cero;
            foreach ($x['cuentas'] as $c) {
                if (!isset($porConcepto[$c['clave']])) $porConcepto[$c['clave']] = array('clave' => $c['clave'], 'concepto' => $c['concepto'], 'empleados' => 0) + $cero;
                $porConcepto[$c['clave']]['empleados']++;
                foreach ($cero as $k => $v) { $x[$k] += $c[$k]; $porConcepto[$c['clave']][$k] += $c[$k]; }
            }
            $tot['empleados']++;
            foreach ($cero as $k => $v) $tot[$k] += $x[$k];
        }
        unset($x);
        foreach ($cero as $k => $v) $tot[$k] = round($tot[$k], 2);
        foreach ($porConcepto as &$c) foreach ($cero as $k => $v) $c[$k] = round($c[$k], 2);
        unset($c);
        uksort($porConcepto, 'strnatcmp');

        $emps = array_values($emps);
        $ord = isset($o['orden']) ? $o['orden'] : 'numero';
        usort($emps, function ($a, $b) use ($ord) {
            if ($ord === 'nombre') return strcmp($a['nombre'], $b['nombre']);
            if ($ord === 'departamento') { $c = strcmp((string) $a['departamento'], (string) $b['departamento']); if ($c) return $c; }
            return strnatcmp($a['numero'], $b['numero']);
        });
        return array('nomina' => array('id' => 0, 'pago' => $al, 'del' => $del, 'al' => $al, 'tipo' => '', 'dias' => 0, 'frecuencia' => ''),
            'periodo' => array('del' => $del, 'al' => $al), 'empleados' => $emps, 'totales' => $tot, 'conceptos' => array_values($porConcepto));
    }

    /**
     * PTU del ejercicio (como Microsip): los pagos de las nóminas de reparto de utilidades (TIPO_NOM 'R') con fecha de pago
     * en el ejercicio indicado. Por empleado: PTU (percepciones TIPO_SAT 3) con su parte exenta y gravable, otras percepciones,
     * ISR retenido (ID_INTERNO 8), otras deducciones y neto (total de percepciones − total de deducciones del pago).
     * @param array $o grupo/valor, orden (numero|nombre|departamento)
     */
    public function ptu($empresa, $anio, array $o)
    {
        $anio = (int) $anio;
        if ($anio < 2000 || $anio > 2100) throw new Exception('Indica el ejercicio de pago.');
        $w = self::filtroGrupo($o);
        $sub = function ($cond) { return "(SELECT COALESCE(SUM(d.IMPORTE), 0) FROM PAGOS_NOMINA_DET d JOIN CONCEPTOS_NO c ON c.CONCEPTO_NO_ID = d.CONCEPTO_NO_ID " .
            "WHERE d.PAGO_NOMINA_ID = p.PAGO_NOMINA_ID AND $cond)"; };
        $ptuCond = "c.NATURALEZA = 'P' AND c.TIPO_SAT = 3";
        $pagos = $this->oq($empresa,
            "SELECT p.PAGO_NOMINA_ID AS PID, p.NOMINA_ID AS NID, p.FECHA AS FECHA, p.EMPLEADO_ID AS EID, TRIM(e.NUMERO) AS NUMERO, e.NOMBRE_COMPLETO AS NOMBRE, " .
            "e.RFC AS RFC, e.ESTATUS AS EST, dp.NOMBRE AS DEPTO, p.FORMA_PAGO AS FPAGO, p.APLICADO AS APL, p.TOTAL_PERCEP AS TP, p.TOTAL_RETEN AS TR, " .
            $sub($ptuCond) . " AS PTU, " .
            "(SELECT COALESCE(SUM(d.IMPORTE_EXENTO), 0) FROM PAGOS_NOMINA_DET d JOIN CONCEPTOS_NO c ON c.CONCEPTO_NO_ID = d.CONCEPTO_NO_ID WHERE d.PAGO_NOMINA_ID = p.PAGO_NOMINA_ID AND $ptuCond) AS EXE, " .
            "(SELECT COALESCE(SUM(d.IMPORTE_GRAVABLE), 0) FROM PAGOS_NOMINA_DET d JOIN CONCEPTOS_NO c ON c.CONCEPTO_NO_ID = d.CONCEPTO_NO_ID WHERE d.PAGO_NOMINA_ID = p.PAGO_NOMINA_ID AND $ptuCond) AS GRAV, " .
            $sub("c.ID_INTERNO = '8'") . " AS ISR " .
            "FROM PAGOS_NOMINA p JOIN EMPLEADOS e ON e.EMPLEADO_ID = p.EMPLEADO_ID LEFT JOIN DEPTOS_NO dp ON dp.DEPTO_NO_ID = e.DEPTO_NO_ID " .
            "WHERE p.TIPO_NOM = 'R' AND p.FECHA BETWEEN '$anio-01-01' AND '$anio-12-31'$w");
        $nominas = array();
        foreach ($this->oq($empresa, "SELECT n.NOMINA_ID AS ID, n.FECHA_PAGO AS FP, n.IMPORTE_REPARTO_PTU AS IMP, n.PCTJE_INGRESOS_PTU AS PCT, " .
                     "n.DIAS_TRAB_MIN_PTU AS DMIN, n.INGRESO_MAX_PTU AS IMAX FROM NOMINAS n WHERE n.TIPO_NOM = 'R' AND n.FECHA_PAGO BETWEEN '$anio-01-01' AND '" . ($anio + 1) . "-01-31'") as $n)
            $nominas[(int) $n['ID']] = array('id' => (int) $n['ID'], 'pago' => self::f($n['FP']), 'importe' => (float) $n['IMP'], 'pctIngresos' => (float) $n['PCT'],
                'diasMinimos' => (int) $n['DMIN'], 'ingresoMaximo' => (float) $n['IMAX'], 'pagos' => 0, 'pagado' => 0);
        $campos = array('ptu', 'exento', 'gravable', 'otrasPercep', 'isr', 'otrasDeduc', 'neto');
        $emps = array(); $noAplicados = 0;
        foreach ($pagos as $p) {
            $id = (int) $p['EID'];
            if (!isset($emps[$id])) $emps[$id] = array('numero' => $p['NUMERO'], 'nombre' => self::t($p['NOMBRE']), 'rfc' => self::t($p['RFC']),
                'estatus' => self::t($p['EST']), 'departamento' => self::t($p['DEPTO']), 'fechas' => array(), 'formaPago' => $p['FPAGO'], 'pagos' => 0) + array_fill_keys($campos, 0);
            $x = &$emps[$id];
            $tp = (float) $p['TP']; $tr = (float) $p['TR']; $ptu = (float) $p['PTU']; $isr = (float) $p['ISR'];
            $x['pagos']++; $x['fechas'][] = self::f($p['FECHA']);
            $x['ptu'] += $ptu; $x['exento'] += (float) $p['EXE']; $x['gravable'] += (float) $p['GRAV'];
            $x['otrasPercep'] += $tp - $ptu; $x['isr'] += $isr; $x['otrasDeduc'] += $tr - $isr; $x['neto'] += $tp - $tr;
            unset($x);
            if (isset($nominas[(int) $p['NID']])) { $nominas[(int) $p['NID']]['pagos']++; $nominas[(int) $p['NID']]['pagado'] += $ptu; }
            if ($p['APL'] !== 'S') $noAplicados++;
        }
        $tot = array('empleados' => 0, 'pagos' => 0) + array_fill_keys($campos, 0);
        foreach ($emps as &$x) {
            foreach ($campos as $k) { $x[$k] = round($x[$k], 2); $tot[$k] += $x[$k]; }
            $x['fechas'] = array_values(array_unique($x['fechas'])); sort($x['fechas']);
            $tot['empleados']++; $tot['pagos'] += $x['pagos'];
        }
        unset($x);
        foreach ($campos as $k) $tot[$k] = round($tot[$k], 2);
        foreach ($nominas as $k => $n) { if (!$n['pagos']) unset($nominas[$k]); else $nominas[$k]['pagado'] = round($n['pagado'], 2); }
        $emps = array_values($emps);
        $ord = isset($o['orden']) ? $o['orden'] : 'numero';
        usort($emps, function ($a, $b) use ($ord) {
            if ($ord === 'nombre') return strcmp($a['nombre'], $b['nombre']);
            if ($ord === 'departamento') { $c = strcmp((string) $a['departamento'], (string) $b['departamento']); if ($c) return $c; }
            return strnatcmp($a['numero'], $b['numero']);
        });
        return array('nomina' => array('id' => 0, 'pago' => "$anio-12-31", 'del' => "$anio-01-01", 'al' => "$anio-12-31", 'tipo' => 'R', 'dias' => 0, 'frecuencia' => ''),
            'ejercicio' => $anio, 'empleados' => $emps, 'totales' => $tot, 'nominasPtu' => array_values($nominas), 'noAplicados' => $noAplicados);
    }

    /**
     * Determinación del reparto de utilidades (como Microsip) de una nómina de PTU (tipo R): con los parámetros de la nómina
     * (importe a repartir, % por ingresos, días mínimos, ingreso máximo) reparte entre los empleados con pagos en el ejercicio
     * (el año anterior al pago). Así lo calcula Microsip (verificado al centavo con 1,361 pagos de PROCESOS_SECOS 2019):
     *   días = días trabajados + días de vacaciones de los pagos del ejercicio + días de incapacidad por maternidad (RAMO M)
     *          o riesgo de trabajo (R) dentro del ejercicio (la enfermedad general no cuenta, LFT art. 127-IV);
     *   ingresos = BASE_PTU acumulada (tope: el ingreso máximo, si lo hay);
     *   no participan los eventuales (contrato E) con menos de los días mínimos (LFT art. 127-VII), ni los marcados sin PTU
     *   o como director/administrador/gerente general (LFT art. 127-I);
     *   PTU = importe × %días × días / Σdías + importe × %ingresos × ingresos / Σingresos, redondeada a centavos.
     * Compara con lo pagado en la nómina (concepto de PTU de la nómina). Los filtros de grupo solo limitan la lista, no el reparto.
     */
    public function determinacionPtu($empresa, $nominaId, array $o)
    {
        $nom = $this->oq($empresa, "SELECT n.NOMINA_ID AS ID, n.FECHA_PAGO AS FP, n.TIPO_NOM AS TN, n.IMPORTE_REPARTO_PTU AS IMP, n.PCTJE_INGRESOS_PTU AS PCT, " .
            "n.DIAS_TRAB_MIN_PTU AS DMIN, n.INGRESO_MAX_PTU AS IMAX, n.CONCEPTO_PTU_ID AS CPTU, f.NOMBRE AS FREC " .
            "FROM NOMINAS n LEFT JOIN FRECUENCIAS_PAGO f ON f.FREPAG_ID = n.FREPAG_ID WHERE n.NOMINA_ID = " . (int) $nominaId);
        if (!$nom) throw new Exception('No se encontró la nómina.');
        $n = $nom[0];
        if (self::t($n['TN']) !== 'R') throw new Exception('La nómina no es de reparto de utilidades.');
        $pago = self::f($n['FP']); $anio = (int) substr($pago, 0, 4) - 1;
        $imp = (float) $n['IMP']; $pctIng = (float) $n['PCT']; $dmin = (int) $n['DMIN']; $imax = (float) $n['IMAX']; $cptu = (int) $n['CPTU'];
        $acu = $this->oq($empresa,
            "SELECT p.EMPLEADO_ID AS EID, SUM(p.DIAS_TRAB) AS DT, SUM(p.DIAS_VAC) AS DV, SUM(p.BASE_PTU) AS B, COUNT(*) AS NP, " .
            "MIN(p.FECHA) AS F1, MAX(p.FECHA) AS F2 FROM PAGOS_NOMINA p " .
            "WHERE p.FECHA BETWEEN '$anio-01-01' AND '$anio-12-31' AND p.TIPO_NOM <> 'R' GROUP BY p.EMPLEADO_ID");
        $ids = array(); foreach ($acu as $r) $ids[] = (int) $r['EID'];
        // Datos del empleado (en bloques: la lista IN de Firebird admite 1,500 elementos)
        $emp = array();
        foreach (array_chunk($ids, 1000) as $bloque)
            foreach ($this->oq($empresa, "SELECT e.EMPLEADO_ID AS EID, TRIM(e.NUMERO) AS NUMERO, e.NOMBRE_COMPLETO AS NOMBRE, e.ESTATUS AS EST, " .
                         "e.CONTRATO AS CONTRATO, e.PTU AS PTU, e.ES_DIR_ADMR_GTE_GRAL AS DIR, e.FECHA_INGRESO AS FING, dp.NOMBRE AS DEPTO " .
                         "FROM EMPLEADOS e LEFT JOIN DEPTOS_NO dp ON dp.DEPTO_NO_ID = e.DEPTO_NO_ID WHERE e.EMPLEADO_ID IN (" . implode(',', $bloque) . ")") as $r)
                $emp[(int) $r['EID']] = $r;
        // Incapacidades por maternidad y riesgo de trabajo dentro del ejercicio
        $inc = array(); $y1 = strtotime("$anio-01-01"); $y2 = strtotime("$anio-12-31");
        foreach ($this->oq($empresa, "SELECT i.EMPLEADO_ID AS EID, i.FECHA AS F, i.DIAS AS D FROM INCAPACIDADES i WHERE i.RAMO IN ('M', 'R') " .
                     "AND i.FECHA BETWEEN '" . ($anio - 1) . "-01-01' AND '$anio-12-31'") as $r) {
            $a = strtotime(self::f($r['F'])); $b = $a + ((int) $r['D'] - 1) * 86400;
            $d = (int) round((min($b, $y2) - max($a, $y1)) / 86400) + 1;
            if ($d > 0) $inc[(int) $r['EID']] = (isset($inc[(int) $r['EID']]) ? $inc[(int) $r['EID']] : 0) + $d;
        }
        // Lo pagado en la nómina de PTU
        $pagado = array(); $conPago = array();
        foreach ($this->oq($empresa, "SELECT p.EMPLEADO_ID AS EID, (SELECT COALESCE(SUM(d.IMPORTE), 0) FROM PAGOS_NOMINA_DET d WHERE d.PAGO_NOMINA_ID = p.PAGO_NOMINA_ID " .
                     "AND d.CONCEPTO_NO_ID = $cptu) AS PTU FROM PAGOS_NOMINA p WHERE p.NOMINA_ID = " . (int) $nominaId) as $r) {
            $pagado[(int) $r['EID']] = (isset($pagado[(int) $r['EID']]) ? $pagado[(int) $r['EID']] : 0) + (float) $r['PTU'];
            $conPago[(int) $r['EID']] = true;
        }
        // Filtro del grupo (solo para la lista)
        $w = str_replace('p.', 'e.', self::filtroGrupo($o)); $enGrupo = null;
        if ($w !== '') { $enGrupo = array(); foreach ($this->oq($empresa, "SELECT e.EMPLEADO_ID AS EID FROM EMPLEADOS e WHERE 1 = 1$w") as $r) $enGrupo[(int) $r['EID']] = true; }

        $lista = array(); $sumD = 0; $sumI = 0;
        foreach ($acu as $r) {
            $id = (int) $r['EID']; $e = isset($emp[$id]) ? $emp[$id] : array();
            $dias = round((float) $r['DT'] + (float) $r['DV'] + (isset($inc[$id]) ? $inc[$id] : 0), 4);
            $ing = (float) $r['B']; if ($imax > 0 && $ing > $imax) $ing = $imax;
            $contrato = isset($e['CONTRATO']) ? self::t($e['CONTRATO']) : '';
            $motivo = '';
            if ($dias <= 0 && $ing <= 0) $motivo = 'Sin días ni ingresos';
            elseif (isset($e['PTU']) && self::t($e['PTU']) === 'N') $motivo = 'No participa en la PTU';
            elseif (!empty($e['DIR']) && (int) $e['DIR'] === 1) $motivo = 'Director, administrador o gerente general';
            elseif ($contrato === 'E' && $dias < $dmin) $motivo = 'Eventual con menos de ' . $dmin . ' días';
            if ($motivo === '') { $sumD += $dias; $sumI += $ing; }
            if ($enGrupo !== null && !isset($enGrupo[$id])) continue;
            if ($motivo === 'Sin días ni ingresos' && !isset($conPago[$id])) continue;
            $lista[$id] = array('id' => $id, 'numero' => isset($e['NUMERO']) ? $e['NUMERO'] : (string) $id, 'nombre' => isset($e['NOMBRE']) ? self::t($e['NOMBRE']) : '',
                'estatus' => isset($e['EST']) ? self::t($e['EST']) : '', 'departamento' => isset($e['DEPTO']) ? self::t($e['DEPTO']) : '',
                'contrato' => $contrato, 'ingreso' => isset($e['FING']) ? self::f($e['FING']) : null, 'pagos' => (int) $r['NP'],
                'diasTrab' => (float) $r['DT'], 'diasVac' => (float) $r['DV'], 'diasIncap' => isset($inc[$id]) ? $inc[$id] : 0, 'dias' => $dias,
                'ingresos' => $ing, 'motivo' => $motivo, 'pagado' => isset($pagado[$id]) ? round($pagado[$id], 2) : null);
        }
        $fD = $sumD > 0 ? $imp * (100 - $pctIng) / 100 / $sumD : 0; $fI = $sumI > 0 ? $imp * $pctIng / 100 / $sumI : 0;
        $tot = array('empleados' => 0, 'participan' => 0, 'dias' => 0, 'ingresos' => 0, 'ptuDias' => 0, 'ptuIngresos' => 0, 'ptu' => 0, 'pagado' => 0, 'diferencias' => 0);
        foreach ($lista as &$x) {
            $x['ptuDias'] = $x['motivo'] === '' ? $fD * $x['dias'] : 0; $x['ptuIngresos'] = $x['motivo'] === '' ? $fI * $x['ingresos'] : 0;
            $x['ptu'] = round($x['ptuDias'] + $x['ptuIngresos'], 2);
            $x['diferencia'] = $x['pagado'] === null ? null : round($x['pagado'] - $x['ptu'], 2);
            $tot['empleados']++; if ($x['motivo'] === '') $tot['participan']++;
            $tot['dias'] += $x['motivo'] === '' ? $x['dias'] : 0; $tot['ingresos'] += $x['motivo'] === '' ? $x['ingresos'] : 0;
            $tot['ptuDias'] += $x['ptuDias']; $tot['ptuIngresos'] += $x['ptuIngresos']; $tot['ptu'] += $x['ptu']; $tot['pagado'] += (float) $x['pagado'];
            if ($x['diferencia'] !== null ? abs($x['diferencia']) >= 0.005 : $x['ptu'] > 0) $tot['diferencias']++;
        }
        unset($x);
        foreach (array('ptuDias', 'ptuIngresos', 'ptu', 'pagado') as $k) $tot[$k] = round($tot[$k], 2);
        $lista = array_values($lista);
        $ord = isset($o['orden']) ? $o['orden'] : 'numero';
        usort($lista, function ($a, $b) use ($ord) {
            if ($ord === 'departamento') { $c = strcmp((string) $a['departamento'], (string) $b['departamento']); if ($c) return $c; }
            return $ord === 'nombre' ? strcmp($a['nombre'], $b['nombre']) : strnatcmp($a['numero'], $b['numero']);
        });
        return array('nomina' => array('id' => (int) $nominaId, 'pago' => $pago, 'del' => "$anio-01-01", 'al' => "$anio-12-31", 'tipo' => 'R', 'dias' => 0,
                'frecuencia' => self::t($n['FREC'])),
            'empleados' => $lista, 'totales' => $tot,
            'reparto' => array('ejercicio' => $anio, 'importe' => $imp, 'pctIngresos' => $pctIng, 'pctDias' => 100 - $pctIng, 'diasMinimos' => $dmin,
                'ingresoMaximo' => $imax, 'sumaDias' => round($sumD, 4), 'sumaIngresos' => round($sumI, 2), 'factorDias' => $fD, 'factorIngresos' => $fI,
                'grupo' => $enGrupo !== null));
    }

    /**
     * Períodos vacacionales (como Microsip, calculados: la tabla PERIODOS_VAC de Microsip está vacía en todas las empresas).
     * Cada año de servicio cumplido (aniversario de FECHA_INGRESO) da derecho a los días de vacaciones de la tabla de antigüedades
     * del empleado (TABLAS_NO_DET.CUOTA1 con LIMITE_INFERIOR <= años); se disfrutan en el año que sigue al aniversario:
     * disfrutados = VACACIONES con fecha inicial en [aniversario, siguiente aniversario). El período en curso es el del último aniversario.
     * @param array $o grupo/valor, orden, estatus (A | AI), periodos (cuántos de los últimos; 0 = todos), soloPendientes, corte (Y-m-d)
     */
    public function periodosVacacionales($empresa, array $o)
    {
        $corte = isset($o['corte']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $o['corte']) ? $o['corte'] : date('Y-m-d');
        $nPer = isset($o['periodos']) ? (int) $o['periodos'] : 3;
        $w = str_replace('p.', 'e.', self::filtroGrupo($o));
        $w .= (isset($o['estatus']) && $o['estatus'] === 'AI') ? " AND e.ESTATUS IN ('A', 'I')" : " AND e.ESTATUS = 'A'";
        $emps = $this->oq($empresa, "SELECT e.EMPLEADO_ID AS EID, TRIM(e.NUMERO) AS NUMERO, e.NOMBRE_COMPLETO AS NOMBRE, e.ESTATUS AS EST, " .
            "e.FECHA_INGRESO AS FING, e.TABLA_ANTIG_ID AS TABLA, dp.NOMBRE AS DEPTO, pu.NOMBRE AS PUESTO FROM EMPLEADOS e " .
            "LEFT JOIN DEPTOS_NO dp ON dp.DEPTO_NO_ID = e.DEPTO_NO_ID LEFT JOIN PUESTOS_NO pu ON pu.PUESTO_NO_ID = e.PUESTO_NO_ID " .
            "WHERE e.FECHA_INGRESO IS NOT NULL AND e.FECHA_INGRESO <= '$corte'$w");
        $tablas = array(); $ids = array();
        foreach ($emps as $e) if ($e['TABLA']) $ids[(int) $e['TABLA']] = true;
        if ($ids) foreach ($this->oq($empresa, "SELECT d.TABLA_NO_ID AS T, d.LIMITE_INFERIOR AS LI, d.CUOTA1 AS DIAS, d.PCTJE1 AS PRIMA FROM TABLAS_NO_DET d " .
                     "WHERE d.TABLA_NO_ID IN (" . implode(',', array_keys($ids)) . ") ORDER BY d.TABLA_NO_ID, d.LIMITE_INFERIOR") as $r)
            $tablas[(int) $r['T']][] = array('desde' => (float) $r['LI'], 'dias' => (float) $r['DIAS'], 'prima' => (float) $r['PRIMA']);
        // Vacaciones de esos empleados (las del período más antiguo que se muestra en adelante)
        $vac = array();
        $desde = $nPer > 0 ? date('Y-m-d', strtotime($corte . ' -' . ($nPer + 1) . ' years')) : '1900-01-01';
        foreach ($this->oq($empresa, "SELECT v.EMPLEADO_ID AS EID, v.FECHA_INICIAL AS F, v.DIAS AS D FROM VACACIONES v JOIN EMPLEADOS e ON e.EMPLEADO_ID = v.EMPLEADO_ID " .
                     "WHERE v.FECHA_INICIAL >= '$desde' AND v.FECHA_INICIAL <= '$corte'$w") as $r)
            $vac[(int) $r['EID']][] = array(self::f($r['F']), (float) $r['D']);
        $aniv = function ($ing, $k) {   // k-ésimo aniversario (29 de febrero → 28 en años no bisiestos)
            $y = (int) substr($ing, 0, 4) + $k; $md = substr($ing, 5);
            if ($md === '02-29' && !checkdate(2, 29, $y)) $md = '02-28';
            return $y . '-' . $md;
        };
        $lista = array(); $tot = array('empleados' => 0, 'derecho' => 0, 'disfrutados' => 0, 'pendientes' => 0, 'sinTabla' => 0);
        foreach ($emps as $e) {
            $id = (int) $e['EID']; $ing = self::f($e['FING']); $tabla = isset($tablas[(int) $e['TABLA']]) ? $tablas[(int) $e['TABLA']] : null;
            $anios = 0; while ($aniv($ing, $anios + 1) <= $corte) $anios++;
            $periodos = array(); $antesPrimero = 0;
            $k0 = $nPer > 0 ? max(1, $anios - $nPer + 1) : 1;
            for ($k = $k0; $k <= $anios; $k++) {
                $ini = $aniv($ing, $k); $fin = $aniv($ing, $k + 1);
                $der = null; $prima = null;
                if ($tabla) foreach ($tabla as $t) if ($t['desde'] <= $k) { $der = $t['dias']; $prima = $t['prima']; }
                $dis = 0; foreach (isset($vac[$id]) ? $vac[$id] : array() as $v) if ($v[0] >= $ini && $v[0] < $fin) $dis += $v[1];
                $periodos[] = array('anio' => $k, 'inicio' => $ini, 'fin' => date('Y-m-d', strtotime($fin . ' -1 day')), 'enCurso' => $fin > $corte,
                    'derecho' => $der, 'prima' => $prima, 'disfrutados' => round($dis, 2), 'pendientes' => $der === null ? null : round($der - $dis, 2));
            }
            // Vacaciones adelantadas: antes del primer aniversario (aún sin derecho)
            if ($anios === 0) foreach (isset($vac[$id]) ? $vac[$id] : array() as $v) if ($v[0] >= $ing) $antesPrimero += $v[1];
            $pend = 0; foreach ($periodos as $p) $pend += (float) $p['pendientes'];
            if (!empty($o['soloPendientes']) && $pend <= 0) continue;
            $x = array('numero' => $e['NUMERO'], 'nombre' => self::t($e['NOMBRE']), 'estatus' => self::t($e['EST']), 'departamento' => self::t($e['DEPTO']),
                'puesto' => self::t($e['PUESTO']), 'ingreso' => $ing, 'antiguedad' => $anios, 'sinTabla' => !$tabla, 'periodos' => $periodos,
                'adelantados' => round($antesPrimero, 2), 'pendientes' => round($pend, 2));
            $lista[] = $x;
            $tot['empleados']++; $tot['pendientes'] += $pend; if (!$tabla) $tot['sinTabla']++;
            foreach ($periodos as $p) { $tot['derecho'] += (float) $p['derecho']; $tot['disfrutados'] += $p['disfrutados']; }
        }
        foreach (array('derecho', 'disfrutados', 'pendientes') as $k) $tot[$k] = round($tot[$k], 2);
        $ord = isset($o['orden']) ? $o['orden'] : 'numero';
        usort($lista, function ($a, $b) use ($ord) {
            if ($ord === 'departamento') { $c = strcmp((string) $a['departamento'], (string) $b['departamento']); if ($c) return $c; }
            return $ord === 'nombre' ? strcmp($a['nombre'], $b['nombre']) : strnatcmp($a['numero'], $b['numero']);
        });
        return array('nomina' => array('id' => 0, 'pago' => $corte, 'del' => null, 'al' => null, 'tipo' => '', 'dias' => 0, 'frecuencia' => ''),
            'empleados' => $lista, 'totales' => $tot, 'vacaciones' => array('corte' => $corte, 'periodos' => $nPer));
    }

    /**
     * Relaciones de conceptos periódicos (Microsip): por concepto, los empleados que lo tienen asignado (CONCEPTOS_EMP) con su cuota
     * (en $, %, UMA o por fórmula según CONCEPTOS_NO.SIMBOLO_CUOTA), el ahorro de la empresa, la vigencia y si está suspendido;
     * además lo que se le aplicó en el último pago de nómina que lo trae (para comparar la cuota con el descuento real).
     * $o: estatus (A | AI | T), concepto ("P|clave" / "R|clave"), suspendidos (incluirlos), vencidos (incluir vigencias ya terminadas).
     */
    public function conceptosPeriodicos($empresa, array $o)
    {
        $hoy = date('Y-m-d');
        $w = str_replace('p.', 'e.', self::filtroGrupo($o));
        $est = isset($o['estatus']) ? $o['estatus'] : 'A';
        if ($est === 'A') $w .= " AND e.ESTATUS = 'A'"; elseif ($est === 'AI') $w .= " AND e.ESTATUS IN ('A', 'I')";
        if (!empty($o['concepto']) && preg_match('/^([PR])\|(.+)$/', $o['concepto'], $mc))
            $w .= " AND c.NATURALEZA = '{$mc[1]}' AND TRIM(c.CLAVE) = '" . str_replace("'", "''", $mc[2]) . "'";
        if (empty($o['suspendidos'])) $w .= " AND ce.SUSPENDIDO <> 'S'";
        if (empty($o['vencidos'])) $w .= " AND NOT (ce.VIGENCIA = 'S' AND ce.FECHA_FIN_VIGENCIA < '$hoy')";
        $rows = $this->oq($empresa, "SELECT ce.CONCEPTO_NO_ID AS CID, TRIM(c.CLAVE) AS CLAVE, c.NOMBRE AS CONCEPTO, c.NATURALEZA AS NAT, c.TIPO AS TIPO, " .
            "c.SIMBOLO_CUOTA AS SIMB, ce.CUOTA AS CUOTA, ce.AHORRO_EMPRESA AS AHORRO, ce.VIGENCIA AS VIG, ce.FECHA_INI_VIGENCIA AS VINI, " .
            "ce.FECHA_FIN_VIGENCIA AS VFIN, ce.SUSPENDIDO AS SUSP, TRIM(e.NUMERO) AS NUMERO, e.NOMBRE_COMPLETO AS NOMBRE, e.ESTATUS AS EST, dp.NOMBRE AS DEPTO, " .
            "(SELECT FIRST 1 CAST(p.FECHA AS VARCHAR(10)) || '|' || CAST(d.IMPORTE AS VARCHAR(20)) FROM PAGOS_NOMINA_DET d JOIN PAGOS_NOMINA p ON p.PAGO_NOMINA_ID = d.PAGO_NOMINA_ID " .
            "WHERE p.EMPLEADO_ID = ce.EMPLEADO_ID AND d.CONCEPTO_NO_ID = ce.CONCEPTO_NO_ID ORDER BY p.FECHA DESC, p.PAGO_NOMINA_ID DESC) AS ULT " .
            "FROM CONCEPTOS_EMP ce JOIN CONCEPTOS_NO c ON c.CONCEPTO_NO_ID = ce.CONCEPTO_NO_ID JOIN EMPLEADOS e ON e.EMPLEADO_ID = ce.EMPLEADO_ID " .
            "LEFT JOIN DEPTOS_NO dp ON dp.DEPTO_NO_ID = e.DEPTO_NO_ID WHERE 1 = 1$w");
        $conceptos = array();
        foreach ($rows as $r) {
            $cid = (int) $r['CID'];
            if (!isset($conceptos[$cid])) $conceptos[$cid] = array('clave' => $r['CLAVE'], 'concepto' => self::t($r['CONCEPTO']), 'naturaleza' => $r['NAT'],
                'ahorro' => $r['TIPO'] === 'A', 'simbolo' => trim((string) $r['SIMB']) ?: '$', 'empleados' => array(),
                'n' => 0, 'suspendidos' => 0, 'cuota' => 0, 'ahorroEmpresa' => 0, 'ultimo' => 0);
            $ult = $r['ULT'] ? explode('|', $r['ULT']) : null;
            $fin = $r['VIG'] === 'S' ? self::f($r['VFIN']) : null;
            $x = array('numero' => $r['NUMERO'], 'nombre' => self::t($r['NOMBRE']), 'estatus' => $r['EST'], 'departamento' => self::t($r['DEPTO']),
                'cuota' => (float) $r['CUOTA'], 'ahorroEmpresa' => (float) $r['AHORRO'], 'vigencia' => $r['VIG'] === 'S',
                'vigDel' => $r['VIG'] === 'S' ? self::f($r['VINI']) : null, 'vigAl' => $fin, 'vencido' => $fin && $fin < $hoy,
                'suspendido' => $r['SUSP'] === 'S', 'ultFecha' => $ult ? $ult[0] : null, 'ultImporte' => $ult ? (float) $ult[1] : null);
            $c = &$conceptos[$cid];
            $c['empleados'][] = $x; $c['n']++; if ($x['suspendido']) $c['suspendidos']++;
            $c['cuota'] += $x['cuota']; $c['ahorroEmpresa'] += $x['ahorroEmpresa']; $c['ultimo'] += (float) $x['ultImporte'];
            unset($c);
        }
        $ord = isset($o['orden']) ? $o['orden'] : 'numero';
        foreach ($conceptos as &$c) {
            usort($c['empleados'], function ($a, $b) use ($ord) {
                if ($ord === 'departamento') { $k = strcmp((string) $a['departamento'], (string) $b['departamento']); if ($k) return $k; }
                return $ord === 'nombre' ? strcmp($a['nombre'], $b['nombre']) : strnatcmp($a['numero'], $b['numero']);
            });
            foreach (array('cuota', 'ahorroEmpresa', 'ultimo') as $k) $c[$k] = round($c[$k], 2);
        }
        unset($c);
        uasort($conceptos, function ($a, $b) { return strcmp($a['naturaleza'], $b['naturaleza']) ?: strnatcmp($a['clave'], $b['clave']); });   // percepciones primero
        $nEmp = array(); foreach ($rows as $r) $nEmp[$r['NUMERO']] = true;
        return array('nomina' => array('id' => 0, 'pago' => $hoy, 'del' => null, 'al' => null, 'tipo' => '', 'dias' => 0, 'frecuencia' => ''),
            'empleados' => array(), 'conceptosPer' => array_values($conceptos),
            'periodicos' => array('estatus' => $est, 'suspendidos' => !empty($o['suspendidos']), 'vencidos' => !empty($o['vencidos']),
                'asignaciones' => count($rows), 'empleados' => count($nEmp)));
    }

    /**
     * Contratos LFT (Microsip): CONTRATOS_LFT (tipo, inicio y fin) × TIPOS_CONTRATOS_LFT (ES_TIEMPO_DETERM).
     * $vencidos = true → "Contratos LFT vencidos": solo el último contrato de cada empleado, de tiempo determinado, que terminó antes de la
     * fecha de corte o termina en los próximos $o['dias'] días. false → "Contratos LFT de los empleados": todos los contratos.
     * $o: corte (Y-m-d), dias, estatus (A | AI | T), grupo/valor, orden.
     */
    public function contratosLft($empresa, $vencidos, array $o)
    {
        $corte = !empty($o['corte']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $o['corte']) ? $o['corte'] : date('Y-m-d');
        $dias = $vencidos ? max(0, min(365, (int) (isset($o['dias']) ? $o['dias'] : 0))) : 0;
        $lim = date('Y-m-d', strtotime("$corte +$dias day"));
        $w = str_replace('p.', 'e.', self::filtroGrupo($o));
        $est = isset($o['estatus']) ? $o['estatus'] : 'A';
        if ($est === 'A') $w .= " AND e.ESTATUS = 'A'"; elseif ($est === 'AI') $w .= " AND e.ESTATUS IN ('A', 'I')";
        if ($vencidos) $w .= " AND t.ES_TIEMPO_DETERM = 'S' AND c.FECHA_FIN IS NOT NULL AND c.FECHA_FIN <= '$lim'" .
            " AND NOT EXISTS (SELECT 1 FROM CONTRATOS_LFT c2 WHERE c2.EMPLEADO_ID = c.EMPLEADO_ID AND (c2.FECHA_INICIO > c.FECHA_INICIO" .
            " OR (c2.FECHA_INICIO = c.FECHA_INICIO AND c2.CONTRATO_LFT_ID > c.CONTRATO_LFT_ID)))";
        $rows = $this->oq($empresa, "SELECT c.CONTRATO_LFT_ID AS ID, TRIM(e.NUMERO) AS NUMERO, e.NOMBRE_COMPLETO AS NOMBRE, e.ESTATUS AS EST, e.FECHA_INGRESO AS INGRESO, " .
            "dp.NOMBRE AS DEPTO, pu.NOMBRE AS PUESTO, t.NOMBRE AS TIPO, t.ES_TIEMPO_DETERM AS DET, c.FECHA_INICIO AS INI, c.FECHA_FIN AS FIN " .
            "FROM CONTRATOS_LFT c JOIN EMPLEADOS e ON e.EMPLEADO_ID = c.EMPLEADO_ID LEFT JOIN TIPOS_CONTRATOS_LFT t ON t.TIPO_CONT_LFT_ID = c.TIPO_CONT_LFT_ID " .
            "LEFT JOIN DEPTOS_NO dp ON dp.DEPTO_NO_ID = e.DEPTO_NO_ID LEFT JOIN PUESTOS_NO pu ON pu.PUESTO_NO_ID = e.PUESTO_NO_ID WHERE 1 = 1$w");
        $tc = strtotime($corte);
        $lista = array(); $res = array(); $nEmp = array();
        foreach ($rows as $r) {
            $ini = self::f($r['INI']); $fin = self::f($r['FIN']); $det = $r['DET'] !== 'N' && $fin;
            if (!$det) $estado = 'Indeterminado';
            elseif ($ini && $ini > $corte) $estado = 'Por iniciar';
            elseif ($fin < $corte) $estado = 'Vencido';
            elseif ($fin <= $lim && $vencidos) $estado = 'Por vencer';
            else $estado = 'Vigente';
            $x = array('numero' => $r['NUMERO'], 'nombre' => self::t($r['NOMBRE']), 'estatus' => $r['EST'], 'ingreso' => self::f($r['INGRESO']),
                'departamento' => self::t($r['DEPTO']), 'puesto' => self::t($r['PUESTO']), 'tipo' => self::t($r['TIPO']) ?: '(sin tipo)', 'determinado' => $det,
                'inicio' => $ini, 'fin' => $fin, 'duracion' => $det && $ini ? (int) round((strtotime($fin) - strtotime($ini)) / 86400) + 1 : null,
                'restantes' => $det ? (int) round((strtotime($fin) - $tc) / 86400) : null, 'estado' => $estado);
            $lista[] = $x; $nEmp[$x['numero']] = true;
            $k = $x['tipo'] . '|' . $estado;
            if (!isset($res[$k])) $res[$k] = array('tipo' => $x['tipo'], 'estado' => $estado, 'n' => 0);
            $res[$k]['n']++;
        }
        $ord = isset($o['orden']) ? $o['orden'] : 'numero';
        usort($lista, function ($a, $b) use ($ord, $vencidos) {
            if ($ord === 'departamento') { $k = strcmp((string) $a['departamento'], (string) $b['departamento']); if ($k) return $k; }
            $k = $ord === 'nombre' ? strcmp($a['nombre'], $b['nombre']) : strnatcmp($a['numero'], $b['numero']);
            return $k ?: strcmp((string) $a['inicio'], (string) $b['inicio']);
        });
        ksort($res);
        return array('nomina' => array('id' => 0, 'pago' => $corte, 'del' => null, 'al' => null, 'tipo' => '', 'dias' => 0, 'frecuencia' => ''),
            'empleados' => array(), 'contratos' => $lista,
            'contratosLft' => array('vencidos' => (bool) $vencidos, 'corte' => $corte, 'dias' => $dias, 'estatus' => $est,
                'resumen' => array_values($res), 'empleados' => count($nEmp)));
    }

    /**
     * Simulación de cambio de sueldos (Microsip): qué pasaría con el salario diario, por hora e integrado de cada empleado con un aumento,
     * sin cambiar nada en Microsip. El integrado se simula como lo calcula Microsip: SD × (1 + PCTJE_INTEG / 100) + la parte variable que ya
     * trae (SALARIO_INTEG actual − SD actual × factor), con tope de 25 UMA (UMA vigente de SALARIOS_MIN, zona U).
     * $o: tipoSim (P porcentaje | I importe diario | M llevar al mínimo), valorSim, minimoSim (garantizar al menos ese salario diario; 0 = no),
     *     topeSim (aplicar solo a quienes ganan hasta ese salario diario; 0 = a todos), redondeoSim (c centavos | p al peso | s al peso superior),
     *     estatus (A | AI), grupo/valor, orden.
     */
    public function simulacionSueldos($empresa, array $o)
    {
        $tipo = isset($o['tipoSim']) && in_array($o['tipoSim'], array('P', 'I', 'M'), true) ? $o['tipoSim'] : 'P';
        $valor = isset($o['valorSim']) ? max(0, (float) $o['valorSim']) : 0;
        $minimo = isset($o['minimoSim']) ? max(0, (float) $o['minimoSim']) : 0;
        if ($tipo === 'M') { $minimo = max($minimo, $valor); }
        $tope = isset($o['topeSim']) ? max(0, (float) $o['topeSim']) : 0;
        $red = isset($o['redondeoSim']) && in_array($o['redondeoSim'], array('c', 'p', 's'), true) ? $o['redondeoSim'] : 'c';
        $w = str_replace('p.', 'e.', self::filtroGrupo($o));
        $est = isset($o['estatus']) && $o['estatus'] === 'AI' ? 'AI' : 'A';
        $w .= $est === 'AI' ? " AND e.ESTATUS IN ('A', 'I')" : " AND e.ESTATUS = 'A'";
        // Salarios mínimos y UMA vigentes (el último registro de cada zona)
        $vig = array();
        foreach ($this->oq($empresa, "SELECT s.ZONA AS Z, s.FECHA_VIGENCIA AS F, s.SALARIO_DIARIO AS SD FROM SALARIOS_MIN s ORDER BY s.ZONA, s.FECHA_VIGENCIA") as $r)
            $vig[trim($r['Z'])] = array('fecha' => self::f($r['F']), 'sd' => (float) $r['SD']);
        $uma = isset($vig['U']) ? $vig['U'] : null;
        $topeSdi = $uma ? round(25 * $uma['sd'], 2) : 0;
        $rows = $this->oq($empresa, "SELECT TRIM(e.NUMERO) AS NUMERO, e.NOMBRE_COMPLETO AS NOMBRE, e.ESTATUS AS EST, e.SALARIO_DIARIO AS SD, e.SALARIO_HORA AS SH, " .
            "e.SALARIO_INTEG AS SDI, e.PCTJE_INTEG AS PCT, e.TIPO_SALARIO AS TS, e.ZONA_SALMIN AS ZONA, dp.NOMBRE AS DEPTO, pu.NOMBRE AS PUESTO FROM EMPLEADOS e " .
            "LEFT JOIN DEPTOS_NO dp ON dp.DEPTO_NO_ID = e.DEPTO_NO_ID LEFT JOIN PUESTOS_NO pu ON pu.PUESTO_NO_ID = e.PUESTO_NO_ID WHERE 1 = 1$w");
        $redondea = function ($v) use ($red) {
            if ($red === 'p') return round($v);
            if ($red === 's') return ceil(round($v, 2));
            return round($v, 2);
        };
        $tiposSal = array('0' => 'Fijo', '1' => 'Variable', '2' => 'Mixto');
        $lista = array(); $deptos = array();
        $tot = array('empleados' => 0, 'conAumento' => 0, 'alMinimo' => 0, 'topados' => 0, 'bajoMinimo' => 0, 'sd' => 0, 'sdNuevo' => 0, 'sdi' => 0, 'sdiNuevo' => 0);
        foreach ($rows as $r) {
            $sd = (float) $r['SD']; $sdi = (float) $r['SDI']; $pct = (float) $r['PCT'];
            $factor = 1 + $pct / 100;
            $variable = max(0, round($sdi - round($sd * $factor, 2), 2));
            $obs = array(); $nuevo = $sd;
            $aplica = $tope <= 0 || $sd <= $tope + 0.004;
            if ($aplica && $tipo === 'P' && $valor > 0) $nuevo = $redondea($sd * (1 + $valor / 100));
            elseif ($aplica && $tipo === 'I' && $valor > 0) $nuevo = $redondea($sd + $valor);
            if ($minimo > 0 && $nuevo < $minimo - 0.004) { $nuevo = $minimo; $obs[] = 'Al mínimo'; $tot['alMinimo']++; }
            if (!$aplica && $nuevo == $sd) $obs[] = 'Fuera del tope';
            $zona = trim((string) $r['ZONA']);
            $minZona = isset($vig[$zona]) ? $vig[$zona]['sd'] : null;
            if ($minZona && $nuevo < $minZona - 0.004) { $obs[] = 'Menor al mínimo vigente'; $tot['bajoMinimo']++; }
            $sdiNuevo = round(round($nuevo * $factor, 2) + $variable, 2);
            if ($topeSdi && $sdiNuevo > $topeSdi) { $sdiNuevo = $topeSdi; $obs[] = 'SDI topado (25 UMA)'; $tot['topados']++; }
            // Salario por hora: misma proporción que tiene hoy (SD / horas de la jornada)
            $sh = (float) $r['SH'];
            $shNuevo = $sd > 0 && $sh > 0 ? round($nuevo * $sh / $sd, 2) : 0;
            $aum = round($nuevo - $sd, 2);
            $x = array('numero' => $r['NUMERO'], 'nombre' => self::t($r['NOMBRE']), 'estatus' => $r['EST'], 'departamento' => self::t($r['DEPTO']),
                'puesto' => self::t($r['PUESTO']), 'tipoSalario' => isset($tiposSal[(string) $r['TS']]) ? $tiposSal[(string) $r['TS']] : '',
                'sd' => $sd, 'sdNuevo' => $nuevo, 'aumento' => $aum, 'pctAumento' => $sd > 0 ? round($aum / $sd * 100, 2) : 0,
                'sh' => $sh, 'shNuevo' => $shNuevo, 'pctInteg' => $pct, 'variable' => $variable, 'sdi' => $sdi, 'sdiNuevo' => $sdiNuevo,
                'mensual' => round($aum * 30.4, 2), 'anual' => round($aum * 365, 2), 'obs' => $obs);
            $lista[] = $x;
            $tot['empleados']++; if ($aum > 0) $tot['conAumento']++;
            foreach (array('sd', 'sdNuevo', 'sdi', 'sdiNuevo') as $k) $tot[$k] += $x[$k];
            $dk = (string) $x['departamento'];
            if (!isset($deptos[$dk])) $deptos[$dk] = array('departamento' => $dk, 'empleados' => 0, 'conAumento' => 0, 'sd' => 0, 'sdNuevo' => 0, 'sdi' => 0, 'sdiNuevo' => 0);
            $deptos[$dk]['empleados']++; if ($aum > 0) $deptos[$dk]['conAumento']++;
            foreach (array('sd', 'sdNuevo', 'sdi', 'sdiNuevo') as $k) $deptos[$dk][$k] += $x[$k];
        }
        foreach (array('sd', 'sdNuevo', 'sdi', 'sdiNuevo') as $k) $tot[$k] = round($tot[$k], 2);
        $tot['aumento'] = round($tot['sdNuevo'] - $tot['sd'], 2);
        $tot['mensual'] = round($tot['aumento'] * 30.4, 2); $tot['anual'] = round($tot['aumento'] * 365, 2);
        $tot['pctAumento'] = $tot['sd'] > 0 ? round($tot['aumento'] / $tot['sd'] * 100, 2) : 0;
        foreach ($deptos as &$dp) {
            foreach (array('sd', 'sdNuevo', 'sdi', 'sdiNuevo') as $k) $dp[$k] = round($dp[$k], 2);
            $dp['aumento'] = round($dp['sdNuevo'] - $dp['sd'], 2); $dp['mensual'] = round($dp['aumento'] * 30.4, 2); $dp['anual'] = round($dp['aumento'] * 365, 2);
        }
        unset($dp);
        ksort($deptos, SORT_NATURAL | SORT_FLAG_CASE);
        $ord = isset($o['orden']) ? $o['orden'] : 'numero';
        usort($lista, function ($a, $b) use ($ord) {
            if ($ord === 'departamento') { $c = strcmp((string) $a['departamento'], (string) $b['departamento']); if ($c) return $c; }
            return $ord === 'nombre' ? strcmp($a['nombre'], $b['nombre']) : strnatcmp($a['numero'], $b['numero']);
        });
        $minGeneral = null; foreach (array('A', 'B', 'C') as $z) if (isset($vig[$z])) { $minGeneral = $vig[$z]; break; }
        return array('nomina' => array('id' => 0, 'pago' => date('Y-m-d'), 'del' => null, 'al' => null, 'tipo' => '', 'dias' => 0, 'frecuencia' => ''),
            'empleados' => array(), 'simEmpleados' => $lista, 'simDeptos' => array_values($deptos), 'simTotales' => $tot,
            'simulacion' => array('tipo' => $tipo, 'valor' => $valor, 'minimo' => $minimo, 'tope' => $tope, 'redondeo' => $red, 'estatus' => $est,
                'uma' => $uma, 'topeSdi' => $topeSdi, 'minimoVigente' => $minGeneral));
    }

    /** Catálogos del IMSS de las incapacidades por riesgo de trabajo (INCAPACIDADES.TIPO_RIESGO, SECUELA, CONTROL_INCAP). */
    public static $tiposRiesgo = array('1' => 'Accidente de trabajo', '2' => 'Accidente de trayecto', '3' => 'Enfermedad de trabajo');
    public static $secuelas = array('0' => 'Ninguna', '1' => 'Incapacidad temporal', '2' => 'Valuación inicial provisional', '3' => 'Valuación inicial definitiva',
        '4' => 'Defunción', '5' => 'Recaída', '6' => 'Valuación posterior a la fecha de alta', '7' => 'Revaluación provisional', '8' => 'Recaída sin alta médica',
        '9' => 'Revaluación definitiva');
    public static $controlesIncap = array('0' => 'Ninguno', '1' => 'Única', '2' => 'Inicial', '3' => 'Subsecuente', '4' => 'Alta médica o ST-2',
        '5' => 'Valuación o ST-3', '6' => 'Defunción o ST-3', '7' => 'Prenatal', '8' => 'Enlace', '9' => 'Postnatal');

    /**
     * Declaración anual de riesgos de trabajo (como Microsip / SUA): determinación de la prima de riesgo de trabajo por registro patronal
     * del año calendario (LSS art. 72): prima = [(S/365) + V × (I + D)] × (F/N) + M, con V = 28, F = 2.3, M = 0.005;
     * S = días subsidiados por incapacidad temporal en el año, I = suma de los porcentajes de incapacidad permanente / 100,
     * D = defunciones, N = trabajadores promedio expuestos (días cotizados / 365). Los accidentes de trayecto no cuentan.
     * La nueva prima sube o baja como máximo 1 punto contra la anterior y queda entre 0.5% y 15% (LSS art. 74).
     * El IMSS declara por registro patronal: con $o['todas'] se suman las empresas de Microsip que comparten el registro.
     * El registro patronal de cada empleado es el que tiene hoy en Microsip.
     */
    public function riesgosTrabajo($empresa, $anio, array $o)
    {
        $anio = (int) $anio;
        if ($anio < 2000 || $anio > 2100) throw new Exception('Indica el año.');
        $regs = array();   // número de registro => datos
        foreach ($this->oq($empresa, "SELECT r.REG_PATRONAL_ID AS ID, TRIM(r.NUM_REG_PATRONAL) AS NUM, r.DESCRIPCION AS DESCR, r.PRIMA_RIESGO AS PRIMA, r.CLASE_RIESGO_SAT AS CLASE FROM REG_PATRONALES r") as $r) {
            $num = strtoupper(self::t($r['NUM']));
            if ($num === '' || (!empty($o['valor']) && isset($o['grupo']) && $o['grupo'] === 'registro' && (int) $r['ID'] !== (int) $o['valor'])) continue;
            $regs[$num] = array('numero' => $num, 'descripcion' => self::t($r['DESCR']), 'clase' => self::t($r['CLASE']), 'primaAnterior' => (float) $r['PRIMA'],
                'empresas' => array(), 'diasCotizados' => 0, 'S' => 0, 'I' => 0, 'D' => 0, 'casos' => array());
        }
        if (!$regs) throw new Exception('La empresa no tiene registros patronales.');
        $empresas = array();
        foreach ($this->NominaModel->empresas() as $e) if ((int) $e['id'] === (int) $empresa || !empty($o['todas'])) $empresas[(int) $e['id']] = $e['nombre'];
        $y1 = strtotime("$anio-01-01"); $y2 = strtotime("$anio-12-31"); $errores = array();
        $lista = "'" . implode("', '", array_keys($regs)) . "'";
        foreach ($empresas as $eid => $enombre) {
            try {
                $ids = array();
                foreach ($this->oq($eid, "SELECT r.REG_PATRONAL_ID AS ID, UPPER(TRIM(r.NUM_REG_PATRONAL)) AS NUM, r.PRIMA_RIESGO AS PRIMA FROM REG_PATRONALES r WHERE UPPER(TRIM(r.NUM_REG_PATRONAL)) IN ($lista)") as $r)
                    $ids[(int) $r['ID']] = array('num' => $r['NUM'], 'prima' => (float) $r['PRIMA']);
                if (!$ids) continue;
                $in = implode(',', array_keys($ids));
                $dc = array(); $act = array();
                foreach ($this->oq($eid, "SELECT e.REG_PATRONAL_ID AS RID, SUM(p.DIAS_COT) AS DC, COUNT(DISTINCT p.EMPLEADO_ID) AS EMPS FROM PAGOS_NOMINA p JOIN EMPLEADOS e ON e.EMPLEADO_ID = p.EMPLEADO_ID " .
                             "WHERE e.REG_PATRONAL_ID IN ($in) AND p.FECHA BETWEEN '$anio-01-01' AND '$anio-12-31' AND p.TIPO_NOM NOT IN ('R', 'A') GROUP BY 1") as $r) {
                    $dc[(int) $r['RID']] = (float) $r['DC']; $act[(int) $r['RID']] = (int) $r['EMPS']; }
                foreach ($ids as $rid => $x) {
                    $R = &$regs[$x['num']];
                    $R['empresas'][] = array('id' => $eid, 'nombre' => $enombre, 'diasCotizados' => isset($dc[$rid]) ? $dc[$rid] : 0,
                        'empleados' => isset($act[$rid]) ? $act[$rid] : 0, 'prima' => $x['prima']);
                    $R['diasCotizados'] += isset($dc[$rid]) ? $dc[$rid] : 0;
                    unset($R);
                }
                foreach ($this->oq($eid, "SELECT i.INCAPACIDAD_ID AS ID, i.FECHA AS F, i.DIAS AS D, i.FOLIO AS FOLIO, i.TIPO_RIESGO AS TR, i.SECUELA AS SEC, " .
                             "i.CONTROL_INCAP AS CTL, i.PORCENTAJE AS PCT, e.REG_PATRONAL_ID AS RID, TRIM(e.NUMERO) AS NUMERO, e.NOMBRE_COMPLETO AS NOMBRE, e.REG_IMSS AS IMSS " .
                             "FROM INCAPACIDADES i JOIN EMPLEADOS e ON e.EMPLEADO_ID = i.EMPLEADO_ID WHERE i.RAMO = 'R' AND e.REG_PATRONAL_ID IN ($in) " .
                             "AND i.FECHA BETWEEN '" . ($anio - 1) . "-01-01' AND '$anio-12-31'") as $r) {
                    $f = self::f($r['F']); $a = strtotime($f); $b = $a + ((int) $r['D'] - 1) * 86400;
                    $enAnio = (int) $r['D'] > 0 ? max(0, (int) round((min($b, $y2) - max($a, $y1)) / 86400) + 1) : 0;
                    $enAnioFecha = substr($f, 0, 4) === (string) $anio;
                    if (!$enAnio && !$enAnioFecha) continue;
                    $tr = trim((string) $r['TR']); $sec = trim((string) $r['SEC']); $ctl = trim((string) $r['CTL']); $pct = (float) $r['PCT'];
                    $cuenta = $tr !== '2';
                    $num = $ids[(int) $r['RID']]['num'];
                    $R = &$regs[$num];
                    if ($cuenta) {
                        $R['S'] += $enAnio;
                        if ($enAnioFecha && $pct > 0) $R['I'] += $pct / 100;
                        if ($enAnioFecha && ($sec === '4' || $ctl === '6')) $R['D']++;
                    }
                    $R['casos'][] = array('empresa' => $enombre, 'numero' => $r['NUMERO'], 'nombre' => self::t($r['NOMBRE']), 'imss' => self::t($r['IMSS']),
                        'fecha' => $f, 'folio' => self::t($r['FOLIO']), 'dias' => (int) $r['D'], 'diasAnio' => $enAnio,
                        'tipo' => isset(self::$tiposRiesgo[$tr]) ? self::$tiposRiesgo[$tr] : $tr, 'secuela' => isset(self::$secuelas[$sec]) ? self::$secuelas[$sec] : $sec,
                        'control' => isset(self::$controlesIncap[$ctl]) ? self::$controlesIncap[$ctl] : $ctl, 'porcentaje' => $pct, 'cuenta' => $cuenta,
                        'defuncion' => $sec === '4' || $ctl === '6');
                    unset($R);
                }
            } catch (Exception $ex) {
                $errores[] = $enombre . ': ' . $ex->getMessage();
            }
        }
        foreach ($regs as &$R) {
            $R['N'] = $R['diasCotizados'] / 365;
            $R['primaCalculada'] = $R['N'] > 0 ? round((($R['S'] / 365) + 28 * ($R['I'] + $R['D'])) * (2.3 / $R['N']) + 0.005, 7) * 100 : null;
            $ant = $R['primaAnterior'];
            $nueva = $R['primaCalculada'] === null ? null : $R['primaCalculada'];
            if ($nueva !== null && $ant > 0) $nueva = max($ant - 1, min($ant + 1, $nueva));
            if ($nueva !== null) $nueva = max(0.5, min(15, $nueva));
            $R['primaCalculada'] = $R['primaCalculada'] === null ? null : round($R['primaCalculada'], 5);
            $R['primaNueva'] = $nueva === null ? null : round($nueva, 5);
            usort($R['casos'], function ($a, $b) { return strcmp($a['fecha'], $b['fecha']) ?: strnatcmp($a['numero'], $b['numero']); });
        }
        unset($R);
        return array('nomina' => array('id' => 0, 'pago' => "$anio-12-31", 'del' => "$anio-01-01", 'al' => "$anio-12-31", 'tipo' => '', 'dias' => 0, 'frecuencia' => ''),
            'empleados' => array(), 'registros' => array_values($regs), 'riesgos' => array('anio' => $anio, 'todas' => !empty($o['todas']), 'errores' => $errores));
    }

    /**
     * Impuesto anual de los empleados (cálculo anual del ISR, art. 97 LISR), como lo hace Microsip en la nómina marcada
     * "Calcular ISR anual" (validado al centavo contra el "Saldo a favor por compensación anual" de 2023, 2025 y 2026):
     *   ISR anual = tarifa anual de Microsip (TABLAS_NO de tipo ID_INTERNO 'A', la del año o la anterior más reciente) sobre la suma de
     *   TOTAL_PERCEP_GRAV de los pagos con fecha en el año; ISR del ejercicio = ISR anual − subsidio causado (Σ CAS_APLICADO);
     *   diferencia = ISR retenido en el año (conceptos ID_INTERNO 8) − ISR del ejercicio: positiva = saldo a favor, negativa = a cargo.
     *   Si el ISR anual no pasa del subsidio causado: desde 2024 se devuelve todo lo retenido; antes no había ajuste.
     * No aplica (art. 97): quien no trabajó todo el año (ingreso o reingreso después del 1 de enero, o baja antes del 1 de diciembre),
     * ingresos del año mayores a $400,000, o el empleado marcado sin cálculo anual (CALC_ISR_ANUAL = N, presenta su declaración).
     * No entran los empleados con "no aplicar impuestos" (DESHAB_IMPTOS).
     * @param array $o grupo/valor, orden (numero|nombre|departamento), soloAplican (bool)
     */
    public function isrAnual($empresa, $anio, array $o)
    {
        $anio = (int) $anio;
        if ($anio < 2000 || $anio > 2100) throw new Exception('Indica el ejercicio.');
        $del = "$anio-01-01"; $al = "$anio-12-31";
        $w = self::filtroGrupo($o);
        $base = "FROM PAGOS_NOMINA p JOIN EMPLEADOS e ON e.EMPLEADO_ID = p.EMPLEADO_ID WHERE p.FECHA BETWEEN '$del' AND '$al' AND COALESCE(e.DESHAB_IMPTOS, 'N') <> 'S'$w";
        $acum = array();
        foreach ($this->oq($empresa, "SELECT p.EMPLEADO_ID AS EID, COUNT(*) AS N, SUM(p.TOTAL_PERCEP) AS TP, SUM(p.TOTAL_PERCEP_GRAV) AS TG, " .
                     "SUM(p.TOTAL_PERCEP_EXEN) AS TE, SUM(p.CAS_APLICADO) AS CAS $base GROUP BY p.EMPLEADO_ID") as $r)
            $acum[(int) $r['EID']] = array('pagos' => (int) $r['N'], 'percepciones' => (float) $r['TP'], 'gravable' => (float) $r['TG'],
                'exento' => (float) $r['TE'], 'subsidio' => (float) $r['CAS'], 'retenido' => 0.0, 'subeEntregado' => 0.0, 'pagadoMicrosip' => 0.0);
        foreach ($this->oq($empresa, "SELECT p.EMPLEADO_ID AS EID, c.ID_INTERNO AS II, SUM(d.IMPORTE) AS IMP FROM PAGOS_NOMINA_DET d " .
                     "JOIN PAGOS_NOMINA p ON p.PAGO_NOMINA_ID = d.PAGO_NOMINA_ID JOIN EMPLEADOS e ON e.EMPLEADO_ID = p.EMPLEADO_ID " .
                     "JOIN CONCEPTOS_NO c ON c.CONCEPTO_NO_ID = d.CONCEPTO_NO_ID WHERE p.FECHA BETWEEN '$del' AND '$al' " .
                     "AND COALESCE(e.DESHAB_IMPTOS, 'N') <> 'S' AND c.ID_INTERNO IN ('7', '8', 'A')$w GROUP BY p.EMPLEADO_ID, c.ID_INTERNO") as $r) {
            $id = (int) $r['EID'];
            if (!isset($acum[$id])) continue;
            $k = array('7' => 'subeEntregado', '8' => 'retenido', 'A' => 'pagadoMicrosip');
            $acum[$id][$k[self::t($r['II'])]] += (float) $r['IMP'];
        }

        // Tarifa anual del ISR de Microsip (la del año; si no la capturaron, la más reciente anterior)
        $tabla = $this->oq($empresa, "SELECT FIRST 1 t.TABLA_NO_ID AS ID, t.NOMBRE AS NOMBRE, t.ANO AS ANO FROM TABLAS_NO t JOIN TIPOS_TABLAS_NO tt " .
            "ON tt.TIPO_TABLA_NO_ID = t.TIPO_TABLA_NO_ID WHERE tt.ID_INTERNO = 'A' AND t.ANO <= $anio ORDER BY t.ANO DESC, t.TABLA_NO_ID DESC");
        if (!$tabla) throw new Exception("Microsip no tiene la tarifa anual del ISR de $anio.");
        $tarifa = array();
        foreach ($this->oq($empresa, "SELECT d.LIMITE_INFERIOR AS LI, d.CUOTA1 AS CUOTA, d.PCTJE1 AS PCT FROM TABLAS_NO_DET d WHERE d.TABLA_NO_ID = " .
                     (int) $tabla[0]['ID'] . " ORDER BY d.LIMITE_INFERIOR") as $r)
            $tarifa[] = array('li' => (float) $r['LI'], 'cuota' => (float) $r['CUOTA'], 'pct' => (float) $r['PCT']);
        $isrTarifa = function ($b) use ($tarifa) {
            $t = null;
            foreach ($tarifa as $x) { if ($b >= $x['li']) $t = $x; else break; }
            return $t ? round($t['cuota'] + ($b - $t['li']) * $t['pct'] / 100, 2) : 0.0;
        };

        // Nóminas en las que Microsip hizo el cálculo anual de este ejercicio
        $calculo = array();
        foreach ($this->oq($empresa, "SELECT n.NOMINA_ID AS ID, n.FECHA_PAGO AS FP FROM NOMINAS n WHERE n.CALCULAR_ISR_ANUAL AND EXISTS (SELECT 1 FROM PAGOS_NOMINA x " .
                     "WHERE x.NOMINA_ID = n.NOMINA_ID AND x.FECHA BETWEEN '$del' AND '$al') ORDER BY n.FECHA_PAGO") as $r)
            $calculo[] = array('id' => (int) $r['ID'], 'pago' => self::f($r['FP']));
        // Empleados que cobraron algo en esa nómina: a los que no vinieron o vinieron en ceros Microsip no les hizo el ajuste
        $enCalculo = array();
        if ($calculo) foreach ($this->oq($empresa, "SELECT DISTINCT p.EMPLEADO_ID AS EID FROM PAGOS_NOMINA p WHERE p.TOTAL_PERCEP > 0 AND p.NOMINA_ID IN (" .
                     implode(',', array_map(function ($c) { return $c['id']; }, $calculo)) . ")") as $r) $enCalculo[(int) $r['EID']] = true;

        // Datos de los empleados y sus movimientos (ingreso, reingreso, baja) hasta fin de año
        $emps = array(); $movs = array();
        foreach (array_chunk(array_keys($acum), 1000) as $ids) {
            $in = implode(',', $ids);
            foreach ($this->oq($empresa, "SELECT e.EMPLEADO_ID AS EID, TRIM(e.NUMERO) AS NUMERO, e.NOMBRE_COMPLETO AS NOMBRE, e.RFC AS RFC, " .
                         "e.FECHA_INGRESO AS FING, e.CALC_ISR_ANUAL AS CALC, dp.NOMBRE AS DEPTO FROM EMPLEADOS e " .
                         "LEFT JOIN DEPTOS_NO dp ON dp.DEPTO_NO_ID = e.DEPTO_NO_ID WHERE e.EMPLEADO_ID IN ($in)") as $r) $emps[(int) $r['EID']] = $r;
            foreach ($this->oq($empresa, "SELECT i.EMPLEADO_ID AS EID, i.TIPO AS TIPO, i.FECHA AS FECHA FROM INCIDENCIAS i " .
                         "WHERE i.TIPO IN ('I', 'R', 'B') AND i.FECHA <= '$al' AND i.EMPLEADO_ID IN ($in) ORDER BY i.FECHA") as $r)
                $movs[(int) $r['EID']][] = array('tipo' => self::t($r['TIPO']), 'fecha' => self::f($r['FECHA']));
        }

        $tope = 400000;
        $lista = array();
        $tot = array('empleados' => 0, 'aplican' => 0, 'percepciones' => 0, 'exento' => 0, 'gravable' => 0, 'isrAnual' => 0, 'subsidio' => 0,
            'isrEjercicio' => 0, 'retenido' => 0, 'aFavor' => 0, 'aCargo' => 0, 'pagadoMicrosip' => 0, 'conFavor' => 0, 'conCargo' => 0);
        foreach ($acum as $id => $a) {
            if (!isset($emps[$id])) continue;
            $e = $emps[$id];
            // Como Microsip: el año completo se mide con la fecha de ingreso (antigüedad reconocida, aunque el alta en esta empresa
            // sea posterior, p. ej. si viene de otra empresa del grupo); el último alta o reingreso del año solo se avisa.
            // Baja = la última baja hasta fin de año sin alta o reingreso posterior.
            // Reingreso (R) en el año después de una baja: no trabajó el año completo y Microsip no le hace el cálculo (111353 de la 32)
            $ingreso = self::f($e['FING']); $baja = null; $alta = null; $reingreso = null;
            foreach (isset($movs[$id]) ? $movs[$id] : array() as $m) {
                if ($m['tipo'] === 'B') $baja = $m['fecha'];
                else { $baja = null; if ($m['fecha'] > $del) $alta = $m['fecha']; if ($m['tipo'] === 'R' && $m['fecha'] > $del) $reingreso = $m['fecha']; }
            }
            if ($alta && $ingreso && $alta <= $ingreso) $alta = null;
            foreach (array('percepciones', 'gravable', 'exento', 'subsidio', 'retenido', 'subeEntregado', 'pagadoMicrosip') as $k) $a[$k] = round($a[$k], 2);
            $motivo = '';
            if (self::t($e['CALC']) === 'N') $motivo = 'Presenta su declaración (sin cálculo anual)';
            elseif ($ingreso && $ingreso > $del) $motivo = 'Ingresó el ' . date('d/m/Y', strtotime($ingreso));
            elseif ($reingreso) $motivo = 'Reingresó el ' . date('d/m/Y', strtotime($reingreso));
            elseif ($baja && $baja < "$anio-12-01") $motivo = 'Baja el ' . date('d/m/Y', strtotime($baja));
            elseif ($a['percepciones'] > $tope) $motivo = 'Ingresos mayores a $400,000';
            $isrAnual = $isrTarifa($a['gravable']);
            $ejercicio = round(max($isrAnual - $a['subsidio'], 0), 2);
            $sinAjuste = $anio < 2024 && $isrAnual <= $a['subsidio'];   // antes del decreto de mayo de 2024 no se devolvía lo retenido
            $dif = $sinAjuste ? 0.0 : round($a['retenido'] - $ejercicio, 2);
            $x = array('numero' => $e['NUMERO'], 'nombre' => self::t($e['NOMBRE']), 'rfc' => self::t($e['RFC']), 'departamento' => self::t($e['DEPTO']),
                'ingreso' => $ingreso, 'alta' => $alta, 'baja' => $baja, 'aplica' => $motivo === '', 'motivo' => $motivo, 'sinAjuste' => $sinAjuste, 'enCalculo' => isset($enCalculo[$id]),
                'isrAnual' => $isrAnual, 'isrEjercicio' => $ejercicio, 'aFavor' => $dif > 0 ? $dif : 0.0, 'aCargo' => $dif < 0 ? -$dif : 0.0) + $a;
            if (!empty($o['soloAplican']) && !$x['aplica']) continue;
            $lista[] = $x;
            $tot['empleados']++;
            foreach (array('percepciones', 'exento', 'gravable', 'retenido', 'pagadoMicrosip') as $k) $tot[$k] += $x[$k];
            if ($x['aplica']) {
                $tot['aplican']++;
                foreach (array('isrAnual', 'subsidio', 'isrEjercicio', 'aFavor', 'aCargo') as $k) $tot[$k] += $x[$k];
                if ($x['aFavor'] > 0) $tot['conFavor']++;
                if ($x['aCargo'] > 0) $tot['conCargo']++;
            }
        }
        foreach ($tot as $k => $v) if (is_float($v)) $tot[$k] = round($v, 2);
        $ord = isset($o['orden']) ? $o['orden'] : 'numero';
        usort($lista, function ($a, $b) use ($ord) {
            if ($ord === 'nombre') return strcmp($a['nombre'], $b['nombre']);
            if ($ord === 'departamento') { $c = strcmp((string) $a['departamento'], (string) $b['departamento']); if ($c) return $c; }
            return strnatcmp($a['numero'], $b['numero']);
        });
        return array('nomina' => array('id' => 0, 'pago' => $al, 'del' => $del, 'al' => $al, 'tipo' => '', 'dias' => 0, 'frecuencia' => ''),
            'empleados' => $lista, 'totales' => $tot,
            'isrAnual' => array('anio' => $anio, 'tarifa' => self::t($tabla[0]['NOMBRE']), 'tarifaAnio' => (int) $tabla[0]['ANO'], 'calculo' => $calculo,
                'soloAplican' => !empty($o['soloAplican'])));
    }

    /** Tipos de incidencia de Microsip (INCIDENCIAS.TIPO); 'P' = cambio de registro patronal (NUEVO_REG_PATRONAL_ID). */
    public static $tiposIncidencia = array('I' => 'Ingreso', 'R' => 'Reingreso', 'B' => 'Baja', 'S' => 'Cambio de salario', 'P' => 'Cambio de registro patronal');
    /** Causas de baja (catálogo del IMSS, el que usa Microsip para los avisos afiliatorios). */
    public static $causasBaja = array('1' => 'Término de contrato', '2' => 'Separación voluntaria', '3' => 'Abandono de empleo', '4' => 'Defunción',
        '5' => 'Clausura', '6' => 'Otras', '7' => 'Ausentismo', '8' => 'Rescisión de contrato', '9' => 'Jubilación', 'A' => 'Pensión');
    /** Tipo de salario para el IMSS. */
    public static $tiposSalario = array('0' => 'Fijo', '1' => 'Variable', '2' => 'Mixto');

    /**
     * Incidencias (como Microsip): ingresos, reingresos, bajas, cambios de salario y de registro patronal de los empleados
     * con fecha dentro del período, ordenadas por fecha. Tabla INCIDENCIAS de Microsip.
     * @param array $o grupo/valor (el registro patronal es el de la incidencia), orden (numero|nombre|departamento), tipoInc ('' = todas)
     */
    public function incidencias($empresa, $del, $al, array $o)
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $del) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $al)) throw new Exception('Indica el período (fechas).');
        if ($del > $al) list($del, $al) = array($al, $del);
        $w = str_replace(array('e.REG_PATRONAL_ID', 'p.'), array('i.REG_PATRONAL_ID', 'e.'), self::filtroGrupo($o));
        $t = isset($o['tipoInc']) ? $o['tipoInc'] : '';
        if ($t === 'P') $w .= ' AND i.NUEVO_REG_PATRONAL_ID IS NOT NULL';
        elseif (isset(self::$tiposIncidencia[$t])) $w .= " AND i.TIPO = '$t' AND i.NUEVO_REG_PATRONAL_ID IS NULL";
        $regs = array();
        foreach ($this->oq($empresa, "SELECT r.REG_PATRONAL_ID AS ID, TRIM(r.NUM_REG_PATRONAL) AS NUM FROM REG_PATRONALES r") as $r) $regs[(int) $r['ID']] = $r['NUM'];
        $rows = $this->oq($empresa,
            "SELECT i.INCIDENCIA_ID AS ID, i.FECHA AS FECHA, i.TIPO AS TIPO, i.REG_PATRONAL_ID AS REG, i.NUEVO_REG_PATRONAL_ID AS NREG, " .
            "i.SALARIO_DIARIO AS SD, i.SALARIO_HORA AS SH, i.SALARIO_INTEG AS SDI, i.CAUSA_BAJA AS CAUSA, i.FECHA_DEFUNCION AS FDEF, " .
            "i.TIPO_SALARIO AS TSAL, i.PCTJE_INTEG AS PCT, i.PERCEP_VAR_DIARIA AS VAR, i.FORMA_EMITIDA AS EMITIDA, i.USUARIO_CREADOR AS USR, " .
            "TRIM(e.NUMERO) AS NUMERO, e.NOMBRE_COMPLETO AS NOMBRE, e.ESTATUS AS EST, e.REG_IMSS AS IMSS, dp.NOMBRE AS DEPTO " .
            "FROM INCIDENCIAS i JOIN EMPLEADOS e ON e.EMPLEADO_ID = i.EMPLEADO_ID LEFT JOIN DEPTOS_NO dp ON dp.DEPTO_NO_ID = e.DEPTO_NO_ID " .
            "WHERE i.FECHA BETWEEN '$del' AND '$al'$w");
        $lista = array(); $porTipo = array_fill_keys(array_keys(self::$tiposIncidencia), 0);
        foreach ($rows as $r) {
            $tipo = $r['NREG'] !== null ? 'P' : self::t($r['TIPO']);
            $causa = self::t($r['CAUSA']);
            $lista[] = array('id' => (int) $r['ID'], 'fecha' => self::f($r['FECHA']), 'tipo' => $tipo,
                'tipoNombre' => isset(self::$tiposIncidencia[$tipo]) ? self::$tiposIncidencia[$tipo] : $tipo,
                'numero' => $r['NUMERO'], 'nombre' => self::t($r['NOMBRE']), 'estatus' => self::t($r['EST']), 'imss' => self::t($r['IMSS']),
                'departamento' => self::t($r['DEPTO']),
                'registro' => isset($regs[(int) $r['REG']]) ? $regs[(int) $r['REG']] : '',
                'nuevoRegistro' => $r['NREG'] !== null && isset($regs[(int) $r['NREG']]) ? $regs[(int) $r['NREG']] : '',
                'sd' => $tipo === 'B' ? null : (float) $r['SD'], 'sh' => $tipo === 'B' ? null : (float) $r['SH'],
                'sdi' => $tipo === 'B' ? null : (float) $r['SDI'], 'variable' => $tipo === 'B' ? null : (float) $r['VAR'],
                'tipoSalario' => $tipo === 'B' ? '' : (isset(self::$tiposSalario[self::t($r['TSAL'])]) ? self::$tiposSalario[self::t($r['TSAL'])] : self::t($r['TSAL'])),
                'causa' => $tipo === 'B' ? ($causa !== null && isset(self::$causasBaja[$causa]) ? self::$causasBaja[$causa] : (string) $causa) : '',
                'defuncion' => self::f($r['FDEF']), 'emitida' => self::t($r['EMITIDA']) === 'S', 'usuario' => self::t($r['USR']));
            if (isset($porTipo[$tipo])) $porTipo[$tipo]++; else $porTipo[$tipo] = 1;
        }
        $ord = isset($o['orden']) ? $o['orden'] : 'numero';
        usort($lista, function ($a, $b) use ($ord) {   // como Microsip: por fecha (dentro de cada departamento si se ordena por departamento)
            if ($ord === 'departamento') { $c = strcmp((string) $a['departamento'], (string) $b['departamento']); if ($c) return $c; }
            $c = strcmp($a['fecha'], $b['fecha']); if ($c) return $c;
            $c = $ord === 'nombre' ? strcmp($a['nombre'], $b['nombre']) : strnatcmp($a['numero'], $b['numero']);
            return $c ?: $a['id'] - $b['id'];
        });
        return array('nomina' => array('id' => 0, 'pago' => $al, 'del' => $del, 'al' => $al, 'tipo' => '', 'dias' => 0, 'frecuencia' => ''),
            'periodo' => array('del' => $del, 'al' => $al), 'empleados' => $lista, 'porTipo' => $porTipo, 'varios' => count($regs) > 1);
    }

    /** c_MotivoCancelacion del SAT (desde 2022; las cancelaciones anteriores no tienen motivo). */
    public static $motivosCancelacion = array('01' => 'Comprobante emitido con errores con relación', '02' => 'Comprobante emitido con errores sin relación',
        '03' => 'No se llevó a cabo la operación', '04' => 'Operación nominativa relacionada en una factura global');

    /**
     * CFDI cancelados de pagos de nómina (como Microsip): los timbres de nómina cancelados con fecha de cancelación dentro del período.
     * Microsip borra el pago y deja su id en PAGOS_NOMINA_CANCELADOS; el timbre está en USOS_FOLIOS_FISCALES (DOCTO_ID = id del pago, o
     * DOCTO_INDEM_ID para el CFDI de indemnización), la cancelación en USOS_FOLIOS_FISCALES_CANCELADOS, los importes en REPOSITORIO_CFDI
     * y el motivo en MOTIVOS_CANCELACION.
     * @param array $o grupo/valor (departamento, puesto, registro y forma de pago actuales del empleado), orden (numero|nombre|departamento)
     */
    public function cfdiCancelados($empresa, $del, $al, array $o)
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $del) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $al)) throw new Exception('Indica el período (fechas).');
        if ($del > $al) list($del, $al) = array($al, $del);
        $sig = date('Y-m-d', strtotime($al . ' +1 day'));
        $w = str_replace('p.', 'e.', self::filtroGrupo($o));
        $rows = $this->oq($empresa,
            "SELECT c.PAGO_NOMINA_CANCELADO_ID AS ID, c.FECHA AS FPAGO, c.TIPO_NOM AS TN, fr.NOMBRE AS FREC, " .
            "CASE WHEN u.DOCTO_ID = c.DOCTO_INDEM_ID THEN 1 ELSE 0 END AS INDEM, " .
            "TRIM(e.NUMERO) AS NUMERO, e.NOMBRE_COMPLETO AS NOMBRE, e.ESTATUS AS EST, e.RFC AS RFC, dp.NOMBRE AS DEPTO, " .
            "u.UUID AS UUID, u.FECHA_HORA_TIMBRADO AS FTIMB, x.FECHA_CANCELACION AS FCANC, x.FECHA_HORA_CANCELACION_CFDI AS FHCANC, " .
            "x.PROV_CANCELACION AS PAC, r.SUBTOTAL AS SUBT, r.DESCUENTO AS DESC_, r.IMPORTE AS IMP, " .
            // CFDI 3.2: el repositorio no trae subtotal ni descuento; se leen del XML del timbre
            "CASE WHEN COALESCE(r.SUBTOTAL, 0) = 0 THEN SUBSTRING(u.XML FROM POSITION('subTotal=' IN u.XML) FOR 70) END AS XSUB, " .
            "m.CLAVE_FISCAL_MOTIVO AS MOT, m.UUID_SUSTITUTO AS USUST, s.UUID AS USUST2 " .
            "FROM USOS_FOLIOS_FISCALES_CANCELADOS x JOIN USOS_FOLIOS_FISCALES u ON u.USO_FOLIO_ID = x.USO_FOLIO_ID " .
            "JOIN PAGOS_NOMINA_CANCELADOS c ON c.PAGO_NOMINA_CANCELADO_ID = u.DOCTO_ID OR c.DOCTO_INDEM_ID = u.DOCTO_ID " .
            "JOIN EMPLEADOS e ON e.EMPLEADO_ID = c.EMPLEADO_ID LEFT JOIN DEPTOS_NO dp ON dp.DEPTO_NO_ID = e.DEPTO_NO_ID " .
            "LEFT JOIN FRECUENCIAS_PAGO fr ON fr.FREPAG_ID = c.FREPAG_ID LEFT JOIN REPOSITORIO_CFDI r ON r.CFDI_ID = u.CFDI_ID " .
            "LEFT JOIN REPOSITORIO_CFDI s ON s.CFDI_ID = r.CFDI_SUSTITUTO_ID " .
            "LEFT JOIN MOTIVOS_CANCELACION m ON m.NOM_TABLA = 'PAGOS_NOMINA' AND m.DOCTO_ID = c.PAGO_NOMINA_CANCELADO_ID " .
            "WHERE u.SISTEMA = 'NO' AND x.FECHA_CANCELACION >= '$del' AND x.FECHA_CANCELACION < '$sig'$w");
        $tipos = array('N' => 'Ordinaria', 'A' => 'Aguinaldo', 'L' => 'Liquidación', 'R' => 'Reparto de utilidades', 'I' => 'Indemnización');
        $lista = array(); $tot = array('n' => 0, 'percepciones' => 0, 'deducciones' => 0, 'neto' => 0); $porMotivo = array();
        foreach ($rows as $r) {
            if ((float) $r['SUBT'] == 0 && preg_match('/subTotal="([\d.]+)"/', (string) $r['XSUB'], $x)) {
                $r['SUBT'] = $x[1];
                $r['DESC_'] = preg_match('/descuento="([\d.]+)"/', $r['XSUB'], $x) ? $x[1] : 0;
            }
            $mot = trim((string) $r['MOT']);
            $hc = $r['FHCANC'] instanceof DateTime ? $r['FHCANC']->format('H:i') : (strlen((string) $r['FHCANC']) >= 16 ? substr((string) $r['FHCANC'], 11, 5) : '');
            $tn = self::t($r['TN']);
            $e = array('id' => (int) $r['ID'], 'fecha' => self::f($r['FCANC']), 'hora' => $hc, 'numero' => $r['NUMERO'], 'nombre' => self::t($r['NOMBRE']),
                'estatus' => self::t($r['EST']), 'rfc' => self::t($r['RFC']), 'departamento' => self::t($r['DEPTO']),
                'pago' => self::f($r['FPAGO']), 'tipoNom' => (isset($tipos[$tn]) ? $tipos[$tn] : $tn) . ((int) $r['INDEM'] ? ' (indemnización)' : ''),
                'frecuencia' => self::t($r['FREC']), 'uuid' => self::t($r['UUID']), 'timbrado' => self::f(str_replace('T', ' ', (string) $r['FTIMB'])),
                'pac' => self::t($r['PAC']), 'percepciones' => (float) $r['SUBT'], 'deducciones' => (float) $r['DESC_'], 'neto' => (float) $r['IMP'],
                'motivo' => $mot, 'motivoNombre' => $mot !== '' ? (isset(self::$motivosCancelacion[$mot]) ? $mot . ' ' . self::$motivosCancelacion[$mot] : $mot) : '',
                'sustituto' => self::t($r['USUST']) ?: self::t($r['USUST2']));
            $lista[] = $e;
            $tot['n']++; $tot['percepciones'] += $e['percepciones']; $tot['deducciones'] += $e['deducciones']; $tot['neto'] += $e['neto'];
            $k = $e['motivoNombre'] !== '' ? $e['motivoNombre'] : 'Sin motivo registrado';
            $porMotivo[$k] = (isset($porMotivo[$k]) ? $porMotivo[$k] : 0) + 1;
        }
        $ord = isset($o['orden']) ? $o['orden'] : 'numero';
        usort($lista, function ($a, $b) use ($ord) {   // por fecha de cancelación (dentro de cada departamento si se ordena por departamento)
            if ($ord === 'departamento') { $c = strcmp((string) $a['departamento'], (string) $b['departamento']); if ($c) return $c; }
            $c = strcmp($a['fecha'] . $a['hora'], $b['fecha'] . $b['hora']); if ($c) return $c;
            $c = $ord === 'nombre' ? strcmp($a['nombre'], $b['nombre']) : strnatcmp($a['numero'], $b['numero']);
            return $c ?: $a['id'] - $b['id'];
        });
        ksort($porMotivo);
        return array('nomina' => array('id' => 0, 'pago' => $al, 'del' => $del, 'al' => $al, 'tipo' => '', 'dias' => 0, 'frecuencia' => ''),
            'periodo' => array('del' => $del, 'al' => $al), 'empleados' => $lista, 'totales' => $tot, 'porMotivo' => $porMotivo);
    }

    /** Viáticos de Microsip: VIATICOS_NO.ESTATUS, VIATICOS_NO_DET.TIPO_MOVTO / TIPO_COMPROBACION (dominios de la base; las etiquetas son las de la pantalla de Microsip). */
    public static $estatusViatico = array('A' => 'Abierto', 'E' => 'Entregado', 'C' => 'Cerrado');
    public static $movtosViatico = array('E' => 'Entrega', 'C' => 'Comprobación');
    public static $comprobacionesViatico = array('F' => 'Factura (CFDI)', 'D' => 'Descuento al empleado', 'E' => 'Devolución en efectivo', 'R' => 'Reembolso al empleado');

    /**
     * Viáticos (como Microsip): los viáticos con fecha dentro del período, con sus entregas y comprobaciones (VIATICOS_NO_DET),
     * el saldo por comprobar y el UUID del CFDI de la entrega (USOS_FOLIOS_FISCALES, SISTEMA NO, DOCTO_ID = viático).
     * $o: grupo/valor, orden, estatusVia ('' todos | A | E | C).
     */
    public function viaticos($empresa, $del, $al, array $o)
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $del) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $al)) throw new Exception('Indica el período (fechas).');
        if ($del > $al) list($del, $al) = array($al, $del);
        $w = str_replace('p.', 'e.', self::filtroGrupo($o)) . " AND v.FECHA BETWEEN '$del' AND '$al'";
        if (!empty($o['estatusVia']) && isset(self::$estatusViatico[$o['estatusVia']])) $w .= " AND v.ESTATUS = '{$o['estatusVia']}'";
        $from = "FROM VIATICOS_NO v JOIN EMPLEADOS e ON e.EMPLEADO_ID = v.EMPLEADO_ID LEFT JOIN DEPTOS_NO dp ON dp.DEPTO_NO_ID = e.DEPTO_NO_ID WHERE 1 = 1$w";
        $rows = $this->oq($empresa, "SELECT v.VIATICO_NO_ID AS ID, v.FECHA AS FECHA, v.DESCRIPCION AS DESCR, v.ESTATUS AS EST, v.OBSERVACIONES AS OBS, " .
            "TRIM(e.NUMERO) AS NUMERO, e.NOMBRE_COMPLETO AS NOMBRE, dp.NOMBRE AS DEPTO, " .
            "(SELECT FIRST 1 u.UUID FROM USOS_FOLIOS_FISCALES u WHERE u.SISTEMA = 'NO' AND u.DOCTO_ID = v.VIATICO_NO_ID ORDER BY u.USO_FOLIO_ID DESC) AS UUID $from");
        $det = $rows ? $this->oq($empresa, "SELECT d.VIATICO_NO_ID AS VID, d.FECHA AS FECHA, d.TIPO_MOVTO AS MOV, d.TIPO_COMPROBACION AS COMP, d.IMPORTE AS IMP, " .
            "d.INCLUIR_EN_CFDI AS CFDI, d.REFERENCIA AS REF, d.OBSERVACIONES AS OBS FROM VIATICOS_NO_DET d JOIN VIATICOS_NO v ON v.VIATICO_NO_ID = d.VIATICO_NO_ID " .
            "JOIN EMPLEADOS e ON e.EMPLEADO_ID = v.EMPLEADO_ID WHERE 1 = 1$w ORDER BY d.FECHA, d.VIATICO_NO_DET_ID") : array();
        $porId = array();
        foreach ($det as $d) $porId[(int) $d['VID']][] = $d;
        $lista = array(); $tot = array('n' => 0, 'entregado' => 0, 'comprobado' => 0, 'saldo' => 0, 'porComprobacion' => array());
        foreach ($rows as $r) {
            $x = array('id' => (int) $r['ID'], 'fecha' => self::f($r['FECHA']), 'descripcion' => self::t($r['DESCR']), 'estatus' => self::t($r['EST']),
                'observaciones' => self::t($r['OBS']), 'numero' => $r['NUMERO'], 'nombre' => self::t($r['NOMBRE']), 'departamento' => self::t($r['DEPTO']),
                'uuid' => self::t($r['UUID']), 'movimientos' => array(), 'entregado' => 0, 'comprobado' => 0);
            foreach (isset($porId[$x['id']]) ? $porId[$x['id']] : array() as $d) {
                $imp = (float) $d['IMP']; $mov = self::t($d['MOV']); $comp = self::t($d['COMP']);
                $x['movimientos'][] = array('fecha' => self::f($d['FECHA']), 'tipo' => $mov, 'comprobacion' => $comp, 'importe' => $imp,
                    'cfdi' => $d['CFDI'] === 'S', 'referencia' => self::t($d['REF']), 'observaciones' => self::t($d['OBS']));
                if ($mov === 'E') $x['entregado'] += $imp;
                else { $x['comprobado'] += $imp; $k = $comp !== '' ? $comp : '-'; $tot['porComprobacion'][$k] = (isset($tot['porComprobacion'][$k]) ? $tot['porComprobacion'][$k] : 0) + $imp; }
            }
            $x['entregado'] = round($x['entregado'], 2); $x['comprobado'] = round($x['comprobado'], 2); $x['saldo'] = round($x['entregado'] - $x['comprobado'], 2);
            $lista[] = $x; $tot['n']++;
            foreach (array('entregado', 'comprobado', 'saldo') as $k) $tot[$k] += $x[$k];
        }
        $ord = isset($o['orden']) ? $o['orden'] : 'numero';
        usort($lista, function ($a, $b) use ($ord) {
            if ($ord === 'departamento') { $c = strcmp((string) $a['departamento'], (string) $b['departamento']); if ($c) return $c; }
            $c = $ord === 'nombre' ? strcmp($a['nombre'], $b['nombre']) : strnatcmp($a['numero'], $b['numero']);
            return $c ?: (strcmp($a['fecha'], $b['fecha']) ?: $a['id'] - $b['id']);
        });
        return array('nomina' => array('id' => 0, 'pago' => $al, 'del' => $del, 'al' => $al, 'tipo' => '', 'dias' => 0, 'frecuencia' => ''),
            'periodo' => array('del' => $del, 'al' => $al), 'empleados' => array(), 'viaticos' => $lista, 'viaTotales' => $tot);
    }

    /**
     * CFDI cancelados de viáticos (como Microsip): VIATICOS_NO_CANCELADOS (entrega E o comprobación C) con fecha dentro del período,
     * con el timbre cancelado (USOS_FOLIOS_FISCALES con DOCTO_ID = id cancelado o del viático + USOS_FOLIOS_FISCALES_CANCELADOS).
     */
    public function cfdiViaticos($empresa, $del, $al, array $o)
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $del) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $al)) throw new Exception('Indica el período (fechas).');
        if ($del > $al) list($del, $al) = array($al, $del);
        $w = str_replace('p.', 'e.', self::filtroGrupo($o));
        $rows = $this->oq($empresa, "SELECT c.VIATICO_NO_CANCELADO_ID AS ID, c.FECHA AS FECHA, c.TIPO_CANCELACION AS TIPO, c.DESCRIPCION AS DESCR, " .
            "TRIM(e.NUMERO) AS NUMERO, e.NOMBRE_COMPLETO AS NOMBRE, e.RFC AS RFC, dp.NOMBRE AS DEPTO, u.UUID AS UUID, u.FECHA_HORA_TIMBRADO AS FTIMB, " .
            "x.FECHA_CANCELACION AS FCANC, x.PROV_CANCELACION AS PAC, r.IMPORTE AS IMP " .
            "FROM VIATICOS_NO_CANCELADOS c JOIN EMPLEADOS e ON e.EMPLEADO_ID = c.EMPLEADO_ID LEFT JOIN DEPTOS_NO dp ON dp.DEPTO_NO_ID = e.DEPTO_NO_ID " .
            "LEFT JOIN USOS_FOLIOS_FISCALES u ON u.SISTEMA = 'NO' AND (u.DOCTO_ID = c.VIATICO_NO_CANCELADO_ID OR u.DOCTO_ID = c.VIATICO_NO_ID) " .
            "LEFT JOIN USOS_FOLIOS_FISCALES_CANCELADOS x ON x.USO_FOLIO_ID = u.USO_FOLIO_ID LEFT JOIN REPOSITORIO_CFDI r ON r.CFDI_ID = u.CFDI_ID " .
            "WHERE c.FECHA BETWEEN '$del' AND '$al'$w");
        $lista = array(); $tot = array('n' => 0, 'importe' => 0);
        foreach ($rows as $r) {
            $x = array('id' => (int) $r['ID'], 'fecha' => self::f($r['FECHA']), 'tipo' => self::t($r['TIPO']), 'descripcion' => self::t($r['DESCR']),
                'numero' => $r['NUMERO'], 'nombre' => self::t($r['NOMBRE']), 'rfc' => self::t($r['RFC']), 'departamento' => self::t($r['DEPTO']),
                'uuid' => self::t($r['UUID']), 'timbrado' => self::f(str_replace('T', ' ', (string) $r['FTIMB'])), 'cancelado' => self::f($r['FCANC']),
                'pac' => self::t($r['PAC']), 'importe' => (float) $r['IMP']);
            $lista[] = $x; $tot['n']++; $tot['importe'] += $x['importe'];
        }
        $ord = isset($o['orden']) ? $o['orden'] : 'numero';
        usort($lista, function ($a, $b) use ($ord) {
            if ($ord === 'departamento') { $c = strcmp((string) $a['departamento'], (string) $b['departamento']); if ($c) return $c; }
            $c = strcmp($a['fecha'], $b['fecha']); if ($c) return $c;
            $c = $ord === 'nombre' ? strcmp($a['nombre'], $b['nombre']) : strnatcmp($a['numero'], $b['numero']);
            return $c ?: $a['id'] - $b['id'];
        });
        return array('nomina' => array('id' => 0, 'pago' => $al, 'del' => $del, 'al' => $al, 'tipo' => '', 'dias' => 0, 'frecuencia' => ''),
            'periodo' => array('del' => $del, 'al' => $al), 'empleados' => array(), 'cfdiViat' => $lista, 'cfdiViatTot' => $tot);
    }

    /**
     * Exportar comprobantes fiscales digitales (herramienta de Microsip): el XML timbrado de cada pago de nómina con fecha de pago en el período,
     * tal como está en USOS_FOLIOS_FISCALES (SISTEMA NO, DOCTO_ID = pago o su CFDI de indemnización), sin los timbres cancelados.
     * $o: grupo/valor, tipoXml ('' todas | N | A | L | R). Regresa la lista con el XML ('xml') para armar el ZIP.
     */
    public function cfdiXml($empresa, $del, $al, array $o)
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $del) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $al)) throw new Exception('Indica el período (fechas).');
        if ($del > $al) list($del, $al) = array($al, $del);
        $w = self::filtroGrupo($o);
        if (!empty($o['tipoXml']) && in_array($o['tipoXml'], array('N', 'A', 'L', 'R'), true)) $w .= " AND p.TIPO_NOM = '{$o['tipoXml']}'";
        $rows = $this->NominaModel->openqueryBinario($empresa,
            "SELECT u.USO_FOLIO_ID AS ID, u.UUID AS UUID, u.XML AS XML, p.FECHA AS FP, p.TIPO_NOM AS TN, " .
            "CASE WHEN u.DOCTO_ID = p.DOCTO_INDEM_ID THEN 1 ELSE 0 END AS INDEM, TRIM(e.NUMERO) AS NUMERO, e.NOMBRE_COMPLETO AS NOMBRE, e.RFC AS RFC " .
            "FROM PAGOS_NOMINA p JOIN USOS_FOLIOS_FISCALES u ON u.SISTEMA = 'NO' AND (u.DOCTO_ID = p.PAGO_NOMINA_ID OR u.DOCTO_ID = p.DOCTO_INDEM_ID) " .
            "JOIN EMPLEADOS e ON e.EMPLEADO_ID = p.EMPLEADO_ID " .
            "WHERE p.FECHA BETWEEN '$del' AND '$al' AND NOT EXISTS (SELECT 1 FROM USOS_FOLIOS_FISCALES_CANCELADOS x WHERE x.USO_FOLIO_ID = u.USO_FOLIO_ID)$w",
            array('ID', 'UUID', 'FP', 'TN', 'INDEM', 'NUMERO', 'NOMBRE', 'RFC'), 'XML');
        $tipos = array('N' => 'Ordinaria', 'A' => 'Aguinaldo', 'L' => 'Liquidación', 'R' => 'Reparto de utilidades');
        $lista = array();
        foreach ($rows as $r) {
            $xml = (string) $r['XML_BIN'];
            if ($xml === '') continue;
            $uuid = strtoupper(trim((string) $r['UUID']));
            $tn = self::t($r['TN']);
            $lista[] = array('fecha' => self::f($r['FP']), 'numero' => $r['NUMERO'], 'nombre' => self::t($r['NOMBRE']), 'rfc' => strtoupper(trim((string) $r['RFC'])),
                'uuid' => $uuid, 'tipo' => (isset($tipos[$tn]) ? $tipos[$tn] : $tn) . ((int) $r['INDEM'] ? ' (indemnización)' : ''),
                'indem' => (bool) (int) $r['INDEM'], 'bytes' => strlen($xml), 'xml' => $xml);
        }
        usort($lista, function ($a, $b) { return strcmp($a['fecha'], $b['fecha']) ?: (strnatcmp($a['numero'], $b['numero']) ?: strcmp($a['uuid'], $b['uuid'])); });
        return array('periodo' => array('del' => $del, 'al' => $al), 'comprobantes' => $lista);
    }

    /**
     * Actualizar porcentajes de integración (herramienta de Microsip), solo como vista previa: no cambia nada en Microsip.
     * % de integración = (días de aguinaldo + días de vacaciones × prima vacacional) / 365 × 100 del año de servicio EN CURSO
     * (años cumplidos + 1, fila de TABLAS_NO_DET con LIMITE_INFERIOR <= ese año), truncado a 3 decimales como lo guarda Microsip
     * (validado: coincide con el % actual de 790 de 859 empleados activos en 6 empresas; los demás tienen el aniversario sin actualizar).
     * SDI nuevo = SD × (1 + % nuevo / 100) + la parte variable que ya trae, con tope de 25 UMA.
     * $o: corte (Y-m-d), estatus (A | AI), soloCambios, grupo/valor, orden.
     */
    public function porcentajesIntegracion($empresa, array $o)
    {
        $corte = !empty($o['corte']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $o['corte']) ? $o['corte'] : date('Y-m-d');
        $w = str_replace('p.', 'e.', self::filtroGrupo($o));
        $est = isset($o['estatus']) && $o['estatus'] === 'AI' ? 'AI' : 'A';
        $w .= $est === 'AI' ? " AND e.ESTATUS IN ('A', 'I')" : " AND e.ESTATUS = 'A'";
        $vig = array();
        foreach ($this->oq($empresa, "SELECT s.ZONA AS Z, s.FECHA_VIGENCIA AS F, s.SALARIO_DIARIO AS SD FROM SALARIOS_MIN s WHERE s.FECHA_VIGENCIA <= '$corte' ORDER BY s.ZONA, s.FECHA_VIGENCIA") as $r)
            $vig[trim($r['Z'])] = array('fecha' => self::f($r['F']), 'sd' => (float) $r['SD']);
        $uma = isset($vig['U']) ? $vig['U'] : null;
        $topeSdi = $uma ? round(25 * $uma['sd'], 2) : 0;
        $rows = $this->oq($empresa, "SELECT TRIM(e.NUMERO) AS NUMERO, e.NOMBRE_COMPLETO AS NOMBRE, e.ESTATUS AS EST, e.FECHA_INGRESO AS FING, e.TABLA_ANTIG_ID AS TABLA, " .
            "e.SALARIO_DIARIO AS SD, e.SALARIO_INTEG AS SDI, e.PCTJE_INTEG AS PCT, dp.NOMBRE AS DEPTO, " .
            "(SELECT FIRST 1 i.FECHA FROM INCIDENCIAS i WHERE i.EMPLEADO_ID = e.EMPLEADO_ID AND i.FECHA <= '$corte' ORDER BY i.FECHA DESC, i.INCIDENCIA_ID DESC) AS ULT " .
            "FROM EMPLEADOS e LEFT JOIN DEPTOS_NO dp ON dp.DEPTO_NO_ID = e.DEPTO_NO_ID WHERE e.FECHA_INGRESO IS NOT NULL AND e.FECHA_INGRESO <= '$corte'$w");
        $tablas = array(); $nombresTabla = array();
        foreach ($this->oq($empresa, "SELECT d.TABLA_NO_ID AS T, t.NOMBRE AS N, d.LIMITE_INFERIOR AS LI, d.CUOTA1 AS VAC, d.PCTJE1 AS PRIMA, d.CUOTA2 AS AGUI " .
                     "FROM TABLAS_NO_DET d JOIN TABLAS_NO t ON t.TABLA_NO_ID = d.TABLA_NO_ID ORDER BY d.TABLA_NO_ID, d.LIMITE_INFERIOR") as $r) {
            $tablas[(int) $r['T']][] = array('desde' => (float) $r['LI'], 'vac' => (float) $r['VAC'], 'prima' => (float) $r['PRIMA'], 'agui' => (float) $r['AGUI']);
            $nombresTabla[(int) $r['T']] = self::t($r['N']);
        }
        $aniv = function ($ing, $k) {   // k-ésimo aniversario (29 de febrero → 28 en años no bisiestos)
            $y = (int) substr($ing, 0, 4) + $k; $md = substr($ing, 5);
            if ($md === '02-29' && !checkdate(2, 29, $y)) $md = '02-28';
            return $y . '-' . $md;
        };
        $lista = array(); $tot = array('revisados' => 0, 'cambian' => 0, 'suben' => 0, 'bajan' => 0, 'sinTabla' => 0, 'topados' => 0, 'difSdi' => 0);
        foreach ($rows as $r) {
            $ing = self::f($r['FING']); $tid = (int) $r['TABLA'];
            $anios = 0; while ($aniv($ing, $anios + 1) <= $corte) $anios++;
            $curso = $anios + 1;
            $sd = (float) $r['SD']; $sdi = (float) $r['SDI']; $pct = round((float) $r['PCT'], 3);
            $x = array('numero' => $r['NUMERO'], 'nombre' => self::t($r['NOMBRE']), 'estatus' => $r['EST'], 'departamento' => self::t($r['DEPTO']), 'ingreso' => $ing,
                'anios' => $anios, 'curso' => $curso, 'tabla' => isset($nombresTabla[$tid]) ? $nombresTabla[$tid] : '', 'vac' => null, 'prima' => null, 'agui' => null,
                'pct' => $pct, 'pctNuevo' => null, 'sd' => $sd, 'sdi' => $sdi, 'sdiNuevo' => null, 'dif' => 0, 'desde' => $anios > 0 ? $aniv($ing, $anios) : $ing,
                'ultimo' => self::f($r['ULT']), 'obs' => array(), 'cambia' => false);
            $tot['revisados']++;
            if (!isset($tablas[$tid])) { $x['obs'][] = 'Sin tabla de antigüedades'; $tot['sinTabla']++; if (empty($o['soloCambios'])) $lista[] = $x; continue; }
            $fila = null;
            foreach ($tablas[$tid] as $t) if ($t['desde'] <= $curso || $fila === null) $fila = $t;
            $x['vac'] = $fila['vac']; $x['prima'] = $fila['prima']; $x['agui'] = $fila['agui'];
            // Le corresponde desde el aniversario en que entró al renglón de la tabla (año en curso = aniversario + 1)
            $k = max(0, min($anios, (int) $fila['desde'] - 1)); $x['desde'] = $k > 0 ? $aniv($ing, $k) : $ing;
            $nuevo = floor((($fila['agui'] + $fila['vac'] * $fila['prima'] / 100) / 365 * 100) * 1000 + 1e-7) / 1000;
            $x['pctNuevo'] = $nuevo;
            $variable = max(0, round($sdi - round($sd * (1 + $pct / 100), 2), 2));
            $sdiNuevo = round(round($sd * (1 + $nuevo / 100), 2) + $variable, 2);
            if ($topeSdi && $sdiNuevo > $topeSdi) { $sdiNuevo = $topeSdi; $x['obs'][] = 'SDI topado (25 UMA)'; $tot['topados']++; }
            $x['sdiNuevo'] = $sdiNuevo; $x['dif'] = round($sdiNuevo - $sdi, 2);
            $x['cambia'] = abs($nuevo - $pct) >= 0.0005;
            if ($x['cambia']) {
                $tot['cambian']++; if ($nuevo > $pct) $tot['suben']++; else $tot['bajan']++;
                $tot['difSdi'] += $x['dif'];
                if ($nuevo > $pct && $x['ultimo'] && $x['ultimo'] >= $x['desde']) $x['obs'][] = 'Tuvo movimiento después del aniversario sin actualizar el %';
                if ($nuevo < $pct) $x['obs'][] = 'El % actual es mayor que el de la tabla';
            } elseif (!empty($o['soloCambios'])) continue;
            $lista[] = $x;
        }
        $ord = isset($o['orden']) ? $o['orden'] : 'numero';
        usort($lista, function ($a, $b) use ($ord) {
            if ($ord === 'departamento') { $c = strcmp((string) $a['departamento'], (string) $b['departamento']); if ($c) return $c; }
            return $ord === 'nombre' ? strcmp($a['nombre'], $b['nombre']) : strnatcmp($a['numero'], $b['numero']);
        });
        $tot['difSdi'] = round($tot['difSdi'], 2);
        return array('nomina' => array('id' => 0, 'pago' => $corte, 'del' => null, 'al' => null, 'tipo' => '', 'dias' => 0, 'frecuencia' => ''),
            'empleados' => array(), 'integracion' => $lista,
            'intOpc' => array('corte' => $corte, 'estatus' => $est, 'soloCambios' => !empty($o['soloCambios']), 'uma' => $uma, 'topeSdi' => $topeSdi, 'totales' => $tot));
    }

    /** Causas de baja del IMSS (como las guarda Microsip en INCIDENCIAS.CAUSA_BAJA). */
    public static $causasBajaImss = array('1' => 'Término de contrato', '2' => 'Separación voluntaria', '3' => 'Abandono de empleo', '4' => 'Defunción',
        '5' => 'Clausura', '6' => 'Otras', '7' => 'Ausentismo', '8' => 'Rescisión de contrato', '9' => 'Jubilación', 'A' => 'Pensión');

    /**
     * Exportar información para el IDSE (herramienta de Microsip): los movimientos afiliatorios de INCIDENCIAS en el período con el formato
     * DISPMAG del IMSS (renglones de 168 posiciones): reingresos/altas (08), modificaciones de salario (07) y bajas (02); el cambio de registro
     * patronal sale como baja en el registro anterior y reingreso en el nuevo. SBC = salario integrado de la incidencia, tope 25 UMA a la fecha.
     * $o: idseAltas, idseBajas, idseMod (incluir cada tipo), grupo/valor, orden. Regresa movimientos con su renglón y sus avisos.
     */
    public function idse($empresa, $del, $al, array $o)
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $del) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $al)) throw new Exception('Indica el período (fechas).');
        if ($del > $al) list($del, $al) = array($al, $del);
        $tipos = array();
        if (!empty($o['idseAltas'])) { $tipos[] = 'I'; $tipos[] = 'R'; }
        if (!empty($o['idseBajas'])) $tipos[] = 'B';
        if (!empty($o['idseMod'])) $tipos[] = 'S';
        if (!empty($o['idseAltas']) || !empty($o['idseBajas'])) $tipos[] = 'P';
        if (!$tipos) throw new Exception('Elige al menos un tipo de movimiento.');
        $w = str_replace('p.', 'e.', self::filtroGrupo($o));
        $umas = array();
        foreach ($this->oq($empresa, "SELECT s.FECHA_VIGENCIA AS F, s.SALARIO_DIARIO AS SD FROM SALARIOS_MIN s WHERE s.ZONA = 'U' ORDER BY s.FECHA_VIGENCIA") as $r) $umas[self::f($r['F'])] = (float) $r['SD'];
        $regs = array();
        foreach ($this->oq($empresa, "SELECT REG_PATRONAL_ID AS ID, NUM_REG_PATRONAL AS R, NUM_GUIA AS G FROM REG_PATRONALES") as $r)
            $regs[(int) $r['ID']] = array('registro' => strtoupper(trim((string) $r['R'])), 'guia' => trim((string) $r['G']));
        $rows = $this->oq($empresa, "SELECT i.INCIDENCIA_ID AS ID, i.TIPO AS TIPO, i.FECHA AS FECHA, i.SALARIO_INTEG AS SDI, i.TIPO_SALARIO AS TS, i.CAUSA_BAJA AS CAUSA, " .
            "i.REG_PATRONAL_ID AS REG, i.NUEVO_REG_PATRONAL_ID AS NREG, i.FORMA_EMITIDA AS EMIT, TRIM(e.NUMERO) AS NUMERO, e.APELLIDO_PATERNO AS AP, e.APELLIDO_MATERNO AS AM, " .
            "e.NOMBRES AS NOM, e.REG_IMSS AS NSS, e.CURP AS CURP, e.UNIDAD_MEDICA AS UMF, e.CONTRATO AS CONTRATO, e.TIPO_SALARIO AS TSE, e.DIAS_HRS_JSR AS JSR, dp.NOMBRE AS DEPTO " .
            "FROM INCIDENCIAS i JOIN EMPLEADOS e ON e.EMPLEADO_ID = i.EMPLEADO_ID LEFT JOIN DEPTOS_NO dp ON dp.DEPTO_NO_ID = e.DEPTO_NO_ID " .
            "WHERE i.FECHA BETWEEN '$del' AND '$al' AND i.TIPO IN ('" . implode("','", $tipos) . "')$w");
        $limpia = function ($t, $n) {   // mayúsculas sin acentos (la Ñ se conserva), a lo ancho del campo
            $t = strtoupper(strtr(self::t((string) $t), array('á' => 'A', 'é' => 'E', 'í' => 'I', 'ó' => 'O', 'ú' => 'U', 'ü' => 'U', 'Á' => 'A', 'É' => 'E', 'Í' => 'I',
                'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'ñ' => 'Ñ', '.' => ' ', ',' => ' ', '/' => ' ', "'" => ' ')));
            $t = trim(preg_replace('/\s+/', ' ', preg_replace('/[^A-Z0-9Ñ ]/u', ' ', $t)));
            $t = mb_substr($t, 0, $n, 'UTF-8');
            return $t . str_repeat(' ', $n - mb_strlen($t, 'UTF-8'));
        };
        $lista = array(); $nombresMov = array('08' => 'Reingreso', '07' => 'Modificación de salario', '02' => 'Baja');
        foreach ($rows as $r) {
            $fecha = self::f($r['FECHA']); $tipo = self::t($r['TIPO']);
            $uma = 0; foreach ($umas as $f => $v) if ($f <= $fecha) $uma = $v;
            $sdi = round((float) $r['SDI'], 2); $topado = $uma && $sdi > round(25 * $uma, 2);
            $sbc = $topado ? round(25 * $uma, 2) : $sdi;
            $nss = preg_replace('/\D/', '', (string) $r['NSS']); $curp = strtoupper(trim((string) $r['CURP'])); $umf = preg_replace('/\D/', '', (string) $r['UMF']);
            $ts = trim((string) ($r['TS'] !== null && $r['TS'] !== '' ? $r['TS'] : $r['TSE']));
            $base = array('numero' => $r['NUMERO'], 'nombre' => trim(self::t($r['AP']) . ' ' . self::t($r['AM']) . ' ' . self::t($r['NOM'])), 'departamento' => self::t($r['DEPTO']),
                'fecha' => $fecha, 'nss' => $nss, 'curp' => $curp, 'umf' => $umf, 'sbc' => $sbc, 'topado' => $topado, 'emitido' => $r['EMIT'] === 'S',
                'causa' => self::t($r['CAUSA']), 'incidencia' => $tipo);
            $movs = array();
            if ($tipo === 'B') $movs[] = array('02', (int) $r['REG']);
            elseif ($tipo === 'S') $movs[] = array('07', (int) $r['REG']);
            elseif ($tipo === 'P') { if (!empty($o['idseBajas'])) $movs[] = array('02', (int) $r['REG']); if (!empty($o['idseAltas'])) $movs[] = array('08', (int) ($r['NREG'] ?: $r['REG'])); }
            else $movs[] = array('08', (int) $r['REG']);
            foreach ($movs as $mv) {
                list($cm, $rid) = $mv;
                $reg = isset($regs[$rid]) ? $regs[$rid] : array('registro' => '', 'guia' => '');
                $av = array();
                if (strlen($reg['registro']) !== 11) $av[] = 'Registro patronal inválido';
                if (strlen($nss) !== 11) $av[] = 'NSS inválido';
                if ($cm !== '02' && strlen($curp) !== 18) $av[] = 'CURP inválida';
                if ($cm === '08' && $umf === '') $av[] = 'Sin unidad de medicina familiar';
                if ($cm !== '02' && $sbc <= 0) $av[] = 'Sin salario integrado';
                if ($cm === '02' && $base['causa'] === '' && $tipo === 'B') $av[] = 'Sin causa de baja';
                $causa = $tipo === 'P' ? '6' : (string) $base['causa'];
                $nom = $limpia($r['AP'], 27) . $limpia($r['AM'], 27) . $limpia($r['NOM'], 27);
                $fdmy = substr($fecha, 8, 2) . substr($fecha, 5, 2) . substr($fecha, 0, 4);
                $guia = str_pad(substr(preg_replace('/\D/', '', $reg['guia']), 0, 5), 5, '0', STR_PAD_LEFT);
                $clave = str_pad(substr($limpia($r['NUMERO'], 10), 0, 10), 10);
                $reg11 = str_pad(substr($reg['registro'], 0, 11), 11); $nss11 = str_pad(substr($nss, 0, 11), 11);
                if ($cm === '02') {
                    $lin = $reg11 . $nss11 . $nom . str_repeat('0', 15) . $fdmy . str_repeat(' ', 5) . '02' . $guia . $clave . substr($causa . ' ', 0, 1) . str_repeat(' ', 18) . '9';
                } else {
                    $sal = str_pad((string) (int) round($sbc * 100), 6, '0', STR_PAD_LEFT);
                    $tt = trim((string) $r['CONTRATO']) === 'P' ? '1' : '2';
                    $tsal = in_array($ts, array('0', '1', '2'), true) ? $ts : '0';
                    $j = (int) round((float) $r['JSR']); $jsr = $j >= 1 && $j <= 5 ? (string) $j : ($j > 5 ? '6' : '0');
                    $mid = $cm === '08' ? str_pad(substr($umf, 0, 3), 3, '0', STR_PAD_LEFT) . '  ' : str_repeat(' ', 5);
                    $lin = $reg11 . $nss11 . $nom . $sal . str_repeat(' ', 6) . $tt . $tsal . $jsr . $fdmy . $mid . $cm . $guia . $clave . ' ' . str_pad(substr($curp, 0, 18), 18) . '9';
                }
                if (mb_strlen($lin, 'UTF-8') !== 168) $av[] = 'Renglón de ' . mb_strlen($lin, 'UTF-8') . ' posiciones';
                $lista[] = $base + array('movimiento' => $cm, 'movimientoNombre' => $nombresMov[$cm] . ($tipo === 'P' ? ' (cambio de registro)' : ''),
                    'registro' => $reg['registro'], 'linea' => $lin, 'avisos' => $av, 'causaNombre' => $cm === '02' ? (isset(self::$causasBajaImss[$causa]) ? $causa . ' ' . self::$causasBajaImss[$causa] : $causa) : '');
            }
        }
        $ord = isset($o['orden']) ? $o['orden'] : 'numero';
        usort($lista, function ($a, $b) use ($ord) {
            $c = strcmp($a['registro'], $b['registro']); if ($c) return $c;
            $c = strcmp($a['fecha'], $b['fecha']); if ($c) return $c;
            if ($ord === 'departamento') { $c = strcmp((string) $a['departamento'], (string) $b['departamento']); if ($c) return $c; }
            $c = $ord === 'nombre' ? strcmp($a['nombre'], $b['nombre']) : strnatcmp($a['numero'], $b['numero']);
            return $c ?: strcmp($b['movimiento'], $a['movimiento']);   // la baja (02) antes del reingreso (08)
        });
        return array('nomina' => array('id' => 0, 'pago' => $al, 'del' => $del, 'al' => $al, 'tipo' => '', 'dias' => 0, 'frecuencia' => ''),
            'periodo' => array('del' => $del, 'al' => $al), 'empleados' => array(), 'idse' => $lista);
    }

    public static $estatusEmpleado = array('A' => 'Activo', 'I' => 'Inactivo', 'B' => 'Baja');
    public static $estadosCiviles = array('S' => 'Soltero(a)', 'C' => 'Casado(a)', 'D' => 'Divorciado(a)', 'V' => 'Viudo(a)', 'U' => 'Unión libre');
    public static $formasPago = array('E' => 'Efectivo', 'C' => 'Cheque', 'T' => 'Transferencia');
    /** Catálogos del SAT (c_TipoContrato, c_TipoJornada, c_TipoRegimen) que guarda Microsip en el empleado. */
    public static $contratosSat = array('01' => 'Tiempo indeterminado', '02' => 'Obra determinada', '03' => 'Tiempo determinado', '04' => 'Por temporada',
        '05' => 'Sujeto a prueba', '06' => 'Capacitación inicial', '07' => 'Pago por hora laborada', '08' => 'Comisión laboral',
        '09' => 'Sin relación de trabajo', '10' => 'Jubilación, pensión, retiro', '99' => 'Otro contrato');
    public static $jornadasSat = array('01' => 'Diurna', '02' => 'Nocturna', '03' => 'Mixta', '04' => 'Por hora', '05' => 'Reducida',
        '06' => 'Continuada', '07' => 'Partida', '08' => 'Por turnos', '99' => 'Otra jornada');
    public static $regimenesSat = array('02' => 'Sueldos', '03' => 'Jubilados', '04' => 'Pensionados', '05' => 'Asimilados (cooperativas)',
        '06' => 'Asimilados (sociedades y asociaciones civiles)', '07' => 'Asimilados (consejos)', '08' => 'Asimilados (comisionistas)',
        '09' => 'Asimilados (honorarios)', '10' => 'Asimilados (acciones)', '11' => 'Asimilados (otros)', '12' => 'Jubilados o pensionados',
        '13' => 'Indemnización o separación', '99' => 'Otro régimen');

    /**
     * Empleados (como Microsip): el catálogo de empleados con sus datos más relevantes para exportarlo a Excel,
     * opcionalmente con los campos particulares (LIBRES_EMPLEADOS, etiquetas en ATRIBUTOS).
     * @param array $o grupo/valor, orden (numero|nombre|departamento), estatus (A activos | AI activos e inactivos | T todos), particulares
     */
    public function empleados($empresa, array $o)
    {
        $w = str_replace('p.', 'e.', self::filtroGrupo($o));
        $est = isset($o['estatus']) ? $o['estatus'] : 'A';
        if ($est === 'A') $w .= " AND e.ESTATUS = 'A'"; elseif ($est === 'AI') $w .= " AND e.ESTATUS IN ('A', 'I')";
        $part = array(); $selLib = ''; $joinLib = '';
        if (!empty($o['particulares'])) {
            foreach ($this->oq($empresa, "SELECT a.NOMBRE AS NOMBRE, a.NOMBRE_COLUMNA AS COL, a.TIPO AS TIPO, a.ESCALA AS ESC FROM ATRIBUTOS a " .
                         "WHERE a.CLAVE_OBJETO = 'EMPLEADOS' ORDER BY a.POSICION") as $a) {
                $col = strtoupper(trim((string) $a['COL']));
                if (!preg_match('/^[A-Z][A-Z0-9_]*$/', $col)) continue;
                $k = 'LIB' . count($part);
                $part[] = array('k' => $k, 'nombre' => self::t($a['NOMBRE']), 'tipo' => self::t($a['TIPO']), 'escala' => (int) $a['ESC']);
                $selLib .= ", l.$col AS $k";
            }
            if ($part) $joinLib = ' LEFT JOIN LIBRES_EMPLEADOS l ON l.EMPLEADO_ID = e.EMPLEADO_ID';
        }
        $rows = $this->oq($empresa,
            "SELECT e.EMPLEADO_ID AS ID, TRIM(e.NUMERO) AS NUMERO, e.NOMBRE_COMPLETO AS NOMBRE, e.APELLIDO_PATERNO AS AP, e.APELLIDO_MATERNO AS AM, " .
            "e.NOMBRES AS NOMBRES, e.ESTATUS AS EST, e.FECHA_INGRESO AS FING, " .
            "(SELECT MAX(i.FECHA) FROM INCIDENCIAS i WHERE i.EMPLEADO_ID = e.EMPLEADO_ID AND i.TIPO = 'B') AS FBAJA, " .
            "dp.NOMBRE AS DEPTO, pu.NOMBRE AS PUESTO, fr.NOMBRE AS FREC, TRIM(rp.NUM_REG_PATRONAL) AS REGP, tu.NOMBRE AS TURNO, " .
            "j.NOMBRE_COMPLETO AS JEFE, e.ES_JEFE AS ESJEFE, e.CONTRATO_SAT AS CONTRATO, e.JORNADA_SAT AS JSAT, e.JORNADA AS JHRS, " .
            "e.REGIMEN_FISCAL AS REGF, e.ES_SINDICALIZADO AS SIND, e.FORMA_PAGO AS FPAGO, e.TIPO_SALARIO AS TSAL, e.SALARIO_DIARIO AS SD, " .
            "e.SALARIO_HORA AS SH, e.SALARIO_INTEG AS SDI, e.PCTJE_INTEG AS PCT, e.ZONA_SALMIN AS ZONA, ta.NOMBRE AS TANTIG, " .
            "g.NOMBRE AS GRUPOPE, e.NUM_CTABAN_PAGO_ELECT AS CUENTA, e.RFC AS RFC, e.CURP AS CURP, e.REG_IMSS AS IMSS, e.UNIDAD_MEDICA AS UMF, " .
            "e.SEXO AS SEXO, e.FECHA_NACIMIENTO AS FNAC, cn.NOMBRE AS CNAC, en.NOMBRE AS ENAC, e.ESTADO_CIVIL AS ECIVIL, e.NUM_HIJOS AS HIJOS, " .
            "e.NOMBRE_PADRE AS PADRE, e.NOMBRE_MADRE AS MADRE, e.NOMBRE_CALLE AS CALLE, e.NUM_EXTERIOR AS NEXT, e.NUM_INTERIOR AS NINT, " .
            "e.COLONIA AS COLONIA, e.POBLACION AS POBL, ci.NOMBRE AS CIUDAD, es.NOMBRE AS ESTADO, e.CODIGO_POSTAL AS CP, " .
            "e.TELEFONO1 AS TEL1, e.TELEFONO2 AS TEL2, e.EMAIL AS EMAIL, e.PTU AS PTU, e.IMSS AS CIMSS, e.PENSIONADO AS PENS$selLib " .
            "FROM EMPLEADOS e LEFT JOIN DEPTOS_NO dp ON dp.DEPTO_NO_ID = e.DEPTO_NO_ID LEFT JOIN PUESTOS_NO pu ON pu.PUESTO_NO_ID = e.PUESTO_NO_ID " .
            "LEFT JOIN FRECUENCIAS_PAGO fr ON fr.FREPAG_ID = e.FREPAG_ID LEFT JOIN REG_PATRONALES rp ON rp.REG_PATRONAL_ID = e.REG_PATRONAL_ID " .
            "LEFT JOIN TURNOS tu ON tu.TURNO_ID = e.TURNO_ID LEFT JOIN EMPLEADOS j ON j.EMPLEADO_ID = e.JEFE_INMEDIATO_ID " .
            "LEFT JOIN GRUPOS_PAGOS_ELECT g ON g.GRUPO_PAGO_ELECT_ID = e.GRUPO_PAGO_ELECT_ID LEFT JOIN TABLAS_NO ta ON ta.TABLA_NO_ID = e.TABLA_ANTIG_ID " .
            "LEFT JOIN CIUDADES ci ON ci.CIUDAD_ID = e.CIUDAD_ID LEFT JOIN ESTADOS es ON es.ESTADO_ID = ci.ESTADO_ID " .
            "LEFT JOIN CIUDADES cn ON cn.CIUDAD_ID = e.CIUDAD_NACIMIENTO_ID LEFT JOIN ESTADOS en ON en.ESTADO_ID = cn.ESTADO_ID$joinLib " .
            "WHERE 1 = 1$w");
        $cat = function ($lista, $v) { $v = self::t($v); return $v !== null && $v !== '' && isset($lista[$v]) ? $lista[$v] : (string) $v; };
        $sat = function ($v) { $v = trim((string) $v); return $v === '' ? '' : str_pad($v, 2, '0', STR_PAD_LEFT); };
        $sn = function ($v) { $v = self::t($v); return $v === 'S' || $v === '1' || $v === 1 ? 'Sí' : ($v === null || $v === '' ? '' : 'No'); };
        $num = function ($v) { return $v === null || $v === '' ? null : (float) $v; };
        $emps = array(); $porEstatus = array();
        foreach ($rows as $r) {
            $estatus = self::t($r['EST']);
            $e = array('numero' => $r['NUMERO'], 'nombre' => self::t($r['NOMBRE']), 'paterno' => self::t($r['AP']), 'materno' => self::t($r['AM']),
                'nombres' => self::t($r['NOMBRES']), 'estatus' => $cat(self::$estatusEmpleado, $estatus), 'ingreso' => self::f($r['FING']),
                'baja' => $estatus !== 'A' ? self::f($r['FBAJA']) : null,
                'departamento' => self::t($r['DEPTO']), 'puesto' => self::t($r['PUESTO']), 'frecuencia' => self::t($r['FREC']),
                'registro' => self::t($r['REGP']), 'turno' => self::t($r['TURNO']), 'jefe' => self::t($r['JEFE']), 'esJefe' => $sn($r['ESJEFE']),
                'contrato' => $cat(self::$contratosSat, $sat($r['CONTRATO'])), 'jornada' => $cat(self::$jornadasSat, $sat($r['JSAT'])),
                'horasJornada' => $num($r['JHRS']), 'regimen' => $cat(self::$regimenesSat, $sat($r['REGF'])), 'sindicalizado' => $sn($r['SIND']),
                'formaPago' => $cat(self::$formasPago, $r['FPAGO']), 'tipoSalario' => $cat(self::$tiposSalario, $r['TSAL']),
                'sd' => $num($r['SD']), 'sh' => $num($r['SH']), 'sdi' => $num($r['SDI']), 'pctInteg' => $num($r['PCT']),
                'zona' => self::t($r['ZONA']), 'tablaAntig' => self::t($r['TANTIG']), 'grupoPago' => self::t($r['GRUPOPE']),
                'cuenta' => self::t($r['CUENTA']), 'rfc' => self::t($r['RFC']), 'curp' => self::t($r['CURP']), 'imss' => self::t($r['IMSS']),
                'umf' => self::t($r['UMF']), 'sexo' => $cat(array('M' => 'Masculino', 'F' => 'Femenino'), $r['SEXO']),
                'nacimiento' => self::f($r['FNAC']), 'lugarNac' => trim(self::t($r['CNAC']) . (self::t($r['ENAC']) ? ', ' . self::t($r['ENAC']) : ''), ', '),
                'estadoCivil' => $cat(self::$estadosCiviles, $r['ECIVIL']), 'hijos' => $r['HIJOS'] === null ? null : (int) $r['HIJOS'],
                'padre' => self::t($r['PADRE']), 'madre' => self::t($r['MADRE']), 'calle' => self::t($r['CALLE']), 'numExt' => self::t($r['NEXT']),
                'numInt' => self::t($r['NINT']), 'colonia' => self::t($r['COLONIA']), 'poblacion' => self::t($r['POBL']), 'ciudad' => self::t($r['CIUDAD']),
                'estado' => self::t($r['ESTADO']), 'cp' => self::t($r['CP']), 'tel1' => self::t($r['TEL1']), 'tel2' => self::t($r['TEL2']),
                'email' => self::t($r['EMAIL']), 'ptu' => $sn($r['PTU']), 'cotizaImss' => $sn($r['CIMSS']), 'pensionado' => $sn($r['PENS']),
                'particulares' => array());
            foreach ($part as $p) {
                $v = $r[$p['k']];
                if ($p['tipo'] === 'F') $v = self::f($v);
                elseif ($p['tipo'] === 'N') $v = $v === null || $v === '' ? null : (float) $v;
                else $v = self::t($v);
                $e['particulares'][] = $v;
            }
            $emps[] = $e;
            $porEstatus[$e['estatus']] = (isset($porEstatus[$e['estatus']]) ? $porEstatus[$e['estatus']] : 0) + 1;
        }
        $ord = isset($o['orden']) ? $o['orden'] : 'numero';
        usort($emps, function ($a, $b) use ($ord) {
            if ($ord === 'departamento') { $c = strcmp((string) $a['departamento'], (string) $b['departamento']); if ($c) return $c; }
            return $ord === 'nombre' ? strcmp($a['nombre'], $b['nombre']) : strnatcmp($a['numero'], $b['numero']);
        });
        return array('empleados' => $emps, 'particulares' => $part, 'porEstatus' => $porEstatus, 'estatus' => $est);
    }

    /**
     * Impuestos de nómina / Subsidio para el empleo (como Microsip): por empleado, de los pagos con fecha dentro del período
     * (mismo año). ISR retenido = conceptos con ID_INTERNO 8; SUBEM entregado = ID_INTERNO 7; SUBEM aplicado = PAGOS_NOMINA.CAS_APLICADO;
     * impuesto estatal = PAGOS_NOMINA.BASE_IMPTO_ESTATAL (percepciones con INTEG_IMPTO_ESTATAL) × la tasa del tipo de ISN del registro
     * patronal (o la de las preferencias). No entran los empleados con "no aplicar impuestos" (DESHAB_IMPTOS).
     */
    public function impuestos($empresa, $del, $al, array $o)
    {
        self::periodo($del, $al);
        $w = self::filtroGrupo($o);
        $sub = function ($cond) { return "(SELECT COALESCE(SUM(d.IMPORTE), 0) FROM PAGOS_NOMINA_DET d JOIN CONCEPTOS_NO c ON c.CONCEPTO_NO_ID = d.CONCEPTO_NO_ID " .
            "WHERE d.PAGO_NOMINA_ID = p.PAGO_NOMINA_ID AND $cond)"; };
        $pagos = $this->oq($empresa,
            "SELECT p.EMPLEADO_ID AS EID, TRIM(e.NUMERO) AS NUMERO, e.NOMBRE_COMPLETO AS NOMBRE, e.RFC AS RFC, dp.NOMBRE AS DEPTO, " .
            "TRIM(r.NUM_REG_PATRONAL) AS REGPAT, t.PCTJE_IMPUESTO AS PCT, t.TIPO_CALC AS TCALC, p.TIPO_NOM AS TN, p.APLICADO AS APL, " .
            "p.TOTAL_PERCEP AS TP, p.TOTAL_PERCEP_GRAV AS TG, p.BASE_IMPTO_ESTATAL AS BIE, p.CAS_APLICADO AS CAS, " .
            $sub("c.ID_INTERNO = '8'") . " AS ISR, " . $sub("c.ID_INTERNO = '7'") . " AS SUBE " .
            "FROM PAGOS_NOMINA p JOIN EMPLEADOS e ON e.EMPLEADO_ID = p.EMPLEADO_ID LEFT JOIN DEPTOS_NO dp ON dp.DEPTO_NO_ID = e.DEPTO_NO_ID " .
            "LEFT JOIN REG_PATRONALES r ON r.REG_PATRONAL_ID = e.REG_PATRONAL_ID LEFT JOIN TIPOS_ISN t ON t.TIPO_ISN_ID = r.TIPO_ISN_ID " .
            "WHERE p.FECHA BETWEEN '$del' AND '$al' AND COALESCE(e.DESHAB_IMPTOS, 'N') <> 'S'$w");
        // Tasa de las preferencias de la empresa si el registro patronal no tiene tipo de ISN
        $pctPref = 0;
        foreach ($this->oq($empresa, "SELECT CAST(r.VALOR AS VARCHAR(40)) AS V FROM REGISTRY r WHERE r.NOMBRE = 'PCTJE_IMPTO_ESTATAL_NO'") as $x) $pctPref = (float) $x['V'];

        $emps = array(); $noAplicados = 0;
        foreach ($pagos as $p) {
            $id = (int) $p['EID'];
            $pct = $p['PCT'] !== null ? ((self::t($p['TCALC']) ?: 'P') === 'P' ? (float) $p['PCT'] : 0) : $pctPref;
            if (!isset($emps[$id])) $emps[$id] = array('numero' => $p['NUMERO'], 'nombre' => self::t($p['NOMBRE']), 'rfc' => self::t($p['RFC']),
                'departamento' => self::t($p['DEPTO']), 'registro' => self::t($p['REGPAT']), 'pct' => $pct, 'pagos' => 0,
                'percepciones' => 0, 'gravable' => 0, 'isr' => 0, 'subeAplicado' => 0, 'subeEntregado' => 0, 'baseEstatal' => 0);
            $x = &$emps[$id];
            $x['pagos']++;
            $x['percepciones'] += (float) $p['TP']; $x['gravable'] += (float) $p['TG']; $x['isr'] += (float) $p['ISR'];
            $x['subeAplicado'] += (float) $p['CAS']; $x['subeEntregado'] += (float) $p['SUBE']; $x['baseEstatal'] += (float) $p['BIE'];
            unset($x);
            if ($p['APL'] !== 'S') $noAplicados++;
        }
        $tot = array('empleados' => 0, 'pagos' => 0, 'percepciones' => 0, 'gravable' => 0, 'isr' => 0, 'subeAplicado' => 0, 'subeEntregado' => 0,
            'baseEstatal' => 0, 'estatal' => 0);
        $porRegistro = array();
        foreach ($emps as &$x) {
            foreach (array('percepciones', 'gravable', 'isr', 'subeAplicado', 'subeEntregado', 'baseEstatal') as $k) $x[$k] = round($x[$k], 2);
            $x['estatal'] = round($x['baseEstatal'] * $x['pct'] / 100, 2);
            $tot['empleados']++;
            foreach (array('pagos', 'percepciones', 'gravable', 'isr', 'subeAplicado', 'subeEntregado', 'baseEstatal') as $k) $tot[$k] += $x[$k];
            $rk = (string) $x['registro'];
            if (!isset($porRegistro[$rk])) $porRegistro[$rk] = array('registro' => $rk, 'pct' => $x['pct'], 'empleados' => 0, 'base' => 0, 'impuesto' => 0);
            $porRegistro[$rk]['empleados']++; $porRegistro[$rk]['base'] += $x['baseEstatal'];
        }
        unset($x);
        // El impuesto estatal se declara por registro patronal: tasa × base total (no la suma de los redondeos por empleado)
        foreach ($porRegistro as &$r) { $r['base'] = round($r['base'], 2); $r['impuesto'] = round($r['base'] * $r['pct'] / 100, 2); $tot['estatal'] += $r['impuesto']; }
        unset($r);
        foreach ($tot as $k => $v) if (!in_array($k, array('empleados', 'pagos'), true)) $tot[$k] = round($v, 2);

        $emps = array_values($emps);
        $ord = isset($o['orden']) ? $o['orden'] : 'numero';
        usort($emps, function ($a, $b) use ($ord) {
            if ($ord === 'nombre') return strcmp($a['nombre'], $b['nombre']);
            if ($ord === 'departamento') { $c = strcmp((string) $a['departamento'], (string) $b['departamento']); if ($c) return $c; }
            return strnatcmp($a['numero'], $b['numero']);
        });
        ksort($porRegistro);
        return array('nomina' => array('id' => 0, 'pago' => $al, 'del' => $del, 'al' => $al, 'tipo' => '', 'dias' => 0, 'frecuencia' => ''),
            'periodo' => array('del' => $del, 'al' => $al), 'empleados' => $emps, 'totales' => $tot,
            'porRegistro' => array_values($porRegistro), 'noAplicados' => $noAplicados);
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

        $w = self::filtroGrupo($o);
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
