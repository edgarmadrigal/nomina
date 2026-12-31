<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Nómina completa (solo administrador). Tablas en application/sql/nomina_calculo.sql.
 * El cálculo vive en application/libraries/NominaMotor.php; aquí se leen tarifas/parámetros
 * y los datos de Microsip para comparar.
 */
class NominaModel extends CI_Model {


    /** Empresas con Microsip (para importar y comparar). */
    public function empresas()
    {
        return $this->db->query(
            "SELECT e.id, e.nombre, me.servidor FROM dbo.MicrosipEmpresa me JOIN dbo.empresas e ON e.id = me.empresa_id
             WHERE me.activo = 1 ORDER BY e.nombre")->result_array();
    }

    private function servidor($empresaId)
    {
        $r = $this->db->query("SELECT servidor FROM dbo.MicrosipEmpresa WHERE empresa_id = ? AND activo = 1", array((int) $empresaId))->row_array();
        if (!$r || !preg_match('/^[A-Za-z0-9_]+$/', $r['servidor'])) return null;
        return $r['servidor'];
    }

    /** SELECT de Firebird por OPENQUERY al servidor vinculado de la empresa. */
    public function openquery($empresaId, $firebird)
    {
        $srv = $this->servidor($empresaId);
        if (!$srv) throw new Exception('La empresa no tiene Microsip.');
        $q = $this->db->query('SELECT * FROM OPENQUERY([' . $srv . "], '" . str_replace("'", "''", $firebird) . "')");
        if (!$q) { $e = $this->db->error(); throw new Exception('Microsip: ' . $e['message']); }
        return $q->result_array();
    }

    /**
     * Como openquery(), pero regresa una columna de texto largo (BLOB SUB_TYPE TEXT, p. ej. el XML del CFDI) con sus bytes originales:
     * por el servidor vinculado el texto llega con los acentos codificados dos veces (UTF-8 leído como Latin-1), y eso rompe el sello.
     * $columnas = columnas normales del resultado; $binaria = la columna de texto largo (llega en $binaria . '_BIN').
     */
    public function openqueryBinario($empresaId, $firebird, array $columnas, $binaria)
    {
        $srv = $this->servidor($empresaId);
        if (!$srv) throw new Exception('La empresa no tiene Microsip.');
        $l = function ($c) { return '[' . preg_replace('/[^A-Za-z0-9_]/', '', $c) . ']'; };
        $b = preg_replace('/[^A-Za-z0-9_]/', '', $binaria);
        $sel = implode(', ', array_map(function ($c) use ($l) { return 'q.' . $l($c); }, $columnas));
        $q = $this->db->query('SELECT ' . $sel . ($sel !== '' ? ', ' : '') . 'CAST(CAST(q.[' . $b . '] AS VARCHAR(MAX)) AS VARBINARY(MAX)) AS [' . $b . '_BIN] ' .
            'FROM OPENQUERY([' . $srv . "], '" . str_replace("'", "''", $firebird) . "') q");
        if (!$q) { $e = $this->db->error(); throw new Exception('Microsip: ' . $e['message']); }
        return $q->result_array();
    }

    /**
     * Para comparar contra Microsip: usa el salario mínimo (zona A) y la UMA que tiene capturados la empresa en Microsip
     * (SALARIOS_MIN) a la fecha. Si no coinciden con los oficiales (NomParametro) lo avisa: Microsip está calculando mal.
     */
    public function configMicrosip($empresaId, array $cfg, $fecha)
    {
        $cfg['avisos'] = array();
        $vig = array();
        foreach ($this->openquery($empresaId, "SELECT s.ZONA AS Z, s.SALARIO_DIARIO AS SD FROM SALARIOS_MIN s WHERE s.FECHA_VIGENCIA <= '$fecha' ORDER BY s.FECHA_VIGENCIA") as $r)
            $vig[trim($r['Z'])] = (float) $r['SD'];
        foreach (array('A' => array('SALARIO_MINIMO', 'salario mínimo'), 'U' => array('UMA', 'UMA')) as $z => $x) {
            if (!isset($vig[$z])) continue;
            $oficial = isset($cfg['parametros'][$x[0]]) ? (float) $cfg['parametros'][$x[0]] : 0;
            if (abs($vig[$z] - $oficial) >= 0.005) {
                $cfg['avisos'][] = 'Microsip de esta empresa tiene ' . $x[1] . ' de ' . number_format($vig[$z], 2) . ' (el vigente es ' . number_format($oficial, 2) .
                                    '): la comparación usa el de Microsip, pero la nómina de Microsip está mal calculada.';
                $cfg['parametros'][$x[0]] = $vig[$z];
            }
        }
        return $cfg;
    }

    /** Configuración del motor vigente a una fecha (Y-m-d). */
    public function configMotor($fecha)
    {
        $anio = (int) substr($fecha, 0, 4);
        $maxAnio = $this->db->query("SELECT MAX(anio) AS a FROM dbo.NomTarifa WHERE anio <= ?", array($anio))->row_array();
        $anioTar = $maxAnio && $maxAnio['a'] ? (int) $maxAnio['a'] : $anio;
        $tarifas = array();
        foreach ($this->db->query("SELECT tipo, limiteInferior, cuotaFija, porcentaje FROM dbo.NomTarifa WHERE anio = ?", array($anioTar))->result_array() as $t) {
            $tarifas[$t['tipo']][] = array('li' => (float) $t['limiteInferior'], 'cuota' => (float) $t['cuotaFija'], 'pct' => (float) $t['porcentaje']);
        }
        $parametros = array();
        $sql = "SELECT p.clave, p.valor FROM dbo.NomParametro p
                WHERE p.vigenteDesde = (SELECT MAX(x.vigenteDesde) FROM dbo.NomParametro x WHERE x.clave = p.clave AND x.vigenteDesde <= ?)";
        foreach ($this->db->query($sql, array($fecha))->result_array() as $p) $parametros[$p['clave']] = (float) $p['valor'];
        $imss = array();
        $sql = "SELECT c.clave, c.base, c.obrero, c.patron FROM dbo.NomCuotaIMSS c
                WHERE c.vigenteDesde = (SELECT MAX(x.vigenteDesde) FROM dbo.NomCuotaIMSS x WHERE x.clave = c.clave AND x.vigenteDesde <= ?)";
        foreach ($this->db->query($sql, array($fecha))->result_array() as $c) {
            $imss[$c['clave']] = array('base' => $c['base'], 'obrero' => (float) $c['obrero'], 'patron' => (float) $c['patron']);
        }
        return array('tarifas' => $tarifas, 'parametros' => $parametros, 'imss' => $imss, 'anioTarifa' => $anioTar);
    }

    public function importar($empresaId)
    {
        $r = $this->db->query("EXEC dbo.NomImportaMicrosip @empresa_id = ?", array((int) $empresaId));
        if (!$r) { $e = $this->db->error(); return array('exito' => 0, 'mensaje' => $e['message']); }
        return $r->row_array();
    }

    // ---------------- Catálogos ----------------
    public function tarifas($anio)
    {
        return $this->db->query("SELECT tipo, limiteInferior, cuotaFija, porcentaje FROM dbo.NomTarifa WHERE anio = ? ORDER BY tipo, limiteInferior", array((int) $anio))->result_array();
    }
    public function aniosTarifa()
    {
        return array_map(function ($r) { return (int) $r['anio']; },
            $this->db->query("SELECT DISTINCT anio FROM dbo.NomTarifa ORDER BY anio DESC")->result_array());
    }
    public function parametros()
    {
        return $this->db->query("SELECT clave, CONVERT(VARCHAR(10), vigenteDesde, 23) AS vigenteDesde, valor, descripcion FROM dbo.NomParametro ORDER BY clave, vigenteDesde DESC")->result_array();
    }
    public function cuotasIMSS()
    {
        return $this->db->query("SELECT clave, CONVERT(VARCHAR(10), vigenteDesde, 23) AS vigenteDesde, nombre, base, obrero, patron FROM dbo.NomCuotaIMSS ORDER BY vigenteDesde DESC, clave")->result_array();
    }
    public function conceptos($empresaId)
    {
        return $this->db->query("SELECT clave, nombre, naturaleza, tipo, tipoSAT, idInterno, exencionISR, diasExentos, expresion, activo
                                 FROM dbo.NomConcepto WHERE empresa_id = ? ORDER BY naturaleza, clave", array((int) $empresaId))->result_array();
    }
    public function empleados($empresaId, $soloActivos = true)
    {
        return $this->db->query("SELECT empleado_id, nombre, rfc, curp, nss, CONVERT(VARCHAR(10), fechaIngreso, 23) AS fechaIngreso,
                                        salarioDiario, sbc, registroPatronal, estatus
                                 FROM dbo.NomEmpleado WHERE empresa_id = ? " . ($soloActivos ? "AND estatus = 'A' " : '') . "ORDER BY nombre",
                                array((int) $empresaId))->result_array();
    }
    public function registrosPatronales($empresaId)
    {
        return $this->db->query("SELECT registro, primaRiesgo, claseRiesgo FROM dbo.NomRegPatronal WHERE empresa_id = ?", array((int) $empresaId))->result_array();
    }

    /** Guarda un parámetro (nuevo valor con su fecha de vigencia). */
    public function guardarParametro($clave, $vigenteDesde, $valor, $descripcion)
    {
        $this->db->query("MERGE dbo.NomParametro AS t USING (SELECT ? AS clave, ? AS vigenteDesde) AS s
                          ON t.clave = s.clave AND t.vigenteDesde = s.vigenteDesde
                          WHEN MATCHED THEN UPDATE SET valor = ?, descripcion = ?
                          WHEN NOT MATCHED THEN INSERT (clave, vigenteDesde, valor, descripcion) VALUES (?, ?, ?, ?);",
                         array($clave, $vigenteDesde, $valor, $descripcion, $clave, $vigenteDesde, $valor, $descripcion));
        return true;
    }

    // ---------------- Comparación contra Microsip ----------------
    /** Últimas nóminas normales de Microsip de la empresa. */
    public function nominasMicrosip($empresaId)
    {
        $filas = $this->openquery($empresaId,
            "SELECT FIRST 30 n.NOMINA_ID AS ID, n.FECHA_INICIAL AS FI, n.FECHA_FINAL AS FF, n.FECHA_PAGO AS FP, n.ULT_NOMINA_MES AS U, " .
            "(SELECT COUNT(*) FROM PAGOS_NOMINA p WHERE p.NOMINA_ID = n.NOMINA_ID) AS EMPLEADOS " .
            "FROM NOMINAS n WHERE n.TIPO_NOM = 'N' ORDER BY n.FECHA_FINAL DESC");
        foreach ($filas as &$f) foreach (array('FI', 'FF', 'FP') as $k) $f[$k] = $this->fecha($f[$k]);
        return $filas;
    }

    private function fecha($v)
    {
        if ($v instanceof DateTime) return $v->format('Y-m-d');
        return substr((string) $v, 0, 10);
    }

    /**
     * Recalcula con el motor el ISR y el IMSS de una nómina ya hecha en Microsip y los compara.
     * Toma de Microsip las percepciones (gravable), días y SBC de cada empleado; el ISR del mes se
     * acumula desde la nómina siguiente a la última "última del mes".
     */
    public function compararNomina($empresaId, $nominaId, array $calc = null, array $virtual = null)
    {
        $nominaId = (int) $nominaId;
        // Nómina proyectada (nominaVirtual): el mes se arma con las de Microsip hasta la plantilla y la proyectada al final (ID 0)
        $ancla = $virtual ? (int) $virtual['plantilla'] : $nominaId;
        $nominas = $this->openquery($empresaId,
            "SELECT n.NOMINA_ID AS ID, n.FECHA_FINAL AS FF, n.FECHA_PAGO AS FP, n.ULT_NOMINA_MES AS U, n.DIAS_PERIODO AS DP, n.TIPO_NOM AS TN, n.CALCULAR_ISR_ANUAL AS CIA FROM NOMINAS n " .
            "WHERE n.FECHA_FINAL <= (SELECT x.FECHA_FINAL FROM NOMINAS x WHERE x.NOMINA_ID = $ancla) " .
            "AND n.FECHA_FINAL > (SELECT x.FECHA_FINAL - 70 FROM NOMINAS x WHERE x.NOMINA_ID = $ancla) ORDER BY n.FECHA_FINAL");
        if ($virtual) {
            $nominaId = 0;
            $nominas[] = array('ID' => 0, 'FF' => $virtual['nom']['FF'], 'FP' => $virtual['nom']['FP'], 'U' => $virtual['nom']['U'], 'DP' => $virtual['nom']['DP'], 'TN' => 'N', 'CIA' => 0);
        }
        if (!$nominas) throw new Exception('No encontré esa nómina en Microsip.');
        // Nóminas del mismo "mes de nómina" que la elegida
        $grupo = array();
        foreach ($nominas as $n) {
            if ((int) $n['ID'] === $nominaId) { $grupo[] = $n; break; }
            $grupo[] = $n;
            if ((int) $n['U'] === 1 && $n['TN'] === 'N') $grupo = array();
        }
        $sel = end($grupo);
        $ids = implode(',', array_filter(array_map(function ($n) { return (int) $n['ID']; }, $grupo)));
        // Nóminas especiales (aguinaldo, etc.): suman al acumulado del mes, sin días
        $diasNom = array(); $especial = array();
        foreach ($grupo as $n) {
            $especial[(int) $n['ID']] = $n['TN'] !== 'N';
            $diasNom[(int) $n['ID']] = $n['TN'] !== 'N' ? 0 : ((float) $n['DP'] > 0 ? (float) $n['DP'] : 7);
        }

        $pagos = $ids === '' ? array() : $this->openquery($empresaId,
            "SELECT p.NOMINA_ID AS NID, p.EMPLEADO_ID AS EID, TRIM(e.NUMERO) AS NUM, TRIM(e.NOMBRE_COMPLETO) AS NOMBRE, e.SALARIO_DIARIO AS SD, e.PCTJE_INTEG AS PI, " .
            "p.SALARIO_INTEG AS SBC, p.DIAS_TRAB AS DT, p.DIAS_VAC AS DV, p.DIAS_COT AS DC, p.DIAS_AUS_IMSS AS AUS, p.SBC_EXCED AS B_EXC, p.SBC_SMDF AS B_SMDF, p.SBC_RIESGO AS B_RIE, p.SBC_INFON AS B_INF, p.SBC_DIN AS B_DIN, p.SBC_RETIRO AS B_RET, p.SBC_IV_CV AS B_IVCV, p.TOTAL_PERCEP AS TP, p.TOTAL_PERCEP_GRAV AS TG, " .
            "(SELECT SUM(d.IMPORTE_GRAVABLE) FROM PAGOS_NOMINA_DET d JOIN CONCEPTOS_NO c ON c.CONCEPTO_NO_ID = d.CONCEPTO_NO_ID " .
            " WHERE d.PAGO_NOMINA_ID = p.PAGO_NOMINA_ID AND c.NATURALEZA = 'P' AND c.TIPO_SAT IN (2, 21) AND c.TIPO_PERCEP <> 'A') AS IRR, " .   // aguinaldo y prima vacacional (art. 174 RLISR); de tipo A Microsip los grava como ordinarios
            "(SELECT SUM(d.IMPORTE_GRAVABLE) FROM PAGOS_NOMINA_DET d JOIN CONCEPTOS_NO c ON c.CONCEPTO_NO_ID = d.CONCEPTO_NO_ID " .
            " WHERE d.PAGO_NOMINA_ID = p.PAGO_NOMINA_ID AND c.NATURALEZA = 'P' AND c.TIPO_PERCEP = 'B' AND c.TIPO_SAT NOT IN (2, 21)) AS MENS, " .   // tipo mensual (VPA): entra completo al ingreso mensual
            "(SELECT SUM(d.IMPORTE - d.IMPORTE_GRAVABLE) FROM PAGOS_NOMINA_DET d JOIN CONCEPTOS_NO c ON c.CONCEPTO_NO_ID = d.CONCEPTO_NO_ID " .
            " WHERE d.PAGO_NOMINA_ID = p.PAGO_NOMINA_ID AND c.NATURALEZA = 'P' AND c.TIPO_SAT NOT IN (5, 19)) AS HEX, " .   // exentos que no cuentan para el tope del salario mínimo (todos menos fondo de ahorro y horas extra)
            "(SELECT SUM(d.IMPORTE) FROM PAGOS_NOMINA_DET d JOIN CONCEPTOS_NO c ON c.CONCEPTO_NO_ID = d.CONCEPTO_NO_ID WHERE d.PAGO_NOMINA_ID = p.PAGO_NOMINA_ID AND c.ID_INTERNO = '8') AS ISR, " .
            "(SELECT SUM(d.IMPORTE) FROM PAGOS_NOMINA_DET d JOIN CONCEPTOS_NO c ON c.CONCEPTO_NO_ID = d.CONCEPTO_NO_ID WHERE d.PAGO_NOMINA_ID = p.PAGO_NOMINA_ID AND c.ID_INTERNO = '9') AS IMSS " .
            "FROM PAGOS_NOMINA p JOIN EMPLEADOS e ON e.EMPLEADO_ID = p.EMPLEADO_ID WHERE p.NOMINA_ID IN ($ids)");
        if ($virtual) {   // pagos de la proyectada: percepciones, gravable y bases vienen de $calc
            foreach ($virtual['pagos'] as $v) $pagos[] = array('NID' => 0, 'EID' => $v['EID'], 'NUM' => $v['NUM'], 'NOMBRE' => $v['NOMBRE'], 'SD' => $v['SD'], 'PI' => $v['PI'],
                'SBC' => $v['SBC'], 'DT' => $v['DT'], 'DV' => $v['DV'], 'DC' => $v['DC'], 'AUS' => $v['AUS'], 'B_EXC' => 0, 'B_SMDF' => 0, 'B_RIE' => 0, 'B_INF' => 0, 'B_DIN' => 0, 'B_RET' => 0, 'B_IVCV' => 0,
                'TP' => 0, 'TG' => 0, 'IRR' => 0, 'MENS' => 0, 'HEX' => 0, 'ISR' => 0, 'IMSS' => 0);
        }

        // Acumulado del mes desde el sistema: las nóminas anteriores del grupo que ya están guardadas (NomNomina) se toman
        // de NomPago en lugar de PAGOS_NOMINA de Microsip
        $acumSistema = 0;
        $anteriores = array(); foreach ($grupo as $n) if ((int) $n['ID'] !== $nominaId) $anteriores[] = (int) $n['ID'];
        if ($anteriores) {
            $guardadas = array();
            foreach ($this->db->query("SELECT id, nominaMicrosipId FROM dbo.NomNomina WHERE empresa_id = ? AND nominaMicrosipId IN (" . implode(',', $anteriores) . ")", array((int) $empresaId))->result_array() as $g)
                $guardadas[(int) $g['nominaMicrosipId']] = (int) $g['id'];
            if ($guardadas) {
                $pagos = array_values(array_filter($pagos, function ($p) use ($guardadas) { return !isset($guardadas[(int) $p['NID']]); }));
                $idsG = implode(',', array_keys($guardadas));
                foreach ($this->db->query("SELECT n.nominaMicrosipId AS NID, p.empleadoMs AS EID, p.numero AS NUM, p.nombre AS NOMBRE, p.sd AS SD, p.sbc AS SBC, p.diasTrab AS DT, p.diasVac AS DV, " .
                         "p.percep AS TP, p.gravable AS TG, p.irregular AS IRR, p.mens AS MENS, p.hex AS HEX, p.isr AS ISR, p.imss AS IMSS " .
                         "FROM dbo.NomPago p JOIN dbo.NomNomina n ON n.id = p.nomina_id WHERE n.empresa_id = ? AND n.nominaMicrosipId IN ($idsG)", array((int) $empresaId))->result_array() as $p) $pagos[] = $p;
                $acumSistema = count($guardadas);
            }
        }

        $this->load->library('NominaMotor');
        $cfg = $this->configMicrosip($empresaId, $this->configMotor($this->fecha($sel['FF'])), $this->fecha($sel['FF']));
        $motor = new NominaMotor($cfg);
        $sm = $motor->parametro('SALARIO_MINIMO');
        $reg = $this->db->query("SELECT TOP 1 primaRiesgo FROM dbo.NomRegPatronal WHERE empresa_id = ?", array((int) $empresaId))->row_array();
        $prima = $reg ? (float) $reg['primaRiesgo'] : 0;

        // Acumulado del mes por empleado (nóminas anteriores del grupo)
        // En orden de nómina, porque el ISR de lo irregular usa el acumulado ordinario hasta ese momento
        $orden = array(); foreach ($grupo as $i => $n) $orden[(int) $n['ID']] = $i;
        usort($pagos, function ($a, $b) use ($orden) { return $orden[(int) $a['NID']] - $orden[(int) $b['NID']]; });
        // Quien no tuvo pago en la primera nómina normal del mes (alta o reingreso después): hasta octubre de 2026 Microsip no le
        // hacía el ajuste mensual en ese mes (ISR de cada nómina por separado); desde noviembre de 2026 (actualización de Microsip)
        // sí lo ajusta con sus nóminas del mes. Validado: ~35 casos hasta la nómina del 25-oct y 12 desde la del 15-nov.
        $sinAjusteNuevos = $this->fecha($sel['FF']) < '2026-11-01';
        $primera = null; foreach ($grupo as $n) if ($n['TN'] === 'N') { $primera = (int) $n['ID']; break; }
        $enPrimera = array(); foreach ($pagos as $p) if ((int) $p['NID'] === $primera) $enPrimera[$p['NUM']] = 1;
        $previo = array(); $subNuevo = array();
        foreach ($pagos as $p) {
            if ((int) $p['NID'] === $nominaId) continue;
            if ($sinAjusteNuevos && !isset($enPrimera[$p['NUM']])) {
                // subsidio causado en sus nóminas anteriores del mes (cada una por separado), por si hay que recuperarlo en la última del mes
                if (!$especial[(int) $p['NID']]) $subNuevo[$p['NUM']] = (isset($subNuevo[$p['NUM']]) ? $subNuevo[$p['NUM']] : 0) + round($motor->subsidioPeriodo((float) $p['TG'] - (float) $p['IRR'], $diasNom[(int) $p['NID']]), 2);
                continue;
            }
            $k = $p['NUM'];
            if (!isset($previo[$k])) $previo[$k] = array('grav' => 0, 'dias' => 0, 'isr' => 0, 'irrEsp' => 0, 'isrEsp' => 0, 'tp' => 0, 'mens' => 0);
            if ($especial[(int) $p['NID']]) {   // aguinaldo y otras especiales: su ISR se recalcula en el ajuste (art. 174 RLISR)
                $previo[$k]['irrEsp'] += (float) $p['TG'];
                $previo[$k]['isrEsp'] += (float) $p['ISR'];
                continue;
            }
            $irr = (float) $p['IRR'];
            $previo[$k]['grav'] += (float) $p['TG'] - $irr;
            $previo[$k]['mens'] += (float) $p['MENS'];
            $previo[$k]['tp'] += (float) $p['TP'] - (float) $p['HEX'] - $irr;
            $previo[$k]['dias'] += $diasNom[(int) $p['NID']];
            $previo[$k]['dt'] = (isset($previo[$k]['dt']) ? $previo[$k]['dt'] : 0) + (float) $p['DT'] + (float) (isset($p['DV']) ? $p['DV'] : 0);
            // Lo retenido por lo irregular no cuenta para el ajuste mensual del ISR ordinario
            $isrIrr = round($motor->isrIrregularAjuste($previo[$k]['grav'] - $previo[$k]['mens'], $irr, $previo[$k]['dias'], $previo[$k]['mens']), 2);
            $previo[$k]['isr']  += (float) $p['ISR'] - $isrIrr;
            $previo[$k]['irrEsp'] += $irr; $previo[$k]['isrEsp'] += $isrIrr;   // prima vacacional u otro irregular pagado antes en el mes: su ISR se recalcula en el ajuste, como el aguinaldo
        }

        // Parte variable del SBC vigente (último movimiento afiliatorio): con salario mínimo y sin parte variable
        // el patrón paga la cuota obrera del IMSS (art. 36 LSS)
        $fechaNom = $this->fecha($sel['FF']);
        $variable = array();
        foreach ($this->openquery($empresaId, "SELECT i.EMPLEADO_ID AS EID, i.PERCEP_VAR_DIARIA AS V, i.PCTJE_INTEG AS PI, i.SALARIO_DIARIO AS SD FROM INCIDENCIAS i " .
                 ($virtual ? '' : "JOIN PAGOS_NOMINA p ON p.EMPLEADO_ID = i.EMPLEADO_ID AND p.NOMINA_ID = $nominaId ") .
                 "WHERE i.TIPO IN ('I', 'R', 'S', 'P') " . ($virtual ? 'AND i.EMPLEADO_ID IN (' . $virtual['eids'] . ') ' : '') . "AND i.FECHA <= '$fechaNom' AND i.FECHA > CAST('$fechaNom' AS DATE) - 800 ORDER BY i.EMPLEADO_ID, i.FECHA, i.INCIDENCIA_ID") as $x) {
            $variable[(int) $x['EID']] = array('v' => (float) $x['V'], 'pi' => (float) $x['PI'], 'sd' => (float) $x['SD']);
        }
        // Nómina con cálculo anual (art. 97 LISR): el ISR anual a cargo se suma al ISR de la nómina y el saldo a favor va aparte (concepto A)
        $anual = array();
        if (in_array(strtoupper(trim((string) $sel['CIA'])), array('1', 'T', 'TRUE', 'S'), true)) {
            $this->load->model('NominaReportesModel');
            $an = $this->NominaReportesModel->isrAnual($empresaId, (int) substr($this->fecha($sel['FP']), 0, 4), array());
            foreach ($an['empleados'] as $x) if ($x['aplica'] && $x['enCalculo']) $anual[$x['numero']] = $x;
        }
        $filas = array(); $res = array('empleados' => 0, 'isrOk' => 0, 'imssOk' => 0, 'isrMs' => 0, 'isrSis' => 0, 'imssMs' => 0, 'imssSis' => 0);
        $dias = $diasNom[$nominaId];
        foreach ($pagos as $p) {
            if ((int) $p['NID'] !== $nominaId) continue;
            $k = $p['NUM'];
            // Cálculo completo: percepciones, gravable y bases del IMSS que calculó el motor (no las de Microsip)
            if ($calc !== null && isset($calc[(int) $p['EID']])) {
                $o = $calc[(int) $p['EID']];
                foreach (array('TG', 'IRR', 'HEX', 'TP', 'MENS', 'DT', 'DV') as $c) if (isset($o[$c])) $p[$c] = $o[$c];
                foreach (array('exc' => 'B_EXC', 'smdf' => 'B_SMDF', 'rie' => 'B_RIE', 'inf' => 'B_INF', 'din' => 'B_DIN', 'ret' => 'B_RET', 'ivcv' => 'B_IVCV') as $b => $c) $p[$c] = $o['bases'][$b];
            }
            $pv = isset($previo[$k]) ? $previo[$k] : array('grav' => 0, 'dias' => 0, 'isr' => 0, 'irrEsp' => 0, 'isrEsp' => 0, 'tp' => 0, 'mens' => 0);
            $irr = (float) $p['IRR'];
            $ord = (float) $p['TG'] - $irr;
            $sd = (float) $p['SD'];
            // Exención de salario mínimo (art. 96): Microsip la prueba con el GRAVABLE acumulado del mes + aguinaldo previo (las horas extra
            // exentas no cuentan) contra salario mínimo × días ACUMULADOS del mes (no los días trabajados, que vienen con decimales: 13.81).
            // Muestreo 2026-12-31 de 3,511 pagos de SM: 3,505 iguales (con las percepciones: 3,415).
            $isr = $motor->isrAjustado($pv['grav'] + $ord, $pv['dias'] + $dias, $pv['isr'], $irr, $sd, $pv['irrEsp'], $pv['isrEsp'], null, $pv['mens'] + (float) $p['MENS']);
            // Salario mínimo sin parte variable: el patrón paga la cuota obrera (art. 36 LSS)
            // sin parte variable = el SBC no pasa del salario diario integrado con el % del último movimiento
            if (isset($variable[(int) $p['EID']])) { $vi = $variable[(int) $p['EID']]; $salMin = $sm > 0 && $sd <= $sm && (float) $p['SBC'] <= NominaMotor::r2($vi['sd'] * (1 + $vi['pi'] / 100)) + 0.001; }
            else $salMin = $sm > 0 && $sd <= $sm && (float) $p['SBC'] <= round($sd * (1 + (float) $p['PI'] / 100), 2) + 0.01;
            $bases = array('exc' => $p['B_EXC'], 'smdf' => $p['B_SMDF'], 'rie' => $p['B_RIE'], 'inf' => $p['B_INF'], 'din' => $p['B_DIN'], 'ret' => $p['B_RET'], 'ivcv' => $p['B_IVCV']);
            $imss = $motor->imssPorBases($bases, (float) $p['SBC'], $prima);
            $imssObrero = $salMin ? 0.0 : $imss['obrero'];

            $isrMs = round((float) $p['ISR'], 2); $imssMs = round((float) $p['IMSS'], 2);
            // lo retenido en el año sin esta nómina, más el ISR de esta nómina calculado por el sistema, contra el ISR del ejercicio
            $cargo = 0.0; $favor = 0.0; $esAnual = isset($anual[$k]);
            if ($esAnual) {
                $a = $anual[$k];
                $difA = $a['sinAjuste'] ? 0.0 : round($a['retenido'] - $isrMs + $isr['retencion'] - $a['isrEjercicio'], 2);
                $cargo = $difA < 0 ? -$difA : 0.0; $favor = max($difA, 0.0);
            }
            // Alta sin ajuste mensual (Microsip antes de nov-2026): en la última nómina del mes, si en ésta ya no le toca subsidio, Microsip
            // recupera el subsidio causado en sus nóminas anteriores del mes (111 ISR ajustado por subsidio / 203 ajuste al subsidio causado)
            // y lo registra dos veces como ISR (201): ISR = el de la semana + 2 × subsidio recuperado. Validado en e43 ago-2026 (5 de 5).
            if ($sinAjusteNuevos && !isset($enPrimera[$k]) && (int) $sel['U'] === 1 && $isr['subsidio'] == 0 && empty($isr['exentoSalarioMinimo']) && !empty($subNuevo[$k]))
                $isr['retencion'] = round($isr['retencion'] + 2 * $subNuevo[$k], 2);
            $isrRet = round($isr['retencion'] + $cargo, 2);
            $f = array(
                'eid' => (int) $p['EID'], 'numero' => $k, 'nombre' => $p['NOMBRE'], 'sd' => $sd, 'sbc' => (float) $p['SBC'], 'diasTrab' => (float) $p['DT'], 'diasCot' => (float) $p['DC'],
                'percepciones' => (float) $p['TP'], 'gravable' => (float) $p['TG'], 'irregular' => $irr,
                'acumGravable' => round($pv['grav'] + $ord, 2), 'acumDias' => $pv['dias'] + $dias, 'retenidoPrevio' => round($pv['isr'], 2), 'aguinaldoPrevio' => round($pv['irrEsp'], 2), 'isrAguinaldoPrevio' => round($pv['isrEsp'], 2),
                'isrTarifa' => $isr['isr'], 'subsidio' => $isr['subsidio'], 'isrIrregular' => $isr['isrIrregular'],
                'isrSistema' => $isrRet, 'isrMicrosip' => $isrMs, 'isrDif' => round($isrRet - $isrMs, 2),
                'isrPeriodo' => $isr['retencion'], 'anual' => $esAnual ? 1 : 0, 'isrAnualCargo' => $cargo, 'saldoFavor' => $favor,
                'imssSistema' => $imssObrero, 'imssMicrosip' => $imssMs, 'imssDif' => round($imssObrero - $imssMs, 2),
                'imssPatron' => $imss['patron'], 'salarioMinimo' => $salMin ? 1 : 0,
                'percepMes' => round($pv['tp'] + (float) $p['TP'] - (float) $p['HEX'] - $irr, 2), 'topeSM' => round($sm * ($pv['dias'] + $dias), 2), 'acumDT' => round((isset($pv['dt']) ? $pv['dt'] : 0) + (float) $p['DT'] + (float) (isset($p['DV']) ? $p['DV'] : 0), 2),   // exención de salario mínimo (informativo)
            );
            $res['empleados']++;
            if (abs($f['isrDif']) < 0.005) $res['isrOk']++;   // exacto al centavo
            if (abs($f['imssDif']) < 0.005) $res['imssOk']++;
            $res['isrMs'] += $isrMs; $res['isrSis'] += $isrRet; $res['imssMs'] += $imssMs; $res['imssSis'] += $imssObrero;
            $filas[] = $f;
        }
        usort($filas, function ($a, $b) { return abs($b['isrDif']) + abs($b['imssDif']) <=> abs($a['isrDif']) + abs($a['imssDif']); });
        foreach (array('isrMs', 'isrSis', 'imssMs', 'imssSis') as $c) $res[$c] = round($res[$c], 2);
        $res['nominasDelMes'] = count($grupo);
        $res['periodo'] = $this->fecha($sel['FF']);
        $res['anioTarifa'] = $cfg['anioTarifa'];
        $res['avisos'] = $cfg['avisos'];
        $res['acumSistema'] = $acumSistema;
        if ($acumSistema) $res['avisos'][] = 'Acumulado del mes: ' . $acumSistema . ' de ' . (count($grupo) - 1) . ' nómina(s) anteriores del mes tomadas de las nóminas guardadas en el sistema; las demás, de Microsip.';
        return array('resumen' => $res, 'filas' => $filas);
    }

    /**
     * Entradas de la semana que genera el sistema (el TXT de excepciones, tabla asistenciaExportar, la última
     * vez que se generó para esa semana): por número de empleado, días, faltas, vacaciones, tiempo extra y
     * conceptos (premios, descanso trabajado, prima dominical, festivo).
     * Renglón: |1|Numero,días(6 − vac),faltas DDHMM (días + horas y minutos),TE HHMM,días con TE,0000,00,vacaciones,tipo
     */
    public function entradasSistema($empresaId, $fechaInicial)
    {
        $this->load->helper('semana');
        $sem = semana_de($fechaInicial);
        $rows = $this->db->query("SELECT * FROM dbo.asistenciaExportar WHERE empresa_id = ? AND Semana = ?", array((int) $empresaId, (int) $sem['semana']))->result_array();
        // Ajustes de la semana capturados en el sistema: las mismas entradas que lleva el TXT descargado
        $this->load->model('AjusteSemanaModel');
        $rows = $this->AjusteSemanaModel->aplicar($rows, $empresaId, $sem['anio'], $sem['semana']);
        $emp = array(); $claves = array(); $otroAnio = 0; $ajustados = 0;
        foreach ($rows as $r) {
            if (!empty($r['ajustado'])) $ajustados++;
            // importes capturados (|1.1|clave,importe) van como un concepto más del TXT
            if (!empty($r['Otros'])) foreach (preg_split('/\r?\n/', $r['Otros']) as $i => $linea) $r['Otros' . $i] = $linea;
            $p = array_map('trim', explode(',', preg_replace('/^\|1\|/', '', (string) $r['PrimerRenglon'])));
            if (count($p) < 3 || $p[0] === '') continue;
            $c = array(); $cap = array();
            $cols = array('PremioporAsistencia', 'PremioporPuntualidad', 'DescansoTrabajado', 'PrimaDominical', 'DiaFestivo');
            foreach (array_keys($r) as $k) if (preg_match('/^Otros\d+$/', $k)) $cols[] = $k;
            foreach ($cols as $k) {
                if (empty($r[$k])) continue;
                $x = array_map('trim', explode(',', preg_replace('/^\|1\.1\|/', '', $r[$k])));
                if ($x[0] === '') continue;
                $c[$x[0]] = isset($x[1]) ? (float) $x[1] : 1.0;
                // los importes capturados solo cuentan para quien los tiene; los demás se quedan con lo de Microsip
                if (strpos($k, 'Otros') === 0) $cap[$x[0]] = 1; else $claves[$x[0]] = 1;
            }
            $fechas = array();
            foreach (array('Lunes', 'Martes', 'Miercoles', 'Jueves', 'Viernes', 'Sabado', 'Domingo') as $d) {
                if (empty($r[$d . 'Falta'])) continue;
                $f = trim(preg_replace('/^\|1\.2\|/', '', $r[$d . 'Falta']));
                $fechas[] = $f;
                if (preg_match('#/(\d{4})$#', $f, $m) && abs((int) $m[1] - (int) substr($fechaInicial, 0, 4)) > 1) $otroAnio++;
            }
            $ddhmm = str_pad(preg_replace('/\D/', '', $p[2]), 5, '0', STR_PAD_LEFT);
            $te = isset($p[3]) ? str_pad(preg_replace('/\D/', '', $p[3]), 4, '0', STR_PAD_LEFT) : '0000';
            $emp[$p[0]] = array(
                'dias' => (float) $p[1],
                'faltaDias' => (int) substr($ddhmm, 0, 2), 'faltaHoras' => (int) substr($ddhmm, 2, 1) + (int) substr($ddhmm, 3, 2) / 60,
                'faltasTxt' => $ddhmm, 'te' => $te, 'horasExt' => (int) substr($te, 0, 2) + (int) substr($te, 2, 2) / 60,
                'vac' => isset($p[7]) ? (float) $p[7] : 0.0, 'conceptos' => $c, 'capturados' => array_keys($cap), 'fechasFalta' => $fechas,
            );
        }
        $avisos = array();
        if (!$emp) $avisos[] = 'El sistema no tiene generado el TXT de excepciones de la semana ' . $sem['semana'] . ' de ' . $sem['anio'] . ' para esta empresa.';
        if ($otroAnio) $avisos[] = 'El TXT guardado de la semana ' . $sem['semana'] . ' parece de otro año (fechas de falta). Vuelve a generarlo en el reporte de asistencia.';
        if ($ajustados) $avisos[] = $ajustados . ' empleado(s) con ajustes de la semana capturados en el sistema (horas extra, faltas, premios o importes).';
        return array('semana' => $sem['semana'], 'anio' => $sem['anio'], 'empleados' => $emp, 'claves' => array_keys($claves), 'avisos' => $avisos);
    }

    /**
     * Conceptos periódicos que le tocan a cada empleado de la nómina según sus asignaciones en Microsip, con las
     * reglas que sigue Microsip:
     * - CONCEPTOS_EMP: no suspendido y vigente en el periodo (si su importe sale en 0, Microsip no guarda el renglón).
     * - PRESTAMOS_EMP: activo (o liquidado dentro/después del periodo), con saldo, y que siga corriendo: se descontó en la
     *   nómina ordinaria anterior del empleado o empieza a retenerse en este periodo (hay préstamos "activos" que
     *   Microsip ya no descuenta). Un préstamo hoy suspendido cuenta igual que uno activo (Microsip no guarda la fecha de
     *   suspensión; si lleva tiempo suspendido ya no se descontó la semana anterior). Importe = la cuota sin pasar del saldo.
     * @return array 'emp' => [EMPLEADO_ID][CONCEPTO_NO_ID] => [cuota, i, origen],
     *               'asignado' => [EMPLEADO_ID][CONCEPTO_NO_ID] => 1 (alguna vez tuvo la asignación o el préstamo)
     */
    public function periodicosSistema($empresaId, $nominaId, $fi, $ff, $fp, $eids = null)
    {
        // $eids (lista separada por comas): empleados de una nómina proyectada, que aún no tiene PAGOS_NOMINA
        $filtro = function ($a) use ($eids, $nominaId) { return $eids !== null ? "WHERE $a.EMPLEADO_ID IN ($eids)" : "JOIN PAGOS_NOMINA p ON p.EMPLEADO_ID = $a.EMPLEADO_ID AND p.NOMINA_ID = " . (int) $nominaId; };
        $nominaId = (int) $nominaId; $emp = array(); $asignado = array();
        foreach ($this->openquery($empresaId, "SELECT ce.EMPLEADO_ID AS EID, ce.CONCEPTO_NO_ID AS CID, ce.CUOTA, ce.SUSPENDIDO AS SUSP, ce.VIGENCIA AS VIG, " .
                 "ce.FECHA_INI_VIGENCIA AS VINI, ce.FECHA_FIN_VIGENCIA AS VFIN FROM CONCEPTOS_EMP ce " .
                 $filtro('ce')) as $x) {
            $e = (int) $x['EID']; $c = (int) $x['CID'];
            $asignado[$e][$c] = 1;
            if ($x['SUSP'] === 'S') continue;
            if ($x['VIG'] === 'S' && (($x['VINI'] && $this->fecha($x['VINI']) > $ff) || ($x['VFIN'] && $this->fecha($x['VFIN']) < $fi))) continue;
            $emp[$e][$c] = array('cuota' => (float) $x['CUOTA'], 'i' => (float) $x['CUOTA'], 'origen' => 'periódico');
        }
        // nómina ordinaria anterior (para saber qué préstamos siguen corriendo)
        $ant = $this->openquery($empresaId, "SELECT FIRST 1 n.NOMINA_ID AS ID, n.FECHA_FINAL AS FF FROM NOMINAS n WHERE n.TIPO_NOM = 'N' AND n.FECHA_FINAL < '$fi' ORDER BY n.FECHA_FINAL DESC");
        $antId = $ant ? (int) $ant[0]['ID'] : 0; $antFf = $ant ? $this->fecha($ant[0]['FF']) : '1900-01-01';
        foreach ($this->openquery($empresaId, "SELECT pr.PRESTAMO_EMP_ID AS PRID, pr.EMPLEADO_ID AS EID, pr.CONCEPTO_NO_ID AS CID, pr.CUOTA, pr.IMPORTE AS IMP, pr.ESTATUS AS EST, " .
                 "pr.FECHA_INI_RET AS INI, pr.FECHA_FIN AS FIN, " .
                 "(SELECT SUM(d.IMPORTE) FROM PAGOS_NOMINA_DET d JOIN PAGOS_NOMINA p2 ON p2.PAGO_NOMINA_ID = d.PAGO_NOMINA_ID JOIN NOMINAS n2 ON n2.NOMINA_ID = p2.NOMINA_ID " .
                 " WHERE d.PRESTAMO_EMP_ID = pr.PRESTAMO_EMP_ID AND (n2.FECHA_PAGO < '$fp' OR (n2.FECHA_PAGO = '$fp' AND n2.NOMINA_ID < $nominaId))) AS PAG, " .
                 "(SELECT COUNT(*) FROM PAGOS_NOMINA_DET d JOIN PAGOS_NOMINA p3 ON p3.PAGO_NOMINA_ID = d.PAGO_NOMINA_ID " .
                 " WHERE d.PRESTAMO_EMP_ID = pr.PRESTAMO_EMP_ID AND p3.NOMINA_ID = $antId) AS ANT " .
                 "FROM PRESTAMOS_EMP pr " . $filtro('pr')) as $x) {
            $e = (int) $x['EID']; $c = (int) $x['CID'];
            $asignado[$e][$c] = 1;
            $ini = $this->fecha($x['INI']);
            if ($ini > $ff) continue;
            // activo; liquidado dentro o después del periodo; o suspendido (no se sabe desde cuándo: cuenta si se descontó la semana anterior)
            if (!($x['EST'] === 'A' || ($x['EST'] === 'L' && $x['FIN'] && $this->fecha($x['FIN']) >= $fi) || $x['EST'] === 'S')) continue;
            if ((int) $x['ANT'] === 0 && $ini <= $antFf) continue;   // no se descontó la semana pasada y no es nuevo: Microsip ya no lo trae
            $saldo = round((float) $x['IMP'] - (float) $x['PAG'], 2);
            if ($saldo <= 0.004) continue;
            $i = min((float) $x['CUOTA'], $saldo);
            if (isset($emp[$e][$c])) { $emp[$e][$c]['i'] += $i; $emp[$e][$c]['cuota'] += $i; }   // dos préstamos del mismo concepto
            else $emp[$e][$c] = array('cuota' => $i, 'i' => $i, 'origen' => 'préstamo');
        }
        return array('emp' => $emp, 'asignado' => $asignado);
    }
    /**
     * Cálculo COMPLETO de una nómina ya hecha en Microsip: con las mismas entradas que recibió Microsip
     * (días trabajados, vacaciones, faltas, horas extra, ausentismos, conceptos asignados con su cuota e
     * importes capturados) el motor calcula cada concepto, el gravable/exento, las bases y cuotas del IMSS
     * y el ISR, y se compara renglón por renglón contra PAGOS_NOMINA_DET.
     * $fuente = 'sistema': días, vacaciones, faltas, horas extra y premios salen del TXT que genera el sistema
     * y los conceptos periódicos y préstamos de las asignaciones del empleado (periodicosSistema); los importes
     * capturados en la excepción (producción, bonos) todavía de Microsip y se marca qué entrada no
     * coincide con lo que Microsip usó.
     */
    public function compararConceptos($empresaId, $nominaId, $fuente = 'microsip', $detalle = false, array $virtual = null)
    {
        // $virtual (nominaVirtual): nómina proyectada que Microsip aún no hace; entradas del sistema y sin nada que comparar
        $sistema = $fuente === 'sistema' || $virtual !== null;
        $nominaId = $virtual ? 0 : (int) $nominaId;
        $nom = $virtual ? array($virtual['nom']) : $this->openquery($empresaId, "SELECT n.NOMINA_ID AS ID, n.FECHA_PAGO AS FP, n.FECHA_INICIAL AS FI, n.FECHA_FINAL AS FF, n.DIAS_PERIODO AS DP, n.DIAS_A_COT AS DAC, n.TIPO_NOM AS TN, n.CALCULAR_ISR_ANUAL AS CIA " .
                                            "FROM NOMINAS n WHERE n.NOMINA_ID = $nominaId");
        if (!$nom) throw new Exception('No encontré esa nómina en Microsip.');
        $nom = $nom[0];
        $fp = $this->fecha($nom['FP']);
        $dp = (float) $nom['DP'] > 0 ? (float) $nom['DP'] : 7;

        $defs = array();
        foreach ($this->openquery($empresaId, "SELECT c.CONCEPTO_NO_ID AS ID, TRIM(c.CLAVE) AS CL, c.NOMBRE, c.NATURALEZA AS NAT, c.TIPO_CALC AS TC, " .
                 "TRIM(c.ID_INTERNO) AS II, c.TIPO_SAT AS SAT, c.TIPO_PERCEP AS TPC, c.EXENCION_ISR AS EX, c.SALMIN_EXEN AS SME, CAST(c.EXPRESION AS VARCHAR(3000)) AS EXPR FROM CONCEPTOS_NO c") as $c) {
            $defs[(int) $c['ID']] = $c;
        }
        $pagos = $virtual ? $virtual['pagos'] : $this->openquery($empresaId,
            "SELECT p.PAGO_NOMINA_ID AS PID, p.EMPLEADO_ID AS EID, TRIM(e.NUMERO) AS NUM, TRIM(e.NOMBRE_COMPLETO) AS NOMBRE, e.SALARIO_DIARIO AS SD, " .
            "p.JORNADA AS J, p.SALARIO_INTEG AS SBC, p.DIAS_TRAB AS DT, p.DIAS_VAC AS DV, p.DIAS_COT AS DC, p.FALTAS_DEC AS FD, p.DIAS_AUS_IMSS AS AUS, " .
            "p.DIAS_INCAP AS DI, p.HORAS_EXT_DEC AS HE, p.HORAS_EXT AS HEH, p.HORAS_ESP_DEC AS HSP, p.HORAS_ESP AS HSPH, p.TOTAL_PERCEP AS TP, p.TOTAL_RETEN AS TR, p.SBC_EXCED AS B_EXC, p.SBC_SMDF AS B_SMDF, " .
            "p.SBC_RIESGO AS B_RIE, p.SBC_INFON AS B_INF, p.SBC_DIN AS B_DIN, p.SBC_RETIRO AS B_RET, p.SBC_IV_CV AS B_IVCV " .
            "FROM PAGOS_NOMINA p JOIN EMPLEADOS e ON e.EMPLEADO_ID = p.EMPLEADO_ID WHERE p.NOMINA_ID = $nominaId");
        if ($virtual && !$pagos) throw new Exception('No hay empleados activos para la nómina proyectada.');
        $joinP = function ($a) use ($virtual, $nominaId) { return $virtual ? '' : "JOIN PAGOS_NOMINA p ON p.EMPLEADO_ID = $a.EMPLEADO_ID AND p.NOMINA_ID = $nominaId "; };
        $andP = function ($a) use ($virtual) { return $virtual ? " AND $a.EMPLEADO_ID IN (" . $virtual['eids'] . ") " : ''; };
        // Historial del SBC (altas, reingresos, modificaciones): si cambió dentro del periodo, las bases del IMSS van por tramos
        $fi = $this->fecha($nom['FI']); $ff = $this->fecha($nom['FF']);
        $hist = array();
        foreach ($this->openquery($empresaId, "SELECT i.EMPLEADO_ID AS EID, i.FECHA AS F, i.SALARIO_INTEG AS SBC FROM INCIDENCIAS i " .
                 $joinP('i') .
                 "WHERE i.TIPO IN ('I', 'R', 'S', 'P') " . $andP('i') . "AND i.SALARIO_INTEG > 0 AND i.FECHA <= '$ff' AND i.FECHA > CAST('$fi' AS DATE) - 400 ORDER BY i.EMPLEADO_ID, i.FECHA") as $x) {
            $hist[(int) $x['EID']][] = array('f' => $this->fecha($x['F']), 'sbc' => (float) $x['SBC']);
        }
        $tramos = function ($eid, $sbcPago) use ($hist, $fi) {
            $antes = null; $cambios = array();
            foreach (isset($hist[$eid]) ? $hist[$eid] : array() as $x) { if ($x['f'] <= $fi) $antes = $x['sbc']; else $cambios[] = $x; }
            if (!$cambios) return $sbcPago;
            if ($antes === null) { $x = array_shift($cambios); $ini = $x['f']; $sbc = $x['sbc']; if (!$cambios) return $sbcPago; }
            else { $ini = $fi; $sbc = $antes; }
            $t = array();
            foreach ($cambios as $c) {
                $t[] = array('sbc' => $sbc, 'dias' => (int) round((strtotime($c['f'] . ' 12:00') - strtotime($ini . ' 12:00')) / 86400));
                $ini = $c['f']; $sbc = $c['sbc'];
            }
            $t[] = array('sbc' => $sbc, 'dias' => 999);
            return $t;
        };
        // Días de incapacidad dentro del periodo (Microsip los toma de INCAPACIDADES; no le quitan el séptimo)
        $incap = array();
        foreach ($this->openquery($empresaId, "SELECT i.EMPLEADO_ID AS EID, i.FECHA AS F, i.DIAS AS D FROM INCAPACIDADES i " .
                 $joinP('i') . "WHERE i.FECHA <= '$ff' AND i.FECHA + i.DIAS > '$fi'" . $andP('i')) as $x) {
            $ini = max($this->fecha($x['F']), $fi);
            $fin = min(date('Y-m-d', strtotime($this->fecha($x['F']) . ' 12:00 +' . ((int) $x['D'] - 1) . ' days')), $ff);
            $n = (int) round((strtotime($fin . ' 12:00') - strtotime($ini . ' 12:00')) / 86400) + 1;
            if ($n > 0) $incap[(int) $x['EID']] = (isset($incap[(int) $x['EID']]) ? $incap[(int) $x['EID']] : 0) + $n;
        }
        // Horas como las guarda Microsip (HHMM): 607 = 6 h 07 min; el decimal viene redondeado a 2
        $horas = function ($hhmm, $dec) {
            if ($hhmm === null || $hhmm === '' || !is_numeric($hhmm)) return (float) $dec;
            $v = (int) round((float) $hhmm);
            return intdiv($v, 100) + ($v % 100) / 60;
        };
        $det = array(); $tplImp = array();
        if ($virtual) {
            foreach ($virtual['plantillaDet'] as $d) $tplImp[(int) $d['EID']][(int) $d['CID']] = (isset($tplImp[(int) $d['EID']][(int) $d['CID']]) ? $tplImp[(int) $d['EID']][(int) $d['CID']] : 0) + (float) $d['I'];
            // Base de cada empleado: su pago de la nómina plantilla, solo sueldo/séptimo y conceptos por fórmula (no capturados);
            // lo demás lo ponen el TXT, los ajustes de la semana y las asignaciones
            foreach ($virtual['plantillaDet'] as $d) {
                $c = isset($defs[(int) $d['CID']]) ? $defs[(int) $d['CID']] : null;
                if (!$c || !(in_array($c['II'], array('1', '2'), true) || (($c['II'] === null || $c['II'] === '') && $c['TC'] !== '$'))) continue;
                $det[-(int) $d['EID']][(int) $d['CID']] = array('cuota' => (float) $d['CUOTA'], 'u' => 0.0, 'i' => 0.0, 'g' => 0.0, 'x' => 0.0);
            }
        } else
        foreach ($this->openquery($empresaId, "SELECT d.PAGO_NOMINA_ID AS PID, d.CONCEPTO_NO_ID AS CID, d.CUOTA, d.UNIDADES AS U, d.IMPORTE AS I, " .
                 "d.IMPORTE_GRAVABLE AS G, d.IMPORTE_EXENTO AS X FROM PAGOS_NOMINA_DET d JOIN PAGOS_NOMINA p ON p.PAGO_NOMINA_ID = d.PAGO_NOMINA_ID " .
                 "WHERE p.NOMINA_ID = $nominaId") as $d) {
            $k = (int) $d['PID']; $c = (int) $d['CID'];
            if (!isset($det[$k][$c])) $det[$k][$c] = array('cuota' => (float) $d['CUOTA'], 'u' => 0.0, 'i' => 0.0, 'g' => 0.0, 'x' => 0.0);
            $det[$k][$c]['u'] += (float) $d['U']; $det[$k][$c]['i'] += (float) $d['I'];
            $det[$k][$c]['g'] += (float) $d['G']; $det[$k][$c]['x'] += (float) $d['X'];
        }
        // Exento ya dado en el año (conceptos con tope anual en UMA: prima vacacional, aguinaldo, prima dominical)
        $topeAnual = array();
        foreach ($defs as $id => $c) if ($c['NAT'] === 'P' && $c['EX'] === 'A') $topeAnual[] = $id;
        $previo = array();
        if ($topeAnual) {
            $ffN = $this->fecha($nom['FF']); $anio = substr($ffN, 0, 4);   // el año va por la fecha final del periodo, no por la de pago
            foreach ($this->openquery($empresaId,
                "SELECT d.EMPLEADO_ID AS EID, d.CONCEPTO_NO_ID AS CID, SUM(d.IMPORTE_EXENTO) AS X FROM PAGOS_NOMINA_DET d " .
                "JOIN PAGOS_NOMINA p ON p.PAGO_NOMINA_ID = d.PAGO_NOMINA_ID JOIN NOMINAS n ON n.NOMINA_ID = p.NOMINA_ID " .
                "WHERE d.CONCEPTO_NO_ID IN (" . implode(',', $topeAnual) . ") AND n.FECHA_FINAL >= '$anio-01-01' " .
                "AND (n.FECHA_FINAL < '$ffN' OR (n.FECHA_FINAL = '$ffN' AND n.NOMINA_ID < $nominaId)) GROUP BY d.EMPLEADO_ID, d.CONCEPTO_NO_ID") as $x) {
                $previo[(int) $x['EID']][(int) $x['CID']] = (float) $x['X'];
            }
        }

        $this->load->library('NominaMotor');
        $motor = new NominaMotor($this->configMicrosip($empresaId, $this->configMotor($this->fecha($nom['FF'])), $this->fecha($nom['FF'])));
        // Lo que no calcula el motor en esta etapa: ajustes de fin de mes y anuales (se toman de Microsip)
        $aparte = array('7', '8', '9', 'A', 'C', 'D');
        $orden = function ($c) {
            $tc = $c['II'] !== null && $c['II'] !== '' ? 0 : ($c['TC'] === '$' ? 1 : 2);
            return ($c['NAT'] === 'P' ? 0 : 10) + $tc;
        };
        // Entradas del sistema (TXT de excepciones) y cómo quedó la excepción en Microsip (importada o tocada a mano)
        $entradas = null; $excep = array(); $porClave = array(); $porInterno = array(); $periodicos = null; $txtCids = array();
        if ($sistema) {
            $entradas = $this->entradasSistema($empresaId, $fi);
            $periodicos = $this->periodicosSistema($empresaId, $nominaId, $fi, $ff, $fp, $virtual ? $virtual['eids'] : null);
            foreach ($defs as $id => $c) {
                $porClave[$c['CL']] = $id;
                if ($c['II'] !== null && $c['II'] !== '' && !isset($porInterno[$c['II']])) $porInterno[$c['II']] = $id;
            }
            $min = null; $tmp = array();
            foreach ($virtual ? array() : $this->openquery($empresaId, "SELECT x.EMPLEADO_ID AS EID, x.FECHA_HORA_CREACION AS FC, x.FECHA_HORA_ULT_MODIF AS FM FROM EXCEP_EMPLEADOS x WHERE x.NOMINA_ID = $nominaId") as $x) {
                $fc = strtotime($x['FC'] instanceof DateTime ? $x['FC']->format('Y-m-d H:i:s') : substr((string) $x['FC'], 0, 19));
                $fm = strtotime($x['FM'] instanceof DateTime ? $x['FM']->format('Y-m-d H:i:s') : substr((string) $x['FM'], 0, 19));
                $tmp[(int) $x['EID']] = array($fc, $fm);
                if ($min === null || $fc < $min) $min = $fc;
            }
            foreach ($entradas['claves'] as $k) if (isset($porClave[$k])) $txtCids[$porClave[$k]] = 1;
            foreach ($tmp as $e => $t) {
                $excep[$e] = $t[0] > $min + 120 ? 'capturada a mano en Microsip' : ($t[1] > $t[0] + 60 ? 'modificada en Microsip después de importar' : 'importada');
            }
        }
        $sinTxt = 0; $entradasOk = 0; $conTxt = array(); $sinTxtNum = array();
        $calc = array(); $porPago = array();
        foreach ($pagos as $p) {
            $pid = (int) $p['PID']; $eid = (int) $p['EID'];
            $lineas = isset($det[$pid]) ? $det[$pid] : array();
            if ($virtual && isset($incap[$eid])) $p['DC'] = max(0.0, round((float) $p['DC'] - $incap[$eid], 4));   // la incapacidad no cotiza
            $lcalc = $lineas; $entDif = array(); $cero = array(); $entradasPend = false; $capCids = array();
            $j = (float) $p['J'] > 0 ? (float) $p['J'] : 8;
            if ($sistema) {
                if (!isset($entradas['empleados'][$p['NUM']])) { $sinTxt++; $sinTxtNum[] = $p['NUM']; $entDif[] = array('campo' => 'Sin renglón en el TXT del sistema', 'sis' => '', 'ms' => ''); }
                else {
                    $t = $entradas['empleados'][$p['NUM']]; $conTxt[$p['NUM']] = 1;
                    // Faltas del TXT (de 6 días) llevadas a la semana de 7, como lo hace Microsip al importar: 1.2 → 1.4
                    $fd = round(($t['faltaDias'] + $t['faltaHoras'] / $j) * $dp / 6, 2);
                    $dv = $t['vac'];
                    $dt = max(0.0, round($dp - $dv - $fd, 2));
                    $heMs = $horas($p['HEH'], $p['HE']);
                    $cmp = function ($campo, $sis, $ms, $fmt = null) use (&$entDif) {
                        if (abs((float) $sis - (float) $ms) >= 0.005) $entDif[] = array('campo' => $campo, 'sis' => $fmt ? $fmt($sis) : $sis, 'ms' => $fmt ? $fmt($ms) : $ms);
                    };
                    $hhmm = function ($h) { $m = (int) round($h * 60); return sprintf('%d:%02d', intdiv($m, 60), $m % 60); };
                    $cmp('Días a pagar', $dt, (float) $p['DT']);
                    $cmp('Vacaciones', $dv, (float) $p['DV']);
                    $cmp('Faltas', $fd, (float) $p['FD']);
                    $cmp('Horas extra', $t['horasExt'], $heMs, $hhmm);
                    $p['DT'] = $dt; $p['DV'] = $dv; $p['FD'] = $fd; $p['AUS'] = count($t['fechasFalta']);
                    $p['HEH'] = $t['te']; $p['HE'] = round($t['horasExt'], 2);
                    if ((float) $p['DC'] <= 0 && $dt > 0) $p['DC'] = (float) $nom['DAC'];   // renglón que Microsip no tomó (p. ej. 4 o más faltas)
                    // Premios y demás conceptos del TXT: van si el TXT los trae, con el importe del TXT si es capturado
                    foreach (array_unique(array_merge($entradas['claves'], $t['capturados'])) as $k) {
                        if (!isset($porClave[$k])) continue;
                        if (in_array($k, $t['capturados'], true)) $capCids[$porClave[$k]] = 1;
                        $cid = $porClave[$k]; $tc = $defs[$cid]['TC'];
                        $tiene = isset($t['conceptos'][$k]); $enMs = isset($lineas[$cid]);
                        if ($tiene !== $enMs) $entDif[] = array('campo' => 'Concepto ' . $k . ' ' . trim($defs[$cid]['NOMBRE']), 'sis' => $tiene ? 'sí' : 'no', 'ms' => $enMs ? 'sí' : 'no');
                        if (!$tiene) { unset($lcalc[$cid]); continue; }
                        $v = $t['conceptos'][$k];
                        if (!isset($lcalc[$cid])) $lcalc[$cid] = array('cuota' => 0.0, 'u' => 0.0, 'i' => 0.0, 'g' => 0.0, 'x' => 0.0);
                        if ($tc === '$' && abs($v - 1) < 0.0001) {
                            // el TXT solo dice que aplica ("1"): el importe es el que se captura en Microsip; en la proyectada, el de la semana anterior
                            if ($virtual && isset($tplImp[$eid][$cid])) $lcalc[$cid]['i'] = $tplImp[$eid][$cid];
                        } elseif ($tc === '$') {
                            if ($enMs && abs($lineas[$cid]['i'] - $v) >= 0.005) $entDif[] = array('campo' => 'Importe ' . $k . ' ' . trim($defs[$cid]['NOMBRE']), 'sis' => $v, 'ms' => round($lineas[$cid]['i'], 2));
                            $lcalc[$cid]['i'] = $v;
                        } elseif (abs($v - 1) > 0.0001) $lcalc[$cid]['cuota'] = $v;
                    }
                    // Conceptos que dependen de los días y horas: si Microsip no los tuvo, se agregan
                    $agrega = function ($ii) use (&$lcalc, $porInterno) { if (isset($porInterno[$ii]) && !isset($lcalc[$porInterno[$ii]])) $lcalc[$porInterno[$ii]] = array('cuota' => 0.0, 'u' => 0.0, 'i' => 0.0, 'g' => 0.0, 'x' => 0.0); };
                    // sueldo y séptimo solo si Microsip no trajo ninguno (renglón rechazado); hay empleados sin séptimo
                    $conSueldo = false; foreach ($lineas as $cid => $l) if (isset($defs[$cid]) && in_array($defs[$cid]['II'], array('1', '2'), true)) $conSueldo = true;
                    if ($dt > 0 && !$conSueldo) { $agrega('1'); $agrega('2'); }
                    if ($virtual && $dt <= 0) foreach ($lcalc as $cid => $l) if (isset($defs[$cid]) && in_array($defs[$cid]['II'], array('1', '2'), true)) unset($lcalc[$cid]);   // sin días no hay sueldo ni séptimo (la plantilla sí los traía)
                    if ($dv > 0) $agrega('3');
                    if ($t['horasExt'] > 0) $agrega('4');
                }
                // Conceptos periódicos y préstamos: los que el empleado tiene asignados en Microsip, no los que trae el pago
                $per = isset($periodicos['emp'][$eid]) ? $periodicos['emp'][$eid] : array();
                if ((float) $p['DT'] + (float) $p['DV'] <= 0) $per = array();   // sin días pagados Microsip no aplica periódicos
                $asig = isset($periodicos['asignado'][$eid]) ? $periodicos['asignado'][$eid] : array();
                foreach ($asig as $cid => $uno) {
                    if (!isset($defs[$cid]) || isset($txtCids[$cid]) || isset($capCids[$cid]) || in_array($defs[$cid]['II'], $aparte, true)) continue;
                    $tiene = isset($per[$cid]); $enMs = isset($lineas[$cid]);
                    if ($tiene && $defs[$cid]['TC'] === '$' && abs($per[$cid]['i']) < 0.005) $tiene = false;   // importe fijo en 0: no hay renglón
                    if (!$tiene && !$enMs) continue;
                    $nombreP = $defs[$cid]['CL'] . ' ' . trim($defs[$cid]['NOMBRE']);
                    $puedeCero = $tiene && !$enMs && $defs[$cid]['TC'] !== '$';   // por fórmula: se sabe al calcular si sale en 0
                    if ($puedeCero) $cero[$cid] = count($entDif);
                    if ($tiene !== $enMs) $entDif[] = array('campo' => ($tiene ? ucfirst($per[$cid]['origen']) : 'Periódico') . ' ' . $nombreP, 'sis' => $tiene ? 'sí' : 'no', 'ms' => $enMs ? 'sí' : 'no');
                    if (!$tiene) { unset($lcalc[$cid]); continue; }
                    $x = $per[$cid]; $tc = $defs[$cid]['TC'];
                    if ($enMs) {
                        if ($tc === '$' && abs($lineas[$cid]['i'] - $x['i']) >= 0.005) $entDif[] = array('campo' => 'Importe ' . $nombreP, 'sis' => round($x['i'], 2), 'ms' => round($lineas[$cid]['i'], 2));
                        elseif ($tc !== '$' && abs($lineas[$cid]['cuota'] - $x['cuota']) >= 0.005) $entDif[] = array('campo' => 'Cuota ' . $nombreP, 'sis' => round($x['cuota'], 4), 'ms' => round($lineas[$cid]['cuota'], 4));
                    }
                    if (!isset($lcalc[$cid])) $lcalc[$cid] = array('cuota' => 0.0, 'u' => 0.0, 'i' => 0.0, 'g' => 0.0, 'x' => 0.0);
                    $lcalc[$cid]['cuota'] = $x['cuota'];
                    if ($tc === '$') $lcalc[$cid]['i'] = $x['i'];
                }
                $entradasPend = isset($entradas['empleados'][$p['NUM']]) && $entDif && count($entDif) === count($cero);   // se decide al calcular
                if (isset($entradas['empleados'][$p['NUM']]) && !$entDif) $entradasOk++;
            }
            // Proyectada: alta nueva sin pago anterior y sin renglón en el TXT: sueldo y séptimo por los días
            if ($virtual && !$lineas && (float) $p['DT'] > 0) foreach (array('1', '2') as $iiS) if (isset($porInterno[$iiS]) && !isset($lcalc[$porInterno[$iiS]])) $lcalc[$porInterno[$iiS]] = array('cuota' => 0.0, 'u' => 0.0, 'i' => 0.0, 'g' => 0.0, 'x' => 0.0);
            // Salario diario del pago (el de hoy en EMPLEADOS puede haber cambiado): sale del sueldo o del séptimo
            $sd = (float) $p['SD'];
            foreach ($lineas as $cid => $l) {
                if (isset($defs[$cid]) && in_array($defs[$cid]['II'], array('1', '2', '3'), true) && $l['u'] > 0) {
                    $x = $l['i'] / $l['u'];
                    // con los decimales que reproducen el importe (Microsip guarda a veces el salario con 3 o 4: 341.412)
                    if (abs($x - (float) $p['SD']) >= 0.006) { $sd = round($x, 4); foreach (array(2, 3) as $dec) if (abs(round(round($x, $dec) * $l['u'], 2) - $l['i']) < 0.005) { $sd = round($x, $dec); break; } }
                    break;
                }
            }
            $lista = array();
            foreach ($lcalc as $cid => $l) {
                if (!isset($defs[$cid])) continue;
                $c = $defs[$cid];
                if (in_array($c['II'], $aparte, true)) continue;
                $lista[] = array('clave' => $c['CL'], 'naturaleza' => $c['NAT'], 'tipoCalc' => $c['TC'], 'idInterno' => $c['II'], 'tipoSat' => (int) $c['SAT'], 'tipoPercep' => $c['TPC'],
                    'exencion' => $c['EX'], 'diasExentos' => (float) $c['SME'], 'expresion' => $c['EXPR'], 'cuota' => $l['cuota'], 'importe' => $l['i'],
                    'unidades' => $l['u'], 'exentoMicrosip' => $l['x'], 'exentoPrevio' => isset($previo[$eid][$cid]) ? $previo[$eid][$cid] : 0, 'orden' => $orden($c), 'cid' => $cid);
            }
            usort($lista, function ($a, $b) { return $a['orden'] - $b['orden'] ?: strcmp($a['clave'], $b['clave']); });
            $r = $motor->calcularPago(array('sd' => $sd, 'sh' => round($sd / $j, 2), 'sbc' => (float) $p['SBC'], 'diasPeriodo' => $dp,
                'diasTrab' => (float) $p['DT'], 'diasVac' => (float) $p['DV'], 'diasIncap' => isset($incap[$eid]) ? min($incap[$eid], max(0, round((float) $nom['DAC'] - (float) $p['DC']))) : 0,
                'horasExt' => $horas($p['HEH'], $p['HE']), 'horasEsp' => $horas($p['HSPH'], $p['HSP'])), $lista);
            // periódicos por fórmula que salieron en 0: Microsip no guarda el renglón (p. ej. Infonavit con cuota 0)
            if ($cero) {
                foreach ($lista as $k => $c) if (isset($cero[$c['cid']]) && abs($r[$c['clave']]['importe']) < 0.005) { unset($entDif[$cero[$c['cid']]]); unset($lista[$k]); }
                $lista = array_values($lista); $entDif = array_values($entDif);
                if ($sistema && isset($entradas['empleados'][$p['NUM']]) && !$entDif && $entradasPend) $entradasOk++;
            }
            $tg = 0; $irr = 0; $hex = 0; $tp = 0; $mens = 0;
            foreach ($lista as $c) {
                if ($c['naturaleza'] !== 'P') continue;
                $x = $r[$c['clave']];
                $tp += $x['importe']; $tg += $x['gravable'];
                if (in_array($c['tipoSat'], array(2, 21), true) && $c['tipoPercep'] !== 'A') $irr += $x['gravable'];   // de tipo A (p. ej. PVA de e22): ordinario, como Microsip
                elseif ($c['tipoPercep'] === 'B') $mens += $x['gravable'];
                if (!in_array($c['tipoSat'], array(5, 19), true)) $hex += $x['importe'] - $x['gravable'];
            }
            // Los de Microsip que van aparte (otros pagos, ajustes) también cuentan en los totales
            foreach ($lineas as $cid => $l) {
                if (!isset($defs[$cid]) || !in_array($defs[$cid]['II'], $aparte, true) || $defs[$cid]['NAT'] !== 'P') continue;
                $tp += $l['i']; $tg += $l['g'];
                if (!in_array((int) $defs[$cid]['SAT'], array(5, 19), true)) $hex += $l['i'] - $l['g'];
                if (in_array((int) $defs[$cid]['SAT'], array(2, 21), true) && $defs[$cid]['TPC'] !== 'A') $irr += $l['g'];
                elseif ($defs[$cid]['TPC'] === 'B') $mens += $l['g'];
            }
            $dc = (float) $p['DC'];
            $calc[$eid] = array('TG' => round($tg, 2), 'IRR' => round($irr, 2), 'HEX' => round($hex, 2), 'TP' => round($tp, 2), 'MENS' => round($mens, 2), 'DT' => (float) $p['DT'], 'DV' => (float) $p['DV'],
                                'bases' => $motor->basesImss($tramos($eid, (float) $p['SBC']), $dc, (float) $p['AUS'], 0));
            $porPago[$eid] = array('p' => $p, 'lista' => $lista, 'r' => $r, 'lineas' => $lineas, 'sd' => $sd, 'entradas' => $virtual ? array() : $entDif,
                                   'excepcion' => $sistema ? (isset($excep[$eid]) ? $excep[$eid] : 'sin excepción en Microsip') : null);
        }

        // ISR e IMSS con el gravable y las bases calculadas (el acumulado del mes sale de las nóminas anteriores de Microsip)
        $isrImss = $this->compararNomina($empresaId, $nominaId, $calc, $virtual);
        $ii = array(); foreach ($isrImss['filas'] as $f) $ii[$f['eid']] = $f;
        // Cálculo anual (art. 97 LISR): compararNomina ya suma el ISR a cargo a isrSistema y da el saldo a favor (concepto A)

        $conceptos = array(); $filas = array(); $ok = 0;
        // concepto de Microsip para cada ID_INTERNO (ISR 8, IMSS 9, saldo a favor A): el de clave menor
        $porII = array();
        foreach ($defs as $cid => $c) if (in_array($c['II'], array('8', '9', 'A'), true) && (!isset($porII[$c['II']]) || strcmp($c['CL'], $defs[$porII[$c['II']]]['CL']) < 0)) $porII[$c['II']] = $cid;
        $suma = function (&$t, $clave, $nombre, $ms, $sis, $origen) {
            if (!isset($t[$clave])) $t[$clave] = array('clave' => $clave, 'nombre' => $nombre, 'n' => 0, 'ok' => 0, 'ms' => 0, 'sis' => 0, 'origen' => array());
            $t[$clave]['n']++; $t[$clave]['ms'] += $ms; $t[$clave]['sis'] += $sis;
            if (abs($ms - $sis) < 0.005) $t[$clave]['ok']++;
            $t[$clave]['origen'][$origen] = 1;
        };
        foreach ($porPago as $eid => $x) {
            $p = $x['p']; $difs = array(); $percep = 0; $reten = 0; $det = array(); $isrLinea = null;
            foreach ($x['lista'] as $c) {
                $l = isset($x['lineas'][$c['cid']]) ? $x['lineas'][$c['cid']] : array('cuota' => 0.0, 'u' => 0.0, 'i' => 0.0, 'g' => 0.0, 'x' => 0.0);
                $v = $x['r'][$c['clave']];
                $nombre = $defs[$c['cid']]['NOMBRE'];
                $suma($conceptos, $c['clave'], $nombre, round($l['i'], 2), $v['importe'], $v['origen']);
                if ($c['naturaleza'] === 'P') {
                    $suma($conceptos, $c['clave'] . '·ex', $nombre . ' (exento)', round($l['x'], 2), $v['exento'], $v['origen']);
                    $percep += $v['importe'];
                } else $reten += $v['importe'];
                if ($detalle && (abs($v['importe']) >= 0.005 || abs($l['i']) >= 0.005))
                    $det[] = array('cid' => $c['cid'], 'clave' => $c['clave'], 'nombre' => $nombre, 'nat' => $c['naturaleza'], 'importe' => $v['importe'],
                                   'gravable' => $c['naturaleza'] === 'P' ? $v['gravable'] : 0.0, 'exento' => $c['naturaleza'] === 'P' ? $v['exento'] : 0.0,
                                   'unidades' => $v['unidades'], 'origen' => $v['origen'], 'ms' => round($l['i'], 2));
                if (abs($l['i'] - $v['importe']) >= 0.005 || ($c['naturaleza'] === 'P' && abs($l['x'] - $v['exento']) >= 0.005)) {
                    $difs[] = array('clave' => $c['clave'], 'nombre' => $nombre, 'ms' => round($l['i'], 2), 'sis' => $v['importe'],
                                    'msEx' => round($l['x'], 2), 'sisEx' => $v['exento'], 'unidades' => $v['unidades'], 'origen' => $v['origen']);
                }
            }
            // Renglones de Microsip que con las entradas del sistema no van (p. ej. un premio que el TXT no trae)
            $usados = array(); foreach ($x['lista'] as $c) $usados[$c['cid']] = 1;
            foreach ($x['lineas'] as $cid => $l) {
                if (isset($usados[$cid]) || !isset($defs[$cid]) || in_array($defs[$cid]['II'], $aparte, true)) continue;
                $c = $defs[$cid]; $ms = round($l['i'], 2);
                $suma($conceptos, $c['CL'], $c['NOMBRE'], $ms, 0.0, 'calculado');
                if (abs($ms) >= 0.005) $difs[] = array('clave' => $c['CL'], 'nombre' => $c['NOMBRE'], 'ms' => $ms, 'sis' => 0.0, 'origen' => 'calculado');
                if ($detalle && abs($ms) >= 0.005) $det[] = array('cid' => $cid, 'clave' => $c['CL'], 'nombre' => $c['NOMBRE'], 'nat' => $c['NAT'], 'importe' => 0.0,
                                   'gravable' => 0.0, 'exento' => 0.0, 'unidades' => 0.0, 'origen' => 'calculado', 'ms' => $ms);
            }
            // ISR, IMSS y los ajustes que se toman de Microsip
            $f = isset($ii[$eid]) ? $ii[$eid] : null;
            $difAnual = $f && $f['anual'] ? $f['saldoFavor'] : null;   // saldo a favor del cálculo anual
            // ISR, IMSS y saldo a favor que el sistema calcula aunque Microsip no traiga el renglón (lo retuvo en 0)
            $lineasAp = $x['lineas']; $hay = array();
            foreach ($lineasAp as $cid => $l) if (isset($defs[$cid])) $hay[$defs[$cid]['II']] = 1;
            if ($f) {
                $faltan = array('8' => $f['isrSistema'], '9' => $f['imssSistema'], 'A' => $difAnual !== null ? max($difAnual, 0.0) : 0.0);
                foreach ($faltan as $iiF => $v) if (!isset($hay[$iiF]) && abs($v) >= 0.005 && isset($porII[$iiF])) $lineasAp[$porII[$iiF]] = array('cuota' => 0.0, 'u' => 0.0, 'i' => 0.0, 'g' => 0.0, 'x' => 0.0);
            }
            foreach ($lineasAp as $cid => $l) {
                if (!isset($defs[$cid]) || !in_array($defs[$cid]['II'], $aparte, true)) continue;
                $c = $defs[$cid]; $ms = round($l['i'], 2);
                if ($c['II'] === '8' && $f) $sis = $isrLinea = $f['isrSistema'];
                elseif ($c['II'] === 'A' && $difAnual !== null) $sis = max($difAnual, 0.0);
                elseif ($c['II'] === '9' && $f) $sis = $f['imssSistema'];
                elseif ($c['II'] === '7') $sis = 0.0;   // subsidio entregado: desde 2024 ya no se paga en efectivo
                else $sis = $ms;
                $origen = in_array($c['II'], array('7', '8', '9'), true) || ($c['II'] === 'A' && $difAnual !== null) ? 'calculado' : 'microsip';
                $suma($conceptos, $c['CL'], $c['NOMBRE'], $ms, $sis, $origen);
                if ($c['NAT'] === 'P') $percep += $sis; else $reten += $sis;
                if ($detalle && (abs($sis) >= 0.005 || abs($ms) >= 0.005)) {
                    // de Microsip tal cual: su gravable/exento; calculado (saldo a favor, subsidio): exento
                    $igual = abs($sis - $ms) < 0.005 && $origen === 'microsip';
                    $det[] = array('cid' => $cid, 'clave' => $c['CL'], 'nombre' => $c['NOMBRE'], 'nat' => $c['NAT'], 'importe' => $sis,
                                   'gravable' => $c['NAT'] === 'P' ? ($igual ? round($l['g'], 2) : 0.0) : 0.0,
                                   'exento' => $c['NAT'] === 'P' ? ($igual ? round($l['x'], 2) : $sis) : 0.0,
                                   'unidades' => round($l['u'], 4), 'origen' => $origen, 'ms' => $ms);
                }
                if (abs($ms - $sis) >= 0.005) $difs[] = array('clave' => $c['CL'], 'nombre' => $c['NOMBRE'], 'ms' => $ms, 'sis' => $sis, 'origen' => $origen);
            }
            $percep = round($percep, 2); $reten = round($reten, 2);
            $netoMs = round((float) $p['TP'] - (float) $p['TR'], 2); $neto = round($percep - $reten, 2);
            $suma($conceptos, '·neto', 'NETO A PAGAR', $netoMs, $neto, 'calculado');
            if (!$difs) $ok++;
            $filas[] = array('numero' => $p['NUM'], 'nombre' => $p['NOMBRE'], 'sd' => $x['sd'], 'sbc' => (float) $p['SBC'], 'diasTrab' => (float) $p['DT'],
                             'diasVac' => (float) $p['DV'], 'faltas' => (float) $p['FD'], 'horasExt' => (float) $p['HE'],
                             'percepMs' => round((float) $p['TP'], 2), 'percepSis' => $percep, 'retenMs' => round((float) $p['TR'], 2), 'retenSis' => $reten,
                             'netoMs' => $netoMs, 'netoSis' => $neto, 'difs' => $difs, 'entradas' => $x['entradas'], 'excepcion' => $x['excepcion']);
            if ($detalle) {
                $k = count($filas) - 1;
                $filas[$k]['eid'] = (int) $eid; $filas[$k]['det'] = $det;
                $filas[$k]['isr'] = $f ? array('gravable' => $f['gravable'], 'irregular' => $f['irregular'], 'isrTarifa' => $f['isrTarifa'], 'subsidio' => $f['subsidio'],
                                             'acumGravable' => $f['acumGravable'], 'acumDias' => $f['acumDias'], 'isr' => $isrLinea !== null ? $isrLinea : $f['isrSistema'],
                                             'mens' => $calc[$eid]['MENS'], 'hex' => $calc[$eid]['HEX'],
                                             'imss' => $f['imssSistema'], 'imssPatron' => $f['imssPatron']) : null;
            }
        }
        foreach ($conceptos as &$c) { $c['ms'] = round($c['ms'], 2); $c['sis'] = round($c['sis'], 2); $c['origen'] = implode(', ', array_keys($c['origen'])); }
        unset($c);
        usort($filas, function ($a, $b) { return count($b['difs']) - count($a['difs']) ?: strcmp($a['numero'], $b['numero']); });
        $resumen = array('empleados' => count($filas), 'ok' => $ok, 'periodo' => $this->fecha($nom['FF']), 'pago' => $fp,
                         'nominasDelMes' => $isrImss['resumen']['nominasDelMes'], 'anioTarifa' => $isrImss['resumen']['anioTarifa'],
                         'avisos' => $isrImss['resumen']['avisos'], 'fuente' => $sistema ? 'sistema' : 'microsip');
        if ($sistema) {
            $resumen['semanaTxt'] = $entradas['semana'] . ' de ' . $entradas['anio'];
            $resumen['entradasOk'] = $entradasOk; $resumen['sinTxt'] = $sinTxt;
            $resumen['txtSinPago'] = array_values(array_diff(array_map('strval', array_keys($entradas['empleados'])), array_keys($conTxt)));
            $resumen['avisos'] = array_merge($entradas['avisos'], $resumen['avisos']);
            if ($resumen['txtSinPago']) $resumen['avisos'][] = count($resumen['txtSinPago']) . ' empleado(s) del TXT sin pago en esta nómina de Microsip: ' . implode(', ', array_slice($resumen['txtSinPago'], 0, 15)) . (count($resumen['txtSinPago']) > 15 ? '…' : '') . '.';
        }
        if ($detalle) $resumen['nomina'] = array('id' => $nominaId, 'tipo' => $nom['TN'], 'fi' => $fi, 'ff' => $ff, 'fp' => $fp);
        if ($virtual) { $resumen['proyectada'] = array('fi' => $fi, 'ff' => $ff, 'fp' => $fp, 'plantilla' => $virtual['plantillaFf'], 'ultimaDelMes' => $nom['U'], 'sinTxt' => $sinTxtNum); $resumen['avisos'] = array_merge($virtual['avisos'], $resumen['avisos']); }
        return array('resumen' => $resumen,
                     'conceptos' => array_values($conceptos), 'filas' => $filas);
    }

    // ---------------- Nómina proyectada (la que Microsip todavía no hace) ----------------
    /**
     * Arma la nómina ordinaria siguiente a la plantilla (por omisión, la última de Microsip) sin PAGOS_NOMINA:
     * periodo, fecha de pago y "última del mes" (la siguiente semana ya cae en otro mes); empleados activos en el
     * periodo con el salario diario, SBC y % de integración vigentes al final del periodo (INCIDENCIAS); días completos
     * o desde el alta / hasta la baja. Las entradas (días, faltas, horas extra, premios, capturados) las pone el TXT
     * del sistema y los periódicos las asignaciones (compararConceptos con $virtual).
     */
    public function nominaVirtual($empresaId, $plantillaId = 0)
    {
        $plantillaId = (int) $plantillaId;
        $t = $this->openquery($empresaId, "SELECT FIRST 1 n.NOMINA_ID AS ID, n.FECHA_INICIAL AS FI, n.FECHA_FINAL AS FF, n.FECHA_PAGO AS FP, n.DIAS_PERIODO AS DP, n.DIAS_A_COT AS DAC " .
                                         "FROM NOMINAS n WHERE " . ($plantillaId ? "n.NOMINA_ID = $plantillaId" : "n.TIPO_NOM = 'N'") . " ORDER BY n.FECHA_FINAL DESC");
        if (!$t) throw new Exception('No encontré la nómina de Microsip que sirve de plantilla.');
        $t = $t[0];
        $dp = (int) round((float) $t['DP'] > 0 ? (float) $t['DP'] : 7);
        $dia = function ($f, $n) { return date('Y-m-d', strtotime($f . ' 12:00 ' . ($n >= 0 ? '+' : '') . $n . ' days')); };
        $tff = $this->fecha($t['FF']);
        $fi = $dia($tff, 1); $ff = $dia($tff, $dp); $fp = $dia($ff, 5);
        $u = substr($dia($ff, $dp), 5, 2) !== substr($ff, 5, 2) ? 1 : 0;
        $nom = array('ID' => 0, 'FI' => $fi, 'FF' => $ff, 'FP' => $fp, 'DP' => $dp, 'DAC' => (float) $t['DAC'], 'TN' => 'N', 'CIA' => 0, 'U' => $u);

        // Empleados activos en el periodo: alta a más tardar al final y (activo hoy o con baja desde el inicio del periodo)
        $bajas = array();
        foreach ($this->openquery($empresaId, "SELECT i.EMPLEADO_ID AS EID, MIN(i.FECHA) AS F FROM INCIDENCIAS i WHERE i.TIPO = 'B' AND i.FECHA >= '$fi' GROUP BY i.EMPLEADO_ID") as $x)
            $bajas[(int) $x['EID']] = $this->fecha($x['F']);
        // Jornada y frecuencia de pago de los empleados de la plantilla: solo entran los de esas frecuencias (semanal)
        $jor = array(); $frec = array();
        foreach ($this->openquery($empresaId, "SELECT p.EMPLEADO_ID AS EID, p.JORNADA AS J, e.FREPAG_ID AS FR FROM PAGOS_NOMINA p JOIN EMPLEADOS e ON e.EMPLEADO_ID = p.EMPLEADO_ID WHERE p.NOMINA_ID = " . (int) $t['ID']) as $x) {
            $jor[(int) $x['EID']] = (float) $x['J']; $frec[(string) $x['FR']] = 1;
        }
        $emp = array();
        foreach ($this->openquery($empresaId, "SELECT e.EMPLEADO_ID AS EID, TRIM(e.NUMERO) AS NUM, TRIM(e.NOMBRE_COMPLETO) AS NOMBRE, e.SALARIO_DIARIO AS SD, e.SALARIO_INTEG AS SBC, " .
                 "e.PCTJE_INTEG AS PI, e.JORNADA AS J, e.FECHA_INGRESO AS FING, e.ESTATUS AS EST, e.FREPAG_ID AS FR FROM EMPLEADOS e WHERE e.FECHA_INGRESO <= '$ff'") as $e) {
            $eid = (int) $e['EID'];
            if ($e['EST'] !== 'A' && !isset($bajas[$eid])) continue;
            if ($frec && !isset($frec[(string) $e['FR']])) continue;
            $emp[$eid] = $e;
        }
        if (!$emp) throw new Exception('No hay empleados activos en el periodo ' . $fi . ' a ' . $ff . '.');
        $eids = implode(',', array_keys($emp));
        // Salario vigente al final del periodo (último movimiento afiliatorio)
        $sal = array();
        foreach ($this->openquery($empresaId, "SELECT i.EMPLEADO_ID AS EID, i.SALARIO_DIARIO AS SD, i.SALARIO_INTEG AS SBC, i.PCTJE_INTEG AS PI FROM INCIDENCIAS i " .
                 "WHERE i.TIPO IN ('I', 'R', 'S', 'P') AND i.EMPLEADO_ID IN ($eids) AND i.FECHA <= '$ff' AND i.FECHA > CAST('$ff' AS DATE) - 1500 ORDER BY i.EMPLEADO_ID, i.FECHA, i.INCIDENCIA_ID") as $x)
            $sal[(int) $x['EID']] = $x;
        // Jornada y pago anterior (plantilla)
        $plantillaDet = array();
        foreach ($this->openquery($empresaId, "SELECT p.EMPLEADO_ID AS EID, d.CONCEPTO_NO_ID AS CID, d.CUOTA, d.IMPORTE AS I FROM PAGOS_NOMINA_DET d JOIN PAGOS_NOMINA p ON p.PAGO_NOMINA_ID = d.PAGO_NOMINA_ID " .
                 "WHERE p.NOMINA_ID = " . (int) $t['ID']) as $x) $plantillaDet[] = $x;
        $pagos = array(); $altas = 0; $conBaja = 0;
        foreach ($emp as $eid => $e) {
            $ini = max($fi, $this->fecha($e['FING'])); $fin = isset($bajas[$eid]) ? min($ff, $bajas[$eid]) : $ff;
            $dias = max(0, (int) round((strtotime($fin . ' 12:00') - strtotime($ini . ' 12:00')) / 86400) + 1);
            if ($ini > $fi) $altas++;
            if (isset($bajas[$eid]) && $bajas[$eid] <= $ff) $conBaja++;
            $s = isset($sal[$eid]) ? $sal[$eid] : $e;
            $pagos[] = array('PID' => -$eid, 'EID' => $eid, 'NUM' => $e['NUM'], 'NOMBRE' => $e['NOMBRE'], 'SD' => (float) $s['SD'], 'PI' => (float) $s['PI'],
                'J' => isset($jor[$eid]) ? $jor[$eid] : (float) $e['J'], 'SBC' => (float) $s['SBC'], 'DT' => min($dias, $dp), 'DV' => 0, 'DC' => round((float) $t['DAC'] * min($dias, $dp) / $dp, 4),
                'FD' => 0, 'AUS' => 0, 'DI' => 0, 'HE' => 0, 'HEH' => '0', 'HSP' => 0, 'HSPH' => '0', 'TP' => 0, 'TR' => 0,
                'B_EXC' => 0, 'B_SMDF' => 0, 'B_RIE' => 0, 'B_INF' => 0, 'B_DIN' => 0, 'B_RET' => 0, 'B_IVCV' => 0);
        }
        usort($pagos, function ($a, $b) { return strcmp($a['NUM'], $b['NUM']); });
        $avisos = array('Nómina proyectada del ' . $fi . ' al ' . $ff . ' (pago ' . $fp . ($u ? ', última del mes' : '') . '): ' . count($pagos) . ' empleados activos'
                        . ($altas ? ', ' . $altas . ' alta(s) en la semana' : '') . ($conBaja ? ', ' . $conBaja . ' baja(s) en la semana' : '') . '. Plantilla: nómina de Microsip al ' . $tff . '.');
        return array('nom' => $nom, 'pagos' => $pagos, 'eids' => $eids, 'plantilla' => (int) $t['ID'], 'plantillaFf' => $tff, 'plantillaDet' => $plantillaDet, 'avisos' => $avisos);
    }

    // ---------------- Nómina guardada en el sistema (application/sql/nomina_guardada.sql) ----------------
    /** Nómina guardada para esa nómina de Microsip (o null). */
    public function nominaGuardada($empresaId, $nominaMicrosipId)
    {
        return $this->db->query("SELECT * FROM dbo.NomNomina WHERE empresa_id = ? AND nominaMicrosipId = ?", array((int) $empresaId, (int) $nominaMicrosipId))->row_array() ?: null;
    }

    /**
     * Calcula (compararConceptos con detalle) y guarda la nómina en NomNomina/NomPago/NomPagoDet.
     * Si ya estaba guardada y abierta, la reemplaza; cerrada ya no se toca.
     */
    public function guardarNomina($empresaId, $nominaId, $fuente, $usuarioId)
    {
        $empresaId = (int) $empresaId; $nominaId = (int) $nominaId;
        $ya = $this->nominaGuardada($empresaId, $nominaId);
        if ($ya && $ya['estatus'] === 'C') throw new Exception('Esa nómina ya está cerrada; no se puede volver a guardar.');
        $r = $this->compararConceptos($empresaId, $nominaId, $fuente === 'sistema' ? 'sistema' : 'microsip', true);
        $n = $r['resumen']['nomina'];
        $tp = 0; $tr = 0; $tms = 0;
        foreach ($r['filas'] as $x) { $tp += $x['percepSis']; $tr += $x['retenSis']; $tms += $x['netoMs']; }

        $this->db->trans_begin();
        try {
            if ($ya) {
                $id = (int) $ya['id'];
                $this->ejecutar("DELETE d FROM dbo.NomPagoDet d JOIN dbo.NomPago p ON p.id = d.pago_id WHERE p.nomina_id = $id");
                $this->ejecutar("DELETE FROM dbo.NomPago WHERE nomina_id = $id");
                $this->ejecutar("UPDATE dbo.NomNomina SET tipo = ?, fechaInicial = ?, fechaFinal = ?, fechaPago = ?, fuente = ?, empleados = ?, totalPercep = ?, totalReten = ?, " .
                                "totalNeto = ?, netoMicrosip = ?, identicos = ?, anioTarifa = ?, usuario_id = ?, fecha = GETDATE() WHERE id = $id",
                    array($n['tipo'], $n['fi'], $n['ff'], $n['fp'], $r['resumen']['fuente'], count($r['filas']), round($tp, 2), round($tr, 2), round($tp - $tr, 2), round($tms, 2),
                          (int) $r['resumen']['ok'], (int) $r['resumen']['anioTarifa'], (int) $usuarioId));
            } else {
                $this->ejecutar("INSERT INTO dbo.NomNomina (empresa_id, nominaMicrosipId, tipo, fechaInicial, fechaFinal, fechaPago, fuente, estatus, empleados, totalPercep, totalReten, " .
                                "totalNeto, netoMicrosip, identicos, anioTarifa, usuario_id) VALUES (?, ?, ?, ?, ?, ?, ?, 'A', ?, ?, ?, ?, ?, ?, ?, ?)",
                    array($empresaId, $nominaId, $n['tipo'], $n['fi'], $n['ff'], $n['fp'], $r['resumen']['fuente'], count($r['filas']), round($tp, 2), round($tr, 2), round($tp - $tr, 2),
                          round($tms, 2), (int) $r['resumen']['ok'], (int) $r['resumen']['anioTarifa'], (int) $usuarioId));
                $id = (int) $this->db->query("SELECT id FROM dbo.NomNomina WHERE empresa_id = ? AND nominaMicrosipId = ?", array($empresaId, $nominaId))->row()->id;
            }
            // Pagos en bloques (varios renglones por INSERT; valores ya numéricos o escapados)
            $num = function ($v, $d = 2) { return number_format((float) $v, $d, '.', ''); };
            $txt = function ($v) { return $v === null ? 'NULL' : "N'" . str_replace("'", "''", (string) $v) . "'"; };
            $vals = array();
            foreach ($r['filas'] as $x) {
                $i = $x['isr'] ?: array('gravable' => 0, 'irregular' => 0, 'isrTarifa' => 0, 'subsidio' => 0, 'acumGravable' => 0, 'acumDias' => 0, 'isr' => 0, 'imss' => 0, 'imssPatron' => 0, 'mens' => 0, 'hex' => 0);
                $vals[] = '(' . implode(',', array($id, (int) $x['eid'], $txt(mb_substr($x['numero'], 0, 20)), $txt(mb_substr($x['nombre'], 0, 120)), $num($x['sd']), $num($x['sbc']),
                    $num($x['diasTrab']), $num($x['diasVac']), $num($x['faltas']), $num($x['horasExt']), $num($x['percepSis']), $num($x['retenSis']), $num($x['netoSis']),
                    $num($i['gravable']), $num($i['irregular']), $num($i['isrTarifa']), $num($i['subsidio']), $num($i['isr']), $num($i['imss']), $num($i['imssPatron']),
                    $num($i['acumGravable']), $num($i['acumDias']), $num($x['netoMs']), count($x['difs']), $num($i['mens']), $num($i['hex']))) . ')';
            }
            foreach (array_chunk($vals, 500) as $b) {
                $this->ejecutar("INSERT INTO dbo.NomPago (nomina_id, empleadoMs, numero, nombre, sd, sbc, diasTrab, diasVac, faltas, horasExt, percep, reten, neto, gravable, irregular, " .
                                "isrTarifa, subsidio, isr, imss, imssPatron, acumGravable, acumDias, netoMicrosip, difs, mens, hex) VALUES " . implode(',', $b));
            }
            $pid = array();
            foreach ($this->db->query("SELECT id, empleadoMs FROM dbo.NomPago WHERE nomina_id = $id")->result_array() as $p) $pid[(int) $p['empleadoMs']] = (int) $p['id'];
            $vals = array();
            foreach ($r['filas'] as $x) {
                foreach ($x['det'] as $d) {
                    $vals[] = '(' . implode(',', array($pid[(int) $x['eid']], (int) $d['cid'], $txt(mb_substr($d['clave'], 0, 20)), $txt(mb_substr($d['nombre'], 0, 100)),
                        $txt($d['nat'] === 'P' ? 'P' : 'R'), $num($d['importe']), $num($d['gravable']), $num($d['exento']), $num($d['unidades'], 4), $txt($d['origen']), $num($d['ms']))) . ')';
                }
            }
            foreach (array_chunk($vals, 900) as $b) {
                $this->ejecutar("INSERT INTO dbo.NomPagoDet (pago_id, conceptoMs, clave, nombre, naturaleza, importe, gravable, exento, unidades, origen, importeMs) VALUES " . implode(',', $b));
            }
            $this->db->trans_commit();
        } catch (Exception $e) {
            $this->db->trans_rollback();
            throw $e;
        }
        return array('id' => $id, 'empleados' => count($r['filas']), 'renglones' => count($vals), 'identicos' => (int) $r['resumen']['ok'],
                     'neto' => round($tp - $tr, 2), 'netoMicrosip' => round($tms, 2), 'reemplazo' => $ya ? 1 : 0);
    }

    private function ejecutar($sql, array $p = array())
    {
        if (!$this->db->query($sql, $p)) { $e = $this->db->error(); throw new Exception('No se pudo guardar: ' . $e['message']); }
    }

    /** Cierra una nómina guardada: ya no se puede recalcular ni volver a guardar. */
    public function cerrarNomina($id, $usuarioId)
    {
        $this->db->query("UPDATE dbo.NomNomina SET estatus = 'C', usuarioCierre = ?, fechaCierre = GETDATE() WHERE id = ? AND estatus = 'A'", array((int) $usuarioId, (int) $id));
        return $this->db->affected_rows() > 0;
    }

    /** Nóminas guardadas de la empresa, las más recientes primero. */
    public function nominasGuardadas($empresaId)
    {
        return $this->db->query("SELECT TOP 60 n.id, n.nominaMicrosipId, n.tipo, CONVERT(VARCHAR(10), n.fechaInicial, 23) AS fi, CONVERT(VARCHAR(10), n.fechaFinal, 23) AS ff, " .
            "CONVERT(VARCHAR(10), n.fechaPago, 23) AS fp, n.fuente, n.estatus, n.empleados, n.totalPercep, n.totalReten, n.totalNeto, n.netoMicrosip, n.identicos, " .
            "CONVERT(VARCHAR(16), n.fecha, 120) AS fecha, CONVERT(VARCHAR(16), n.fechaCierre, 120) AS fechaCierre, u.usuario, uc.usuario AS usuarioCierre " .
            "FROM dbo.NomNomina n LEFT JOIN dbo.usuarios u ON u.id = n.usuario_id LEFT JOIN dbo.usuarios uc ON uc.id = n.usuarioCierre " .
            "WHERE n.empresa_id = ? ORDER BY n.fechaFinal DESC, n.id DESC", array((int) $empresaId))->result_array();
    }

    /** Listado de una nómina guardada: encabezado, pagos y renglones (para el listado y los recibos). */
    public function listadoNomina($id)
    {
        $n = $this->db->query("SELECT n.*, e.nombre AS empresa FROM dbo.NomNomina n LEFT JOIN dbo.empresas e ON e.id = n.empresa_id WHERE n.id = ?", array((int) $id))->row_array();
        if (!$n) return null;
        $pagos = array();
        foreach ($this->db->query("SELECT * FROM dbo.NomPago WHERE nomina_id = ? ORDER BY numero", array((int) $id))->result_array() as $p) { $p['det'] = array(); $pagos[(int) $p['id']] = $p; }
        foreach ($this->db->query("SELECT d.* FROM dbo.NomPagoDet d JOIN dbo.NomPago p ON p.id = d.pago_id WHERE p.nomina_id = ? ORDER BY d.pago_id, d.naturaleza, d.clave", array((int) $id))->result_array() as $d) {
            $pagos[(int) $d['pago_id']]['det'][] = $d;
        }
        return array('nomina' => $n, 'pagos' => array_values($pagos));
    }
}
