<?php
defined('BASEPATH') OR exit('No direct script access allowed');
require_once APPPATH . 'controllers/EmpleadosIBF.php';

/**
 * Catálogos > Empleados Gasolineras: La Goma y Segura Flores juntas o por separado.
 * No están en Microsip; sus checadas llegan con Importar CrossCheck (importarCrossCheck.php),
 * por eso al dar de alta NO se traen checadas de otras plantas (sus números son chicos: 2, 15...).
 */
class EmpleadosGasolineras extends EmpleadosIBF {
    const EMPRESAS = array('GASOLINERA_LA_GOMA' => 'La Goma', 'SEGURA_FLORES' => 'Segura Flores');
    const ETIQUETA = 'Gasolineras';
    const TRAER_CHECADAS = false;
}
