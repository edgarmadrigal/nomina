<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Catálogo de Días Festivos.
 * AJUSTE 2026-12-23: festivos por empresa. Un festivo sin empresa aplica a TODAS (los oficiales) y
 * solo el administrador (idPerfil = 1) puede agregarlo, cambiarlo o borrarlo; los demás usuarios
 * agregan festivos de una o varias empresas de las que pueden ver, sin afectar a las demás.
 */
class controllerDiasFestivos extends CI_Controller {

    function __construct() {
        parent::__construct();
        $this->load->database();
        $this->load->model('DiasFestivosModel');
        $this->load->model('PermisoModel');
    }

    private function usuario(){
        return isset($this->session->userdata['login']['user']) ? $this->session->userdata['login']['user'] : null;
    }

    private function esAdmin(){
        return PermisoModel::esAdmin($this->usuario());
    }

    /** Empresas que puede elegir el usuario en sesión (activas, sin las restringidas que no ve). */
    private function empresasPermitidas(){
        $lista = $this->PermisoModel->quitarOcultas($this->PermisoModel->empresas());
        $u = $this->usuario();
        if ($u && isset($u->id)) $lista = $this->PermisoModel->agregarEventuales((int) $u->id, $lista);
        $permitidas = $this->PermisoModel->empresasSesion();   // null = todas
        if (is_array($permitidas)) {
            $ok = array_flip($permitidas);
            $lista = array_values(array_filter($lista, function ($e) use ($ok) { return isset($ok[(int) $e['id']]); }));
        }
        return $lista;
    }

    private function puedeEmpresa($empresa){
        foreach ($this->empresasPermitidas() as $e) if ((int) $e['id'] === (int) $empresa) return true;
        return false;
    }

    private function json($exito, $mensaje){
        echo json_encode(['exito' => $exito, 'mensaje' => $mensaje]);
    }

    public function index(){
        header('Access-Control-Allow-Origin: *');
        $data = [];
        if (isset($this->session->userdata['login'])) {
            $data['user'] = $this->session->userdata['login']['user'];

            if ($this->session->userdata['login']['exito']) {
                $data['empresasFestivo'] = $this->empresasPermitidas();
                $data['esAdminFestivo'] = $this->esAdmin();
                $data['festivosPorEmpresa'] = $this->DiasFestivosModel->porEmpresa();
                $this->load->view('header', $data);
                $this->load->view('diasFestivosView', $data);
                $this->load->view('footer', $data);
            } else {
                $this->load->view('login');
            }
        } else {
            $this->load->view('login');
        }
    }

    public function listar(){
        header('Access-Control-Allow-Origin: *');
        $anio = $this->input->post('anio');
        $empresa = $this->input->post('empresa');
        $data = $this->DiasFestivosModel->listar($anio, $empresa);
        // Los de empresas que el usuario no puede ver no se muestran
        $ok = array();
        foreach ($this->empresasPermitidas() as $e) $ok[(int) $e['id']] = true;
        $data = array_values(array_filter($data, function ($f) use ($ok) {
            return $f['empresa_id'] === null || $f['empresa_id'] === '' || isset($ok[(int) $f['empresa_id']]);
        }));
        echo json_encode($data);
    }

    /**
     * empresas[] = ids de las empresas; vacío o '0' = todas las empresas (solo administrador).
     * Se guarda un renglón por empresa.
     */
    public function guardar(){
        header('Access-Control-Allow-Origin: *');
        $fecha = $this->input->post('fecha');
        $descripcion = trim((string) $this->input->post('descripcion'));
        $empresas = $this->input->post('empresas');
        $empresas = is_array($empresas) ? array_values(array_unique(array_filter(array_map('intval', $empresas)))) : array();

        if (empty($fecha) || $descripcion === '') {
            $this->json(false, 'Fecha y descripción son obligatorias.');
            return;
        }

        if ($this->DiasFestivosModel->porEmpresa()) {
            if (!$empresas) {
                if (!$this->esAdmin()) {
                    $this->json(false, 'Elige la empresa del festivo. Solo el administrador agrega festivos para todas las empresas.');
                    return;
                }
                $empresas = array(null);
            }
            foreach ($empresas as $emp) {
                if ($emp !== null && !$this->puedeEmpresa($emp)) {
                    $this->json(false, 'No tienes permiso para esa empresa.');
                    return;
                }
                $choque = $this->DiasFestivosModel->choqueFecha($fecha, $emp);
                if ($choque !== '') {
                    $nombre = $emp === null ? '' : $this->nombreEmpresa($emp) . ': ';
                    $this->json(false, $nombre . $choque);
                    return;
                }
            }
            foreach ($empresas as $emp) $this->DiasFestivosModel->agregar($fecha, $descripcion, $emp);
            $this->json(true, count($empresas) > 1 ? 'Día festivo agregado a ' . count($empresas) . ' empresas.' : 'Día festivo agregado correctamente.');
            return;
        }

        // Base todavía sin la columna empresa_id
        if (!$this->esAdmin()) {
            $this->json(false, 'Solo el administrador puede agregar días festivos.');
            return;
        }
        if ($this->DiasFestivosModel->existeFecha($fecha)) {
            $this->json(false, 'Ya existe un festivo registrado en esa fecha.');
            return;
        }
        $this->DiasFestivosModel->agregar($fecha, $descripcion);
        $this->json(true, 'Día festivo agregado correctamente.');
    }

