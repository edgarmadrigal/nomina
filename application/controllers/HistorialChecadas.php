<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Reportes > Historial de checadas (application/sql/checadas_historial.sql).
 * Muestra la copia a prueba de cambios de las checadas: cuándo entró cada una (bajada del reloj,
 * importada o capturada), quién la cambió o la borró y cómo estaba. El administrador puede
 * restaurar una checada borrada.
 */
class HistorialChecadas extends CI_Controller {

    private $acciones = array('A' => 'Alta', 'C' => 'Cambio', 'B' => 'Borrada', 'R' => 'Restaurada');

    public function __construct()
    {
        parent::__construct();
        $this->load->model('PermisoModel');
    }

    public function index()
    {
        $data = array('user' => $this->usuario(), 'esAdmin' => PermisoModel::esAdmin($this->usuario()));
        $this->load->view('header', $data);
        $this->load->view('HistorialChecadasView', $data);
        $this->load->view('footer', $data);
    }

    /** Empresas que el usuario puede ver. */
    public function plantas()
    {
        session_write_close();
        $filas = $this->db->query("SELECT id, nombre FROM dbo.empresas WHERE estatus = 1 ORDER BY nombre")->result_array();
        $filas = $this->PermisoModel->quitarOcultas($filas);
        $u = $this->usuario();
        $filas = $this->PermisoModel->filtrarPlantas($u ? (int) $u->id : 0, $filas);
        // plantas de Torreón anteriores a la unificación (consulta para auditorías)
        if ($this->input->post('historicas')) $filas = array_merge($filas, $this->PermisoModel->historicasUsuario($u ? (int) $u->id : 0));
        $this->json($filas);
    }

    public function consultar()
    {
        session_write_close();
        $planta = (int) $this->input->post('planta');
        $desde = (string) $this->input->post('desde');
        $hasta = (string) $this->input->post('hasta');
        if (!$planta || !$this->PermisoModel->puedeVerEmpresa($planta) || !$this->puedePlanta($planta)) { $this->json(array('exito' => 0, 'mensaje' => 'Elige una empresa válida.')); return; }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta) || $desde > $hasta) { $this->json(array('exito' => 0, 'mensaje' => 'Revisa las fechas.')); return; }
        if ((strtotime($hasta) - strtotime($desde)) / 86400 > 62) { $this->json(array('exito' => 0, 'mensaje' => 'El rango puede ser de hasta 2 meses.')); return; }
        $empleado = trim((string) $this->input->post('empleado'));
        $accion = (string) $this->input->post('accion');
        if (!isset($this->acciones[$accion])) $accion = null;
        $porFecha = $this->input->post('porFecha') === 'M' ? 'M' : 'C';

        $filas = $this->db->query("EXEC dbo.ChecadaHistorialConsulta @idPlanta = ?, @desde = ?, @hasta = ?, @empleado = ?, @accion = ?, @porFecha = ?",
                                  array($planta, $desde, $hasta, $empleado === '' ? null : $empleado, $accion, $porFecha))->result_array();
        $res = array('A' => 0, 'C' => 0, 'B' => 0, 'R' => 0);
        foreach ($filas as $f) if (isset($res[$f['accion']])) $res[$f['accion']]++;
        $this->json(array('exito' => 1, 'filas' => $filas, 'resumen' => $res, 'limite' => count($filas) >= 5000));
    }

    /** Solo el administrador vuelve a poner una checada borrada. */
    public function restaurar()
    {
        if (!PermisoModel::esAdmin($this->usuario())) { $this->json(array('exito' => 0, 'mensaje' => 'Solo el administrador puede restaurar checadas.')); return; }
        $id = (int) $this->input->post('id');
        $h = $this->db->query("SELECT idPlanta FROM dbo.ChecadaHistorial WHERE id = ?", array($id))->row_array();
        if (!$h || !$this->PermisoModel->puedeVerEmpresa((int) $h['idPlanta'])) { $this->json(array('exito' => 0, 'mensaje' => 'No encontré ese movimiento.')); return; }
        $r = $this->db->query("EXEC dbo.ChecadaRestaurar @historialId = ?", array($id));
        $this->json($r ? $r->row_array() : array('exito' => 0, 'mensaje' => 'No se pudo restaurar.'));
    }

    private function puedePlanta($planta)
    {
        $u = $this->usuario();
        $ok = $this->PermisoModel->filtrarPlantas($u ? (int) $u->id : 0, array(array('id' => $planta)));
        return !empty($ok);
    }

    private function usuario()
    {
        $l = $this->session->userdata('login');
        return isset($l['user']) ? $l['user'] : null;
    }

    private function json($d)
    {
        $this->output->set_content_type('application/json')->set_output(json_encode($d));
    }
}
