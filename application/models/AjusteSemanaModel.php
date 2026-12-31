<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Ajustes de la semana (application/sql/ajustes_semana.sql): lo que nóminas cambiaba a mano en Microsip
 * después de importar el TXT de excepciones se captura en el sistema y se aplica AL LEER los renglones
 * de asistenciaExportar (no se modifican). Lo usan la descarga del TXT (ReporteAsistenciatxtModel) y el
 * cálculo de nómina con entradas del sistema (NominaModel::entradasSistema), así los dos ven lo mismo.
 *
 * Renglón |1|: Numero, días, faltas DDHMM (días de 8 h + horas + minutos), TE HHMM, días con TE, 0000, 00,
 * vacaciones, tipo de movimiento.
 */
class AjusteSemanaModel extends CI_Model {

    public static $dias = array('Lunes', 'Martes', 'Miercoles', 'Jueves', 'Viernes', 'Sabado', 'Domingo');
    /** campo del ajuste => [columna de asistenciaExportar, concepto de dbo.fnTxtClave, clave por omisión] */
    public static $flags = array(
        'premioPuntualidad' => array('PremioporPuntualidad', 'PUNTUALIDAD', '061'),
        'premioAsistencia'  => array('PremioporAsistencia', 'ASISTENCIA', '062'),
        'descansoTrabajado' => array('DescansoTrabajado', 'DESCANSO_TRABAJADO', '078'),
        'primaDominical'    => array('PrimaDominical', 'PRIMA_DOMINICAL', '113'),
        'diaFestivo'        => array('DiaFestivo', 'DIA_FESTIVO', '073'),
    );
    const JORNADA_MIN = 480;   // las faltas del TXT van en días de 8 horas

    /** Ajustes guardados de la semana: [empleado_id] => fila (con 'conceptos' => [clave => importe]) */
    public function ajustes($empresaId, $anio, $semana)
    {
        $out = array();
        foreach ($this->db->query("SELECT * FROM dbo.AjusteSemana WHERE empresa_id = ? AND anio = ? AND NoSemana = ?",
                                  array((int) $empresaId, (int) $anio, (int) $semana))->result_array() as $r) {
            $r['conceptos'] = array();
            $out[trim($r['empleado_id'])] = $r;
        }
        foreach ($this->db->query("SELECT empleado_id, clave, importe FROM dbo.AjusteSemanaConcepto WHERE empresa_id = ? AND anio = ? AND NoSemana = ?",
                                  array((int) $empresaId, (int) $anio, (int) $semana))->result_array() as $c) {
            $e = trim($c['empleado_id']);
            if (!isset($out[$e])) $out[$e] = array('empleado_id' => $e, 'conceptos' => array());
            $out[$e]['conceptos'][trim($c['clave'])] = (float) $c['importe'];
        }
        return $out;
    }

    /** Claves de Microsip de premios y demás para la empresa (las mismas que usa el TXT). */
    public function claves($empresaId)
    {
        $out = array();
        foreach (self::$flags as $campo => $f) {
            $r = $this->db->query("SELECT dbo.fnTxtClave(?, ?) AS c", array($f[1], (int) $empresaId))->row_array();
            $out[$campo] = $r && $r['c'] !== null && trim($r['c']) !== '' ? trim($r['c']) : $f[2];
        }
        return $out;
    }

    public static function aMinutos($ddhmm)
    {
        $d = str_pad(preg_replace('/\D/', '', (string) $ddhmm), 5, '0', STR_PAD_LEFT);
        return (int) substr($d, 0, 2) * self::JORNADA_MIN + (int) substr($d, 2, 1) * 60 + (int) substr($d, 3, 2);
    }

    public static function aDDHMM($min)
    {
        $min = max(0, (int) round($min));
        $d = intdiv($min, self::JORNADA_MIN); $r = $min % self::JORNADA_MIN;
        return sprintf('%02d%d%02d', $d, intdiv($r, 60), $r % 60);
    }

    /**
     * Aplica los ajustes a los renglones de asistenciaExportar de una empresa/semana.
     * Cada renglón conserva lo del sistema en 'original' y trae 'ajustado' => true si cambió algo.
     * Los importes capturados van en la columna nueva 'Otros' (renglones |1.1|clave,importe).
     */
    public function aplicar(array $rows, $empresaId, $anio, $semana)
    {
        $aj = $this->ajustes($empresaId, $anio, $semana);
        if (!$aj) return $rows;
        $claves = $this->claves($empresaId);
        foreach ($rows as &$r) {
            $num = isset($r['Numero']) ? trim((string) $r['Numero']) : '';
            if ($num === '' && preg_match('/^\|1\|\s*([^,]+),/', (string) $r['PrimerRenglon'], $mm)) $num = trim($mm[1]);
            if (!isset($aj[$num])) continue;
            $a = $aj[$num];
            $r = $this->aplicarRenglon($r, $a, $claves);
        }
        unset($r);
        return $rows;
    }

