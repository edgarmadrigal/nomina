<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Nómina con el entorno de Microsip Nómina (solo administrador: hook PermisoAcceso::revisarSoloAdmin).
 * Barra vertical Nóminas / Movimientos / Catálogos, carpetas con su vista, menús Reportes y Herramientas.
 * Carpetas en models/NominaEntornoModel.php (por ahora leen el Microsip de la empresa).
 */
class NominaEntorno extends CI_Controller {

    public function __construct()
    {
        parent::__construct();
        $this->load->model('NominaEntornoModel');
    }

    public function index()
    {
        $data = array('user' => $this->session->userdata['login']['user'], 'carpetas' => array());
        foreach (NominaEntornoModel::carpetas() as $k => $c)
            $data['carpetas'][$k] = array('grupo' => $c['grupo'], 'titulo' => $c['titulo'], 'icono' => $c['icono'], 'color' => $c['color'],
                'periodo' => $c['periodo'], 'filtroEstatus' => !empty($c['filtroEstatus']), 'columnas' => $c['columnas']);
        $this->load->model('NominaModel');
        $data['empresas'] = $this->NominaModel->empresas();
        $this->load->view('header', $data);
        $this->load->view('NominaEntornoView', $data);
        $this->load->view('footer', $data);
    }

    public function carpeta()
    {
        if (function_exists('session_write_close')) session_write_close();
        $empresa = (int) $this->input->post('empresa');
        $clave = (string) $this->input->post('carpeta');
        $desde = $this->fecha($this->input->post('desde')) ?: date('Y-m-01', strtotime('-2 months'));
        $hasta = $this->fecha($this->input->post('hasta')) ?: date('Y-m-d');
        if ($desde > $hasta) list($desde, $hasta) = array($hasta, $desde);
        $estatus = in_array($this->input->post('estatus'), array('A', 'B', 'T'), true) ? $this->input->post('estatus') : 'A';
        if (!$empresa) { $this->json(array('exito' => false, 'mensaje' => 'Elige una empresa.')); return; }
        try {
            $r = $this->NominaEntornoModel->carpeta($empresa, $clave, $desde, $hasta, $estatus);
            $this->json(array('exito' => true, 'filas' => $r['filas'], 'mas' => $r['mas'], 'desde' => $desde, 'hasta' => $hasta,
                'maximo' => NominaEntornoModel::MAX_FILAS));
        } catch (Exception $e) {
            $this->json(array('exito' => false, 'mensaje' => $e->getMessage()));
        }
    }

    private function fecha($v)
    {
        $v = trim((string) $v);
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
    }

    private function json($d)
    {
        $this->output->set_content_type('application/json')->set_output(json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }
}
