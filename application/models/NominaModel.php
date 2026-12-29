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
    public function compararNomina($empresaId, $nominaId)
    {
        $nominaId = (int) $nominaId;
        $nominas = $this->openquery($empresaId,
            "SELECT n.NOMINA_ID AS ID, n.FECHA_FINAL AS FF, n.ULT_NOMINA_MES AS U, n.DIAS_PERIODO AS DP, n.TIPO_NOM AS TN FROM NOMINAS n " .
            "WHERE n.FECHA_FINAL <= (SELECT x.FECHA_FINAL FROM NOMINAS x WHERE x.NOMINA_ID = $nominaId) " .
            "AND n.FECHA_FINAL > (SELECT x.FECHA_FINAL - 70 FROM NOMINAS x WHERE x.NOMINA_ID = $nominaId) ORDER BY n.FECHA_FINAL");
        if (!$nominas) throw new Exception('No encontré esa nómina en Microsip.');
        // Nóminas del mismo "mes de nómina" que la elegida
        $grupo = array();
        foreach ($nominas as $n) {
            if ((int) $n['ID'] === $nominaId) { $grupo[] = $n; break; }
            $grupo[] = $n;
            if ((int) $n['U'] === 1 && $n['TN'] === 'N') $grupo = array();
        }
        $sel = end($grupo);
        $ids = implode(',', array_map(function ($n) { return (int) $n['ID']; }, $grupo));
        // Nóminas especiales (aguinaldo, etc.): suman al acumulado del mes, sin días
        $diasNom = array(); $especial = array();
        foreach ($grupo as $n) {
            $especial[(int) $n['ID']] = $n['TN'] !== 'N';
            $diasNom[(int) $n['ID']] = $n['TN'] !== 'N' ? 0 : ((float) $n['DP'] > 0 ? (float) $n['DP'] : 7);
        }

        $pagos = $this->openquery($empresaId,
            "SELECT p.NOMINA_ID AS NID, TRIM(e.NUMERO) AS NUM, TRIM(e.NOMBRE_COMPLETO) AS NOMBRE, e.SALARIO_DIARIO AS SD, e.PCTJE_INTEG AS PI, " .
            "p.SALARIO_INTEG AS SBC, p.DIAS_TRAB AS DT, p.DIAS_COT AS DC, p.DIAS_AUS_IMSS AS AUS, p.SBC_EXCED AS B_EXC, p.SBC_SMDF AS B_SMDF, p.SBC_RIESGO AS B_RIE, p.SBC_INFON AS B_INF, p.SBC_DIN AS B_DIN, p.SBC_RETIRO AS B_RET, p.SBC_IV_CV AS B_IVCV, p.TOTAL_PERCEP AS TP, p.TOTAL_PERCEP_GRAV AS TG, " .
            "(SELECT SUM(d.IMPORTE_GRAVABLE) FROM PAGOS_NOMINA_DET d JOIN CONCEPTOS_NO c ON c.CONCEPTO_NO_ID = d.CONCEPTO_NO_ID " .
            " WHERE d.PAGO_NOMINA_ID = p.PAGO_NOMINA_ID AND c.NATURALEZA = 'P' AND c.TIPO_SAT IN (2, 21)) AS IRR, " .   // aguinaldo y prima vacacional (art. 174 RLISR)
            "(SELECT SUM(d.IMPORTE - d.IMPORTE_GRAVABLE) FROM PAGOS_NOMINA_DET d JOIN CONCEPTOS_NO c ON c.CONCEPTO_NO_ID = d.CONCEPTO_NO_ID " .
            " WHERE d.PAGO_NOMINA_ID = p.PAGO_NOMINA_ID AND c.NATURALEZA = 'P' AND c.TIPO_SAT <> 5) AS HEX, " .   // exentos que no cuentan para el tope del salario mínimo (todos menos fondo de ahorro)
            "(SELECT SUM(d.IMPORTE) FROM PAGOS_NOMINA_DET d JOIN CONCEPTOS_NO c ON c.CONCEPTO_NO_ID = d.CONCEPTO_NO_ID WHERE d.PAGO_NOMINA_ID = p.PAGO_NOMINA_ID AND c.ID_INTERNO = '8') AS ISR, " .
            "(SELECT SUM(d.IMPORTE) FROM PAGOS_NOMINA_DET d JOIN CONCEPTOS_NO c ON c.CONCEPTO_NO_ID = d.CONCEPTO_NO_ID WHERE d.PAGO_NOMINA_ID = p.PAGO_NOMINA_ID AND c.ID_INTERNO = '9') AS IMSS " .
            "FROM PAGOS_NOMINA p JOIN EMPLEADOS e ON e.EMPLEADO_ID = p.EMPLEADO_ID WHERE p.NOMINA_ID IN ($ids)");

        $this->load->library('NominaMotor');
        $cfg = $this->configMotor($this->fecha($sel['FF']));
        $motor = new NominaMotor($cfg);
        $sm = $motor->parametro('SALARIO_MINIMO');
        $reg = $this->db->query("SELECT TOP 1 primaRiesgo FROM dbo.NomRegPatronal WHERE empresa_id = ?", array((int) $empresaId))->row_array();
        $prima = $reg ? (float) $reg['primaRiesgo'] : 0;

        // Acumulado del mes por empleado (nóminas anteriores del grupo)
        // En orden de nómina, porque el ISR de lo irregular usa el acumulado ordinario hasta ese momento
        $orden = array(); foreach ($grupo as $i => $n) $orden[(int) $n['ID']] = $i;
        usort($pagos, function ($a, $b) use ($orden) { return $orden[(int) $a['NID']] - $orden[(int) $b['NID']]; });
        $previo = array();
        foreach ($pagos as $p) {
            if ((int) $p['NID'] === $nominaId) continue;
            $k = $p['NUM'];
            if (!isset($previo[$k])) $previo[$k] = array('grav' => 0, 'dias' => 0, 'isr' => 0, 'irrEsp' => 0, 'isrEsp' => 0, 'tp' => 0);
            if ($especial[(int) $p['NID']]) {   // aguinaldo y otras especiales: su ISR se recalcula en el ajuste (art. 174 RLISR)
                $previo[$k]['irrEsp'] += (float) $p['TG'];
                $previo[$k]['isrEsp'] += (float) $p['ISR'];
                continue;
            }
            $irr = (float) $p['IRR'];
            $previo[$k]['grav'] += (float) $p['TG'] - $irr;
            $previo[$k]['tp'] += (float) $p['TP'] - (float) $p['HEX'] - $irr;
            $previo[$k]['dias'] += $diasNom[(int) $p['NID']];
            // Lo retenido por lo irregular no cuenta para el ajuste mensual del ISR ordinario
            $previo[$k]['isr']  += (float) $p['ISR'] - round($motor->isrIrregular($previo[$k]['grav'], $irr, $previo[$k]['dias']), 2);
        }

        $filas = array(); $res = array('empleados' => 0, 'isrOk' => 0, 'imssOk' => 0, 'isrMs' => 0, 'isrSis' => 0, 'imssMs' => 0, 'imssSis' => 0);
        $dias = $diasNom[$nominaId];
        foreach ($pagos as $p) {
            if ((int) $p['NID'] !== $nominaId) continue;
            $k = $p['NUM'];
            $pv = isset($previo[$k]) ? $previo[$k] : array('grav' => 0, 'dias' => 0, 'isr' => 0, 'irrEsp' => 0, 'isrEsp' => 0, 'tp' => 0);
            $irr = (float) $p['IRR'];
            $ord = (float) $p['TG'] - $irr;
            $sd = (float) $p['SD'];
            $isr = $motor->isrAjustado($pv['grav'] + $ord, $pv['dias'] + $dias, $pv['isr'], $irr, $sd, $pv['irrEsp'], $pv['isrEsp'], $pv['tp'] + (float) $p['TP'] - (float) $p['HEX'] - $irr);
            // Salario mínimo sin parte variable: el patrón paga la cuota obrera (art. 36 LSS)
            $salMin = $sm > 0 && $sd <= $sm && (float) $p['SBC'] <= round($sd * (1 + (float) $p['PI'] / 100), 2) + 0.01;
            $bases = array('exc' => $p['B_EXC'], 'smdf' => $p['B_SMDF'], 'rie' => $p['B_RIE'], 'inf' => $p['B_INF'], 'din' => $p['B_DIN'], 'ret' => $p['B_RET'], 'ivcv' => $p['B_IVCV']);
            $imss = $motor->imssPorBases($bases, (float) $p['SBC'], $prima);
            $imssObrero = $salMin ? 0.0 : $imss['obrero'];

            $isrMs = round((float) $p['ISR'], 2); $imssMs = round((float) $p['IMSS'], 2);
            $f = array(
                'numero' => $k, 'nombre' => $p['NOMBRE'], 'sd' => $sd, 'sbc' => (float) $p['SBC'], 'diasTrab' => (float) $p['DT'], 'diasCot' => (float) $p['DC'],
                'percepciones' => (float) $p['TP'], 'gravable' => (float) $p['TG'], 'irregular' => $irr,
                'acumGravable' => round($pv['grav'] + $ord, 2), 'acumDias' => $pv['dias'] + $dias, 'retenidoPrevio' => round($pv['isr'], 2), 'aguinaldoPrevio' => round($pv['irrEsp'], 2), 'isrAguinaldoPrevio' => round($pv['isrEsp'], 2),
                'isrTarifa' => $isr['isr'], 'subsidio' => $isr['subsidio'], 'isrIrregular' => $isr['isrIrregular'],
                'isrSistema' => $isr['retencion'], 'isrMicrosip' => $isrMs, 'isrDif' => round($isr['retencion'] - $isrMs, 2),
                'imssSistema' => $imssObrero, 'imssMicrosip' => $imssMs, 'imssDif' => round($imssObrero - $imssMs, 2),
                'imssPatron' => $imss['patron'], 'salarioMinimo' => $salMin ? 1 : 0,
            );
            $res['empleados']++;
            if (abs($f['isrDif']) < 0.005) $res['isrOk']++;   // exacto al centavo
            if (abs($f['imssDif']) < 0.005) $res['imssOk']++;
            $res['isrMs'] += $isrMs; $res['isrSis'] += $isr['retencion']; $res['imssMs'] += $imssMs; $res['imssSis'] += $imssObrero;
            $filas[] = $f;
        }
        usort($filas, function ($a, $b) { return abs($b['isrDif']) + abs($b['imssDif']) <=> abs($a['isrDif']) + abs($a['imssDif']); });
        foreach (array('isrMs', 'isrSis', 'imssMs', 'imssSis') as $c) $res[$c] = round($res[$c], 2);
        $res['nominasDelMes'] = count($grupo);
        $res['periodo'] = $this->fecha($sel['FF']);
        $res['anioTarifa'] = $cfg['anioTarifa'];
        return array('resumen' => $res, 'filas' => $filas);
    }
}
