<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Nómina > Cálculo de nómina (solo administrador: hook PermisoAcceso::revisarSoloAdmin).
 * Etapa 1: recalcula con el motor propio (libraries/NominaMotor.php) el ISR y el IMSS de una
 * nómina ya hecha en Microsip y muestra las diferencias, hasta que cuadre al centavo.
 */
class NominaCalculo extends CI_Controller {

    public function __construct()
    {
        parent::__construct();
        $this->load->model('NominaModel');
    }

    public function index()
    {
        $data = array('user' => $this->session->userdata['login']['user']);
        $this->load->view('header', $data);
        $this->load->view('NominaCalculoView', $data);
        $this->load->view('footer', $data);
    }

    public function empresas()
    {
        $this->json($this->NominaModel->empresas());
    }

    public function nominas()
    {
        try {
            $this->json(array('exito' => 1, 'nominas' => $this->NominaModel->nominasMicrosip((int) $this->input->post('empresa'))));
        } catch (Exception $e) {
            $this->json(array('exito' => 0, 'mensaje' => $e->getMessage()));
        }
    }

    public function comparar()
    {
        ini_set('max_execution_time', 0);
        $empresa = (int) $this->input->post('empresa');
        $nomina = (int) $this->input->post('nomina');
        if (!$empresa || !$nomina) { $this->json(array('exito' => 0, 'mensaje' => 'Elige empresa y nómina.')); return; }
        try {
            $r = $this->NominaModel->compararNomina($empresa, $nomina);
            $r['exito'] = 1;
            $this->json($r);
        } catch (Exception $e) {
            $this->json(array('exito' => 0, 'mensaje' => $e->getMessage()));
        }
    }

    /** Cálculo completo (todos los conceptos) de una nómina de Microsip, comparado renglón por renglón. */
    public function conceptos()
    {
        ini_set('max_execution_time', 0);
        $empresa = (int) $this->input->post('empresa');
        $nomina = (int) $this->input->post('nomina');
        if (!$empresa || !$nomina) { $this->json(array('exito' => 0, 'mensaje' => 'Elige empresa y nómina.')); return; }
        try {
            $r = $this->NominaModel->compararConceptos($empresa, $nomina, $this->input->post('fuente') === 'sistema' ? 'sistema' : 'microsip');
            $r['exito'] = 1;
            $this->json($r);
        } catch (Exception $e) {
            $this->json(array('exito' => 0, 'mensaje' => $e->getMessage()));
        }
    }

    private function json($d)
    {
        $this->output->set_content_type('application/json')->set_output(json_encode($d));
    }
}
