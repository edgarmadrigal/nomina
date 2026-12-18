<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Nómina > Catálogos de nómina (solo administrador: hook PermisoAcceso::revisarSoloAdmin).
 * Tarifas (ISR, subsidio, cesantía y vejez), parámetros (UMA, salario mínimo, % subsidio),
 * cuotas IMSS, registro patronal, conceptos y datos fiscales de empleados. Se traen de Microsip.
 */
class NominaCatalogos extends CI_Controller {

    public function __construct()
    {
        parent::__construct();
        $this->load->model('NominaModel');
    }

    public function index()
    {
        $data = array('user' => $this->session->userdata['login']['user']);
        $this->load->view('header', $data);
        $this->load->view('NominaCatalogosView', $data);
        $this->load->view('footer', $data);
    }

    public function empresas()
    {
        $this->json($this->NominaModel->empresas());
    }

    /** Todo lo de una empresa y un año de tarifas. */
    public function datos()
    {
        $empresa = (int) $this->input->post('empresa');
        $anios = $this->NominaModel->aniosTarifa();
        $anio = (int) $this->input->post('anio');
        if (!$anio) $anio = $anios ? $anios[0] : (int) date('Y');
        $this->json(array(
            'anios' => $anios, 'anio' => $anio,
            'tarifas' => $this->NominaModel->tarifas($anio),
            'parametros' => $this->NominaModel->parametros(),
            'imss' => $this->NominaModel->cuotasIMSS(),
            'registros' => $empresa ? $this->NominaModel->registrosPatronales($empresa) : array(),
            'conceptos' => $empresa ? $this->NominaModel->conceptos($empresa) : array(),
            'empleados' => $empresa ? $this->NominaModel->empleados($empresa, $this->input->post('todos') !== '1') : array(),
        ));
    }

    public function importar()
    {
        ini_set('max_execution_time', 0);
        $empresa = (int) $this->input->post('empresa');
        if (!$empresa) { $this->json(array('exito' => 0, 'mensaje' => 'Elige una empresa.')); return; }
        try {
            $this->json($this->NominaModel->importar($empresa));
        } catch (Exception $e) {
            $this->json(array('exito' => 0, 'mensaje' => $e->getMessage()));
        }
    }

    /** Alta o cambio de un parámetro (ej. la UMA del año siguiente). */
    public function guardarParametro()
    {
        $clave = strtoupper(trim((string) $this->input->post('clave')));
        $desde = (string) $this->input->post('vigenteDesde');
        $valor = $this->input->post('valor');
        if (!preg_match('/^[A-Z_]{2,30}$/', $clave) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde) || !is_numeric($valor)) {
            $this->json(array('exito' => 0, 'mensaje' => 'Revisa la clave, la fecha y el valor.')); return;
        }
        $this->NominaModel->guardarParametro($clave, $desde, (float) $valor, trim((string) $this->input->post('descripcion')));
        $this->json(array('exito' => 1));
    }

    private function json($d)
    {
        $this->output->set_content_type('application/json')->set_output(json_encode($d));
    }
}
