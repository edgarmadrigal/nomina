<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Reportes > Checadas IBF: el mismo reporte que "Checadas Directo de Checadores y Biostar"
 * (vista ChecadasBiostar + checadaBiostar.js + endpoints de checadasBiostar), limitado a las empresas
 * IBF y WEARTEX (relojes Anviz propios en el sitio de IBF) e IBF LAVANDERIA (la IBF original, checa en los relojes de Torreón).
 * Son empresas restringidas: solo entra quien tiene el permiso de IBF (el hook EmpresaRestringida
 * además rechaza cualquier consulta de ellas sin ese permiso).
 */
class ChecadasIBF extends CI_Controller {

    const EMPRESAS = array('IBF', 'IBF LAVANDERIA', 'WEARTEX');

    public function index(){
        $u = $this->session->userdata['login']['user'];
        $this->load->model('PermisoModel');
        $opciones = array();
        foreach (self::EMPRESAS as $nombre) {
            $emp = $this->db->query("SELECT id, nombre FROM dbo.empresas WHERE nombre = ?", array($nombre))->row_array();
            if ($emp && $this->PermisoModel->puedeVerEmpresa($emp['id'])) $opciones[] = array('id' => (int) $emp['id'], 'nombre' => $emp['nombre']);
        }
        if (!$opciones) { show_error('No tienes permiso para ver IBF.', 403); return; }
        $data = array('user' => $u, 'esTorreon' => false,
                      'soloEmpresa' => array('id' => $opciones[0]['id'], 'nombre' => 'IBF', 'opciones' => $opciones));
        $this->load->view('header', $data);
        $this->load->view('ChecadasBiostar', $data);
        $this->load->view('footer', $data);
    }
}
