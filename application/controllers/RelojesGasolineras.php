<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Relojes de las gasolineras (Anviz, los de CrossChex). Se llega a ellos por Tailscale: la PC de cada
 * gasolinera anuncia la IP de su reloj (subnet route). La PC es una laptop: si está apagada el reloj
 * "no contesta" y se intenta otra vez en la siguiente vuelta (tarea RelojSync cada 30 min en EDGAR).
 * La descarga la hace tools/RelojSync/publish/RelojSync.exe (tipo AN, ver RelojAnviz.cs).
 * Permiso: Catálogos > Relojes Gasolineras (MenuOpcion url RelojesGasolineras) o administrador.
 */
class RelojesGasolineras extends CI_Controller {

    const OPCION = 'RelojesGasolineras';
    const SDK = 'AN';

    function __construct() {
        parent::__construct();
        $this->load->database();
        $this->load->model('RelojDispositivoModel');
        $this->load->model('PermisoModel');
    }

    public function index(){
        header('Access-Control-Allow-Origin: *');
        $data = [];
        if (isset($this->session->userdata['login']) && $this->session->userdata['login']['exito']) {
            $data['user'] = $this->session->userdata['login']['user'];
            $this->load->view('header', $data);
            if ($this->puedeVer()) {
                $this->load->view('relojesGasolinerasView', $data);
            } else {
                echo '<div class="page-wrapper"><div class="container-fluid"><div class="alert alert-warning mt-4">'
                   . '<i class="fa fa-lock"></i> No tienes permiso de Relojes Gasolineras.</div></div></div>';
            }
            $this->load->view('footer', $data);
        } else {
            $this->load->view('login');
        }
    }

    /** Relojes Anviz con su última descarga, último error y checadas que trajo. */
    public function listar(){
        header('Access-Control-Allow-Origin: *');
        if (!$this->sesionValida()) return;
        $this->liberarSesion();
        $empresas = $this->PermisoModel->empresasSesion();
        $lista = array();
        foreach ($this->RelojDispositivoModel->listar() as $r) {
            if ($r['sdk'] !== self::SDK || !(int) $r['activo']) continue;
            if ($empresas !== null && !in_array((int) $r['idPlanta'], array_map('intval', $empresas), true)) continue;
            if ($empresas !== null && $r['ultimasChecadas'] !== null) $r['ultimasChecadas'] = count($this->RelojDispositivoModel->bajadas($r['id'], $empresas));
            unset($r['ip'], $r['puerto'], $r['grupoPlantas'], $r['zonaHoraria']);
            $lista[] = $r;
        }
        echo json_encode($lista);
    }

    /** Descarga y procesa un reloj (o todos los de gasolineras si no llega id). */
    public function descargar(){
        header('Access-Control-Allow-Origin: *');
        if (!$this->sesionValida()) return;
        $this->liberarSesion();
        $ids = $this->idsPermitidos();
        $id = $this->input->post('id');
        if (!empty($id)) {
            if (!isset($ids[(int) $id])) { echo json_encode(['exito' => false, 'mensaje' => 'No existe el reloj.']); return; }
            $ids = array((int) $id => $ids[(int) $id]);
        }
        if (!$ids) { echo json_encode(['exito' => false, 'mensaje' => 'No hay relojes de gasolineras.']); return; }

        $exe = FCPATH . 'tools/RelojSync/publish/RelojSync.exe';
        if (!file_exists($exe)) { echo json_encode(['exito' => false, 'mensaje' => 'No está instalado RelojSync.exe.']); return; }
        ini_set('max_execution_time', 0);
        $salidas = array();
        $todoBien = true;
        foreach ($ids as $deviceId) {
            $salida = array();
            $codigo = 0;
            exec(escapeshellarg($exe) . ' sync ' . escapeshellarg($deviceId) . ' 2>&1', $salida, $codigo);
            if ($codigo !== 0) $todoBien = false;
            // Sin la fecha del log (la pantalla ya la muestra)
            foreach ($salida as $l) $salidas[] = preg_replace('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2} /', '', $l);
        }
        echo json_encode(['exito' => $todoBien, 'mensaje' => implode("\n", $salidas)]);
    }

    /** Checadas que trajo la última descarga (solo de las empresas que ve el usuario). */
    public function bajadas(){
        header('Access-Control-Allow-Origin: *');
        if (!$this->sesionValida()) return;
        $this->liberarSesion();
        $id = (int) $this->input->post('id');
        if (!isset($this->idsPermitidos()[$id])) { echo json_encode([]); return; }
        echo json_encode($this->RelojDispositivoModel->bajadas($id, $this->PermisoModel->empresasSesion()));
    }

    /** Empleados que checaron en el reloj un día. */
    public function empleados(){
        header('Access-Control-Allow-Origin: *');
        if (!$this->sesionValida()) return;
        $this->liberarSesion();
        $id = (int) $this->input->post('id');
        $fecha = (string) $this->input->post('fecha');
        if (!isset($this->idsPermitidos()[$id]) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) { echo json_encode([]); return; }
        $filas = $this->RelojDispositivoModel->empleados($id, $fecha);
        $empresas = $this->PermisoModel->empresasSesion();
        if ($empresas !== null) {
            // planta viene como "46 - NOMBRE"; los números que no son empleados (planta vacía) se muestran igual
            $filas = array_values(array_filter($filas, function ($f) use ($empresas) {
                return $f['planta'] === '' || in_array((int) $f['planta'], array_map('intval', $empresas), true);
            }));
        }
        echo json_encode($filas);
    }

    /** id del catálogo => deviceId de los relojes Anviz activos que puede ver el usuario. */
    private function idsPermitidos(){
        $empresas = $this->PermisoModel->empresasSesion();
        $r = array();
        foreach ($this->db->query("SELECT id, CONVERT(VARCHAR(20), deviceId) AS deviceId, idPlanta FROM dbo.RelojDispositivo WHERE sdk = ? AND activo = 1", array(self::SDK))->result_array() as $d) {
            if ($empresas !== null && !in_array((int) $d['idPlanta'], array_map('intval', $empresas), true)) continue;
            $r[(int) $d['id']] = $d['deviceId'];
        }
        return $r;
    }

    private function puedeVer(){
        $u = isset($this->session->userdata['login']['user']) ? $this->session->userdata['login']['user'] : null;
        if (!$u || !isset($u->id)) return false;
        if (isset($u->idPerfil) && (int) $u->idPerfil === 1) return true;
        return $this->PermisoModel->tieneOpcion((int) $u->id, self::OPCION);
    }

    private function sesionValida(){
        if (!isset($this->session->userdata['login']['user'])) {
            echo json_encode(['exito' => false, 'mensaje' => 'Sesión inválida, vuelva a iniciar sesión.']);
            return false;
        }
        if (!$this->puedeVer()) {
            echo json_encode(['exito' => false, 'mensaje' => 'No tienes permiso de Relojes Gasolineras.']);
            return false;
        }
        return true;
    }

    private function liberarSesion(){
        if (session_status() === PHP_SESSION_ACTIVE) @session_write_close();
    }
}
