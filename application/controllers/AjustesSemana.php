<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Ajustes de la semana: lo que nóminas cambiaba a mano en Microsip después de importar el TXT de
 * excepciones (quitar o autorizar horas extra, justificar faltas, devolver o quitar premios, capturar
 * importes como el 063 de producción) se captura aquí ANTES de descargar el TXT. El TXT y el cálculo de
 * nómina con entradas del sistema salen ya ajustados (application/models/AjusteSemanaModel.php).
 * Lo del sistema (asistenciaExportar) no se toca: siempre se ve lo original contra lo ajustado.
 */
class AjustesSemana extends CI_Controller {

    public function index(){
        if (empty($this->session->userdata['login']['exito'])) { $this->load->view('login'); return; }
        $this->load->helper('semana');
        $data = array('user' => $this->session->userdata['login']['user'], 'semanaActual' => semana_de(date('Y-m-d')));
        $this->load->view('header', $data);
        $this->load->view('AjustesSemanaView', $data);
        $this->load->view('footer', $data);
    }

    /** Empresas que el usuario puede ver. */
    public function plantas(){
        if (!$this->puedeVer()) { $this->json(array()); return; }
        $this->load->model('PermisoModel');
        $filas = $this->PermisoModel->empresas();
        $filas = $this->PermisoModel->filtrarPlantas((int) $this->session->userdata['login']['user']->id, $filas);
        $this->json($this->PermisoModel->quitarOcultas($filas));
    }

    /** Renglones del TXT de la semana con lo del sistema, el ajuste guardado y cómo queda. */
    public function datos(){
        if (!$this->puedeVer()) { $this->json(array('exito' => false, 'mensaje' => 'No tienes permiso para esta pantalla.')); return; }
        $planta = (int) $this->input->post('planta'); $anio = (int) $this->input->post('anio'); $semana = (int) $this->input->post('semana');
        if (!$this->puedePlanta($planta)) { $this->json(array('exito' => false, 'mensaje' => 'No tienes permiso para esa empresa.')); return; }
        if ($anio < 2000 || $semana < 1 || $semana > 53) { $this->json(array('exito' => false, 'mensaje' => 'Revisa el año y la semana.')); return; }

        $this->load->model('AjusteSemanaModel');
        $rows = $this->db->query("SELECT * FROM dbo.asistenciaExportar WHERE empresa_id = ? AND Semana = ? ORDER BY Numero", array($planta, $semana))->result_array();
        $emp = array();
        foreach ($this->db->query("SELECT empleado_id, NOMBRE_COMPLETO, NOMBRE_DEPARTAMENTO, NOMBRE_PUESTO FROM dbo.empleados WHERE empresa_id = ? AND ESTATUS = 'A'",
                                  array($planta))->result_array() as $e) $emp[trim($e['empleado_id'])] = $e;
        $aj = $this->AjusteSemanaModel->ajustes($planta, $anio, $semana);
        $claves = $this->AjusteSemanaModel->claves($planta);
        $this->load->helper('semana');
        $lunes = semana_lunes($anio, $semana)->format('Y-m-d');

        $filas = array(); $otroAnio = false;
        foreach ($rows as $r) {
            $num = trim((string) $r['Numero']);
            $a = isset($aj[$num]) ? $aj[$num] : null;
            $res = $a ? $this->AjusteSemanaModel->aplicarRenglon($r, $a, $claves) : $r;
            $filas[] = array(
                'numero' => $num,
                'nombre' => isset($emp[$num]) ? trim($emp[$num]['NOMBRE_COMPLETO']) : '',
                'depto'  => isset($emp[$num]) ? trim($emp[$num]['NOMBRE_DEPARTAMENTO']) : '',
                'sis'    => $this->resumen($r),
                'final'  => $this->resumen($res),
                'ajuste' => $a ? array(
                    'teHoras' => isset($a['teHoras']) ? (float) $a['teHoras'] : null,
                    'diasJustificados' => isset($a['diasJustificados']) ? $a['diasJustificados'] : null,
                    'premioPuntualidad' => $this->flag($a, 'premioPuntualidad'), 'premioAsistencia' => $this->flag($a, 'premioAsistencia'),
                    'descansoTrabajado' => $this->flag($a, 'descansoTrabajado'), 'primaDominical' => $this->flag($a, 'primaDominical'),
                    'diaFestivo' => $this->flag($a, 'diaFestivo'), 'nota' => isset($a['nota']) ? $a['nota'] : '',
                    'conceptos' => $a['conceptos']) : null,
            );
            foreach (AjusteSemanaModel::$dias as $d) {
                if (!empty($r[$d . 'Falta']) && preg_match('#/(\d{4})$#', trim($r[$d . 'Falta']), $m) && abs((int) $m[1] - $anio) > 1) $otroAnio = true;
            }
        }
        $avisos = array();
        if (!$rows) $avisos[] = 'El sistema no tiene generado el TXT de la semana ' . $semana . ' para esta empresa. Procésala primero en el Reporte Asistencia Txt.';
        if ($otroAnio) $avisos[] = 'El TXT guardado de la semana ' . $semana . ' parece de otro año. Vuelve a procesarla en el Reporte Asistencia Txt.';
        $this->json(array('exito' => true, 'filas' => $filas, 'claves' => $claves, 'lunes' => $lunes, 'avisos' => $avisos));
    }