    private function nombreEmpresa($id){
        foreach ($this->empresasPermitidas() as $e) if ((int) $e['id'] === (int) $id) return $e['nombre'];
        return 'Empresa ' . (int) $id;
    }

    /** El usuario puede cambiar/borrar ese festivo: los de todas las empresas solo el administrador. */
    private function puedeFestivo($festivo){
        if (!$festivo) return false;
        if ($festivo['empresa_id'] === null || $festivo['empresa_id'] === '') return $this->esAdmin();
        return $this->puedeEmpresa($festivo['empresa_id']);
    }

    public function actualizar(){
        header('Access-Control-Allow-Origin: *');
        $id = $this->input->post('id');
        $fecha = $this->input->post('fecha');
        $descripcion = trim((string) $this->input->post('descripcion'));
        $empresa = (int) $this->input->post('empresa');
        $empresa = $empresa > 0 ? $empresa : null;

        if (empty($id) || empty($fecha) || $descripcion === '') {
            $this->json(false, 'Faltan datos.');
            return;
        }
        $actual = $this->DiasFestivosModel->obtener($id);
        if (!$this->puedeFestivo($actual)) {
            $this->json(false, 'Solo el administrador puede cambiar los festivos de todas las empresas.');
            return;
        }
        if ($this->DiasFestivosModel->porEmpresa()) {
            if ($empresa === null && !$this->esAdmin()) {
                $this->json(false, 'Elige la empresa del festivo.');
                return;
            }
            if ($empresa !== null && !$this->puedeEmpresa($empresa)) {
                $this->json(false, 'No tienes permiso para esa empresa.');
                return;
            }
        }
        $choque = $this->DiasFestivosModel->choqueFecha($fecha, $empresa, $id);
        if ($choque !== '') {
            $this->json(false, $choque);
            return;
        }

        $this->DiasFestivosModel->actualizar($id, $fecha, $descripcion, $empresa);
        $this->json(true, 'Día festivo actualizado correctamente.');
    }

    public function eliminar(){
        header('Access-Control-Allow-Origin: *');
        $id = $this->input->post('id');

        if (empty($id)) {
            $this->json(false, 'Falta el id.');
            return;
        }
        if (!$this->puedeFestivo($this->DiasFestivosModel->obtener($id))) {
            $this->json(false, 'Solo el administrador puede borrar los festivos de todas las empresas.');
            return;
        }

        $this->DiasFestivosModel->eliminar($id);
        $this->json(true, 'Día festivo eliminado.');
    }

    /**
     * Genera (vía el SP dbo.GeneraDiasFestivos) los 7 festivos oficiales (de todas las empresas)
     * del año indicado. Solo el administrador. El proc no duplica, así que es seguro repetirlo.
     */
    public function generar(){
        header('Access-Control-Allow-Origin: *');
        $anio = $this->input->post('anio');

        if (empty($anio)) {
            $this->json(false, 'Falta el año.');
            return;
        }
        if (!$this->esAdmin()) {
            $this->json(false, 'Solo el administrador genera los festivos oficiales.');
            return;
        }

        $this->DiasFestivosModel->generarAnio($anio);
        $this->json(true, 'Festivos generados para ' . $anio . '.');
    }
}