    public function aplicarRenglon(array $r, array $a, array $claves)
    {
        $orig = $r;
        $p = explode(',', preg_replace('/^\|1\|/', '', (string) $r['PrimerRenglon']));
        if (count($p) < 5) return $r;
        // Faltas: los días justificados quitan su renglón de fecha y la parte proporcional del DDHMM
        if (!empty($a['diasJustificados'])) {
            $conFecha = 0; $just = 0;
            foreach (self::$dias as $i => $d) {
                if (empty($r[$d . 'Falta'])) continue;
                $conFecha++;
                if (substr($a['diasJustificados'], $i, 1) === '1') { $just++; $r[$d . 'Falta'] = null; }
            }
            if ($just > 0) $p[2] = self::aDDHMM(self::aMinutos($p[2]) * ($conFecha - $just) / $conFecha);
        }
        // Horas extra
        if (isset($a['teHoras']) && $a['teHoras'] !== null && $a['teHoras'] !== '') {
            $m = (int) round((float) $a['teHoras'] * 60);
            $p[3] = sprintf('%02d%02d', intdiv($m, 60), $m % 60);
            if ($m <= 0) $p[4] = '00';
            elseif ((int) $p[4] <= 0) $p[4] = '01';
        }
        $r['PrimerRenglon'] = '|1|' . implode(',', $p);
        // Premios, descanso trabajado, prima dominical y festivo: sí / no
        foreach (self::$flags as $campo => $f) {
            if (!isset($a[$campo]) || $a[$campo] === null || $a[$campo] === '') continue;
            $col = $f[0];
            if ((int) $a[$campo] === 0) $r[$col] = null;
            elseif (empty($r[$col])) $r[$col] = '|1.1|' . $claves[$campo] . ',1';
        }
        // Importes capturados (p. ej. 063 producción)
        $otros = array();
        foreach (isset($a['conceptos']) ? $a['conceptos'] : array() as $clave => $imp) {
            if (abs((float) $imp) < 0.005) continue;
            $otros[] = '|1.1|' . $clave . ',' . number_format((float) $imp, 2, '.', '');
        }
        $r['Otros'] = $otros ? implode("\r\n", $otros) : null;
        $cambio = false;
        foreach ($r as $k => $v) if ($k !== 'Otros' && array_key_exists($k, $orig) && (string) $orig[$k] !== (string) $v) $cambio = true;
        $r['ajustado'] = $cambio || $otros;
        $r['original'] = $orig;
        return $r;
    }

    /** Guarda (upsert) el ajuste de un empleado; si todo queda vacío lo borra. */
    public function guardar($empresaId, $anio, $semana, $empleado, array $d, array $conceptos, $usuarioId)
    {
        $k = array((int) $empresaId, (int) $anio, (int) $semana, (string) $empleado);
        $campos = array('teHoras', 'diasJustificados', 'premioPuntualidad', 'premioAsistencia', 'descansoTrabajado', 'primaDominical', 'diaFestivo', 'nota');
        $vacio = true;
        foreach ($campos as $c) if (isset($d[$c]) && $d[$c] !== null && $d[$c] !== '' && !($c === 'diasJustificados' && strpos($d[$c], '1') === false)) $vacio = false;
        $this->db->trans_start();
        $this->db->query("DELETE FROM dbo.AjusteSemana WHERE empresa_id = ? AND anio = ? AND NoSemana = ? AND empleado_id = ?", $k);
        if (!$vacio) {
            $vals = array();
            foreach ($campos as $c) $vals[] = isset($d[$c]) && $d[$c] !== '' ? $d[$c] : null;
            if ($vals[1] !== null && strpos($vals[1], '1') === false) $vals[1] = null;
            $this->db->query("INSERT INTO dbo.AjusteSemana (empresa_id, anio, NoSemana, empleado_id, teHoras, diasJustificados, premioPuntualidad,
                              premioAsistencia, descansoTrabajado, primaDominical, diaFestivo, nota, usuario_id, fecha)
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, GETDATE())", array_merge($k, $vals, array((int) $usuarioId)));
        }
        $this->db->query("DELETE FROM dbo.AjusteSemanaConcepto WHERE empresa_id = ? AND anio = ? AND NoSemana = ? AND empleado_id = ?", $k);
        foreach ($conceptos as $clave => $imp) {
            if (abs((float) $imp) < 0.005) continue;
            $this->db->query("INSERT INTO dbo.AjusteSemanaConcepto (empresa_id, anio, NoSemana, empleado_id, clave, importe, usuario_id, fecha)
                              VALUES (?, ?, ?, ?, ?, ?, ?, GETDATE())", array_merge($k, array((string) $clave, round((float) $imp, 2), (int) $usuarioId)));
        }
        $this->db->trans_complete();
        return $this->db->trans_status();
    }
}