    /** Guarda el ajuste de un empleado (si queda vacío se borra). */
    public function guardar(){
        if (!$this->puedeVer()) { $this->json(array('exito' => false, 'mensaje' => 'No tienes permiso para esta pantalla.')); return; }
        $planta = (int) $this->input->post('planta'); $anio = (int) $this->input->post('anio'); $semana = (int) $this->input->post('semana');
        $empleado = trim((string) $this->input->post('empleado'));
        if (!$this->puedePlanta($planta) || $empleado === '' || $anio < 2000 || $semana < 1) { $this->json(array('exito' => false, 'mensaje' => 'Datos incompletos.')); return; }

        $this->load->model('AjusteSemanaModel');
        $d = array();
        $te = trim((string) $this->input->post('teHoras'));
        if ($te !== '') {
            if (preg_match('/^(\d{1,2}):([0-5]\d)$/', $te, $m)) $te = (int) $m[1] + (int) $m[2] / 60;
            elseif (!is_numeric($te) || (float) $te < 0 || (float) $te > 99) { $this->json(array('exito' => false, 'mensaje' => 'Horas extra: escribe horas (2.5) o h:mm (2:30).')); return; }
            $d['teHoras'] = round((float) $te, 2);
        }
        $just = preg_replace('/[^01]/', '', (string) $this->input->post('diasJustificados'));
        if (strlen($just) === 7 && strpos($just, '1') !== false) $d['diasJustificados'] = $just;
        foreach (array_keys(AjusteSemanaModel::$flags) as $f) {
            $v = (string) $this->input->post($f);
            if ($v === '1' || $v === '0') $d[$f] = (int) $v;
        }
        $nota = trim((string) $this->input->post('nota'));
        if ($nota !== '') $d['nota'] = mb_substr($nota, 0, 300);
        $conceptos = array();
        $lista = $this->input->post('conceptos');
        if (is_array($lista)) foreach ($lista as $c) {
            $clave = isset($c['clave']) ? strtoupper(trim((string) $c['clave'])) : '';
            $imp = isset($c['importe']) ? str_replace(',', '', trim((string) $c['importe'])) : '';
            if ($clave === '' && $imp === '') continue;
            if (!preg_match('/^[A-Z0-9]{1,10}$/', $clave) || !is_numeric($imp)) { $this->json(array('exito' => false, 'mensaje' => 'Revisa los conceptos: clave de Microsip (p. ej. 063) e importe.')); return; }
            $conceptos[$clave] = (float) $imp;
        }
        $ok = $this->AjusteSemanaModel->guardar($planta, $anio, $semana, $empleado, $d, $conceptos, (int) $this->session->userdata['login']['user']->id);
        $this->json(array('exito' => (bool) $ok, 'mensaje' => $ok ? 'Guardado.' : 'No se pudo guardar.'));
    }

    // ------------------------------------------------------------------

    /** Lo que lleva un renglón del TXT, en forma legible. */
    private function resumen(array $r){
        $p = explode(',', preg_replace('/^\|1\|/', '', (string) $r['PrimerRenglon']));
        $te = isset($p[3]) ? str_pad(preg_replace('/\D/', '', $p[3]), 4, '0', STR_PAD_LEFT) : '0000';
        $fechas = array();
        foreach (AjusteSemanaModel::$dias as $d) $fechas[] = empty($r[$d . 'Falta']) ? 0 : 1;
        $out = array(
            'dias' => isset($p[1]) ? (float) $p[1] : 0,
            'faltas' => round(AjusteSemanaModel::aMinutos(isset($p[2]) ? $p[2] : '0') / AjusteSemanaModel::JORNADA_MIN, 2),
            'faltasTxt' => isset($p[2]) ? $p[2] : '',
            'te' => (int) substr($te, 0, 2) + (int) substr($te, 2, 2) / 60, 'teTxt' => (int) substr($te, 0, 2) . ':' . substr($te, 2, 2),
            'diasTE' => isset($p[4]) ? (int) $p[4] : 0, 'vac' => isset($p[7]) ? (float) $p[7] : 0,
            'fechasFalta' => $fechas, 'otros' => isset($r['Otros']) ? $r['Otros'] : '',
        );
        foreach (AjusteSemanaModel::$flags as $campo => $f) $out[$campo] = empty($r[$f[0]]) ? 0 : 1;
        return $out;
    }

    private function flag(array $a, $campo){
        return isset($a[$campo]) && $a[$campo] !== null && $a[$campo] !== '' ? (int) $a[$campo] : null;
    }

    private function puedePlanta($planta){
        if (!$planta) return false;
        $this->load->model('PermisoModel');
        if (!$this->PermisoModel->puedeVerEmpresa($planta)) return false;
        $p = $this->PermisoModel->permisosUsuario((int) $this->session->userdata['login']['user']->id);
        return empty($p['empresas']) || in_array((int) $planta, $p['empresas'], true);
    }

    private function puedeVer(){
        if (!isset($this->session->userdata['login']['user'])) return false;
        $u = $this->session->userdata['login']['user'];
        if (isset($u->idPerfil) && $u->idPerfil == 1) return true;
        $r = $this->db->query("SELECT COUNT(*) AS n FROM dbo.UsuarioPermiso p JOIN dbo.MenuOpcion o ON o.id = p.idOpcion
                               WHERE p.idUsuario = ? AND o.activo = 1 AND LOWER(o.url) = 'ajustessemana'",
                              array((int) $u->id))->row_array();
        return $r && (int) $r['n'] > 0;
    }

    private function json($datos){
        $this->output->set_content_type('application/json')->set_output(json_encode($datos, JSON_UNESCAPED_UNICODE));
    }
}
