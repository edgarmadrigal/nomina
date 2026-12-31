<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Nómina > Cálculo de nómina (solo administrador: hook PermisoAcceso::revisarSoloAdmin).
 * Etapa 1: recalcula con el motor propio (libraries/NominaMotor.php) el ISR y el IMSS de una
 * nómina ya hecha en Microsip y muestra las diferencias, hasta que cuadre al centavo.
 * Etapa 3: guarda la nómina calculada (NomNomina/NomPago/NomPagoDet), la cierra y saca listado y recibos.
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

    /** Nómina proyectada: la semana siguiente a la última de Microsip, solo con lo que hay en el sistema (TXT, ajustes, asignaciones). */
    public function proyectada()
    {
        ini_set('max_execution_time', 0);
        $empresa = (int) $this->input->post('empresa');
        if (!$empresa) { $this->json(array('exito' => 0, 'mensaje' => 'Elige la empresa.')); return; }
        try {
            $v = $this->NominaModel->nominaVirtual($empresa);
            $r = $this->NominaModel->compararConceptos($empresa, 0, 'sistema', true, $v);
            $filas = array();
            foreach ($r['filas'] as $f) {
                $c = array(); foreach ($f['det'] as $d) if (abs($d['importe']) >= 0.005) $c[] = array('clave' => $d['clave'], 'nombre' => $d['nombre'], 'nat' => $d['nat'], 'importe' => $d['importe']);
                $filas[] = array('numero' => $f['numero'], 'nombre' => $f['nombre'], 'sd' => $f['sd'], 'diasTrab' => $f['diasTrab'], 'diasVac' => $f['diasVac'], 'faltas' => $f['faltas'],
                                  'horasExt' => $f['horasExt'], 'percep' => $f['percepSis'], 'reten' => $f['retenSis'], 'neto' => $f['netoSis'], 'conceptos' => $c);
            }
            usort($filas, function ($a, $b) { return strcmp($a['numero'], $b['numero']); });
            $con = array(); foreach ($r['conceptos'] as $c) if (abs($c['sis']) >= 0.005 && strpos($c['clave'], '·') === false) $con[] = array('clave' => $c['clave'], 'nombre' => $c['nombre'], 'importe' => $c['sis'], 'origen' => $c['origen']);
            $this->json(array('exito' => 1, 'resumen' => $r['resumen'], 'conceptos' => $con, 'filas' => $filas));
        } catch (Exception $e) {
            $this->json(array('exito' => 0, 'mensaje' => $e->getMessage()));
        }
    }

    /** Calcula y guarda la nómina en el sistema (reemplaza la guardada si sigue abierta). */
    public function guardar()
    {
        ini_set('max_execution_time', 0);
        $empresa = (int) $this->input->post('empresa');
        $nomina = (int) $this->input->post('nomina');
        if (!$empresa || !$nomina) { $this->json(array('exito' => 0, 'mensaje' => 'Elige empresa y nómina.')); return; }
        try {
            $r = $this->NominaModel->guardarNomina($empresa, $nomina, $this->input->post('fuente') === 'sistema' ? 'sistema' : 'microsip', $this->usuarioId());
            $r['exito'] = 1;
            $this->json($r);
        } catch (Exception $e) {
            $this->json(array('exito' => 0, 'mensaje' => $e->getMessage()));
        }
    }

    /** Cierra una nómina guardada (ya no se puede volver a guardar). */
    public function cerrar()
    {
        $ok = $this->NominaModel->cerrarNomina((int) $this->input->post('id'), $this->usuarioId());
        $this->json(array('exito' => $ok ? 1 : 0, 'mensaje' => $ok ? '' : 'No se pudo cerrar (¿ya estaba cerrada?).'));
    }

    /** Nóminas guardadas de la empresa. */
    public function guardadas()
    {
        $this->json(array('exito' => 1, 'nominas' => $this->NominaModel->nominasGuardadas((int) $this->input->post('empresa'))));
    }

    /** Listado y recibos de una nómina guardada, para imprimir (NominaCalculo/imprimir/ID). */
    public function imprimir($id = 0)
    {
        $d = $this->NominaModel->listadoNomina((int) $id);
        if (!$d) show_404();
        $this->load->view('NominaListadoView', $d);
    }

    private function usuarioId()
    {
        $u = isset($this->session->userdata['login']['user']) ? $this->session->userdata['login']['user'] : null;
        return $u && isset($u->id) ? (int) $u->id : 0;
    }

    private function json($d)
    {
        $this->output->set_content_type('application/json')->set_output(json_encode($d));
    }
}
