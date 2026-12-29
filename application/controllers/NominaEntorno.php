<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Nómina con el entorno de Microsip Nómina (administrador, o quien tenga la pantalla asignada: hook PermisoAcceso::revisarSoloAdmin).
 * Quien no es administrador solo ve las empresas que tiene asignadas en Usuarios (plantas que puede ver).
 * Barra vertical Nóminas / Movimientos / Catálogos, carpetas con su vista, menús Reportes y Herramientas.
 * Carpetas en models/NominaEntornoModel.php (por ahora leen el Microsip de la empresa).
 */
class NominaEntorno extends CI_Controller {

    public function __construct()
    {
        parent::__construct();
        $this->load->model('NominaEntornoModel');
        $this->load->model('PermisoModel');
        $u = isset($this->session->userdata['login']['user']) ? $this->session->userdata['login']['user'] : null;
        $this->empresasPermitidas = PermisoModel::esAdmin($u) ? null : ($this->PermisoModel->empresasSesion() ?: null);
    }

    /** null = todas (administrador o usuario sin plantas asignadas); si no, ids de las empresas que puede ver. */
    private $empresasPermitidas = null;

    private function empresaPermitida($empresa)
    {
        return $this->empresasPermitidas === null || in_array((int) $empresa, $this->empresasPermitidas, true);
    }

    public function index()
    {
        $data = array('user' => $this->session->userdata['login']['user'], 'carpetas' => array());
        foreach (NominaEntornoModel::carpetas() as $k => $c)
            $data['carpetas'][$k] = array('grupo' => $c['grupo'], 'titulo' => $c['titulo'], 'icono' => $c['icono'], 'color' => $c['color'],
                'periodo' => $c['periodo'], 'filtroEstatus' => !empty($c['filtroEstatus']), 'columnas' => $c['columnas']);
        $this->load->model('NominaModel');
        $data['empresas'] = array_values(array_filter($this->NominaModel->empresas(), function ($e) { return $this->empresaPermitida($e['id']); }));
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
        if (!$this->empresaPermitida($empresa)) { $this->json(array('exito' => false, 'mensaje' => 'No tienes permiso para esa empresa.')); return; }
        try {
            $r = $this->NominaEntornoModel->carpeta($empresa, $clave, $desde, $hasta, $estatus);
            $this->json(array('exito' => true, 'filas' => $r['filas'], 'mas' => $r['mas'], 'desde' => $desde, 'hasta' => $hasta,
                'maximo' => NominaEntornoModel::MAX_FILAS));
        } catch (Exception $e) {
            $this->json(array('exito' => false, 'mensaje' => $e->getMessage()));
        }
    }

    /** Ficha del empleado como la ventana "Empleado" de Microsip (solo consulta). POST: empresa, id (EMPLEADO_ID). */
    public function empleado()
    {
        if (function_exists('session_write_close')) session_write_close();
        $empresa = (int) $this->input->post('empresa');
        if (!$empresa || !$this->empresaPermitida($empresa)) { $this->json(array('exito' => false, 'mensaje' => 'No tienes permiso para esa empresa.')); return; }
        try {
            $this->json(array('exito' => true, 'empleado' => $this->NominaEntornoModel->empleado($empresa, (int) $this->input->post('id'))));
        } catch (Exception $e) {
            $this->json(array('exito' => false, 'mensaje' => $e->getMessage()));
        }
    }

    /** Fotografía del empleado de Microsip. GET: empresa, id. 404 si no tiene. */
    public function foto()
    {
        if (function_exists('session_write_close')) session_write_close();
        $empresa = (int) $this->input->get('empresa');
        if (!$empresa || !$this->empresaPermitida($empresa)) { $this->output->set_status_header(403); return; }
        try { $f = $this->NominaEntornoModel->foto($empresa, (int) $this->input->get('id')); } catch (Exception $e) { $f = null; }
        if (!$f) { $this->output->set_status_header(404); return; }
        $this->output->set_header('Cache-Control: private, max-age=600')->set_content_type($f[1])->set_output($f[0]);
    }

    /** Datos del diálogo "Datos para la impresión" de los reportes (nóminas y grupos de empleados). */
    public function reporteOpciones()
    {
        if (function_exists('session_write_close')) session_write_close();
        $empresa = (int) $this->input->post('empresa');
        if (!$this->empresaPermitida($empresa)) { $this->json(array('exito' => false, 'mensaje' => 'No tienes permiso para esa empresa.')); return; }
        try {
            $this->load->model('NominaReportesModel');
            $this->json(array('exito' => true) + $this->NominaReportesModel->opciones($empresa));
        } catch (Exception $e) {
            $this->json(array('exito' => false, 'mensaje' => $e->getMessage()));
        }
    }

    /**
     * Vista previa / impresión de un reporte (se abre en otra pestaña) o su archivo de Excel.
     * POST: empresa, reporte (listado|tabular|moneda|pagos|relaciones|aguinaldo|impuestos|subsidio|auxiliares|ahorro|incidencias|ptu|empleados|cfdicancel|ptudet|vacaciones|riesgos|isranual|periodicos|simsueldos|relperiodo|ctrvenc|ctremp|viaticos|cfdiviat|xmlcfdi|pctinteg|idse), nomina (o del/al para impuestos, subsidio, auxiliares, ahorro, incidencias y cfdicancel; ejercicio para ptu; nada para empleados), tipoInc, estatusEmp, particulares, grupo, valor, orden, conceptos, soloTotales, paginaNueva, moneda, obligaciones
     */
    public function reporte()
    {
        if (function_exists('session_write_close')) session_write_close();
        $p = $this->input->post();
        // Pestaña recargada o restaurada por el navegador: ya no trae los datos del formulario (POST)
        if (!is_array($p) || empty($p['empresa'])) {
            echo '<p style="font-family:Tahoma;color:#a00">Esta pestaña ya no tiene los datos del reporte (se recargó o el navegador la restauró). '
               . 'Vuelve a generarlo desde Nómina &gt; Pantallas tipo Microsip.</p>';
            return;
        }
        $empresa = (int) $p['empresa'];
        if (!$this->empresaPermitida($empresa)) { echo '<p style="font-family:Tahoma;color:#a00">No tienes permiso para esa empresa.</p>'; return; }
        $reporte = isset($p['reporte']) && in_array($p['reporte'], array('listado', 'tabular', 'moneda', 'pagos', 'relaciones', 'aguinaldo', 'impuestos', 'subsidio', 'auxiliares', 'ahorro', 'incidencias', 'ptu', 'empleados', 'cfdicancel', 'ptudet', 'vacaciones', 'riesgos', 'isranual', 'periodicos', 'simsueldos', 'relperiodo', 'ctrvenc', 'ctremp', 'viaticos', 'cfdiviat', 'xmlcfdi', 'pctinteg', 'idse'), true) ? $p['reporte'] : 'listado';
        $si = function ($k) use ($p) { return !empty($p[$k]) && $p[$k] !== '0'; };
        $soloListado = $reporte === 'listado';
        $o = array('grupo' => isset($p['grupo']) ? $p['grupo'] : 'todos', 'valor' => isset($p['valor']) ? $p['valor'] : '',
            'orden' => isset($p['orden']) ? $p['orden'] : 'numero',
            'conceptos' => ($si('conceptos') && $soloListado) || in_array($reporte, array('tabular', 'relaciones'), true),
            'soloTotales' => $si('soloTotales') && $reporte !== 'tabular', 'paginaNueva' => $si('paginaNueva') && $reporte !== 'tabular',
            'moneda' => ($si('moneda') && $soloListado) || $reporte === 'moneda', 'obligaciones' => $si('obligaciones') && $soloListado,
            // Relaciones de la nómina y Auxiliares: un concepto ("P|clave" / "R|clave") o todos
            'concepto' => in_array($reporte, array('relaciones', 'auxiliares', 'ahorro', 'periodicos', 'relperiodo'), true) && $si('unConcepto') && !empty($p['concepto']) ? (string) $p['concepto'] : '');
        if ($o['orden'] === 'cuenta' && $reporte !== 'pagos') $o['orden'] = 'numero';
        $this->load->model('NominaReportesModel');
        try {
            if (in_array($reporte, array('impuestos', 'subsidio'), true)) {   // por período de fechas, no por nómina
                $d = $this->NominaReportesModel->impuestos($empresa, isset($p['del']) ? $p['del'] : '', isset($p['al']) ? $p['al'] : '', $o);
                // Subsidio para el empleo: solo a quienes se les aplicó o entregó SUBEM
                if ($reporte === 'subsidio') $d['empleados'] = array_values(array_filter($d['empleados'], function ($e) { return $e['subeAplicado'] > 0 || $e['subeEntregado'] > 0; }));
            } elseif ($reporte === 'empleados') {
                $o['estatus'] = isset($p['estatusEmp']) && in_array($p['estatusEmp'], array('A', 'AI', 'T'), true) ? $p['estatusEmp'] : 'A';
                $o['particulares'] = $si('particulares');
                $d = $this->NominaReportesModel->empleados($empresa, $o);
            } elseif ($reporte === 'periodicos') {
                $o['estatus'] = isset($p['estatusCp']) && in_array($p['estatusCp'], array('A', 'AI', 'T'), true) ? $p['estatusCp'] : 'A';
                $o['suspendidos'] = $si('suspendidosCp');
                $o['vencidos'] = $si('vencidosCp');
                $d = $this->NominaReportesModel->conceptosPeriodicos($empresa, $o);
            } elseif ($reporte === 'ctrvenc' || $reporte === 'ctremp') {
                $o['estatus'] = isset($p['estatusCt']) && in_array($p['estatusCt'], array('A', 'AI', 'T'), true) ? $p['estatusCt'] : 'A';
                $o['corte'] = $this->fecha(isset($p['corteCt']) ? $p['corteCt'] : '') ?: date('Y-m-d');
                $o['dias'] = isset($p['diasCt']) ? (int) $p['diasCt'] : 0;
                $d = $this->NominaReportesModel->contratosLft($empresa, $reporte === 'ctrvenc', $o);
            } elseif ($reporte === 'simsueldos') {
                $num = function ($k) use ($p) { return isset($p[$k]) ? (float) str_replace(array(',', '$', ' '), '', (string) $p[$k]) : 0; };
                $o['tipoSim'] = isset($p['tipoSim']) ? (string) $p['tipoSim'] : 'P';
                $o['valorSim'] = $num('valorSim');
                $o['minimoSim'] = $num('minimoSim');
                $o['topeSim'] = $num('topeSim');
                $o['redondeoSim'] = isset($p['redondeoSim']) ? (string) $p['redondeoSim'] : 'c';
                $o['estatus'] = isset($p['estatusSim']) && $p['estatusSim'] === 'AI' ? 'AI' : 'A';
                $d = $this->NominaReportesModel->simulacionSueldos($empresa, $o);
            } elseif ($reporte === 'isranual') {
                $o['soloAplican'] = $si('soloAplican');
                $d = $this->NominaReportesModel->isrAnual($empresa, isset($p['anioIa']) ? (int) $p['anioIa'] : (int) date('Y'), $o);
            } elseif ($reporte === 'riesgos') {
                $o['todas'] = $si('todasRt');
                $d = $this->NominaReportesModel->riesgosTrabajo($empresa, isset($p['anioRt']) ? (int) $p['anioRt'] : (int) date('Y') - 1, $o);
            } elseif ($reporte === 'vacaciones') {
                $o['estatus'] = isset($p['estatusVac']) && $p['estatusVac'] === 'AI' ? 'AI' : 'A';
                $o['periodos'] = isset($p['periodosVac']) ? (int) $p['periodosVac'] : 3;
                $o['soloPendientes'] = $si('soloPendientes');
                $o['corte'] = $this->fecha(isset($p['corte']) ? $p['corte'] : '') ?: date('Y-m-d');
                $d = $this->NominaReportesModel->periodosVacacionales($empresa, $o);
            } elseif ($reporte === 'ptudet') {
                $d = $this->NominaReportesModel->determinacionPtu($empresa, (int) (isset($p['nomina']) ? $p['nomina'] : 0), $o);
            } elseif ($reporte === 'idse') {
                foreach (array('idseAltas', 'idseBajas', 'idseMod') as $k) $o[$k] = $si($k);
                $d = $this->NominaReportesModel->idse($empresa, isset($p['del']) ? $p['del'] : '', isset($p['al']) ? $p['al'] : '', $o);
            } elseif ($reporte === 'pctinteg') {
                $o['estatus'] = isset($p['estatusPi']) && $p['estatusPi'] === 'AI' ? 'AI' : 'A';
                $o['corte'] = $this->fecha(isset($p['cortePi']) ? $p['cortePi'] : '') ?: date('Y-m-d');
                $o['soloCambios'] = $si('soloCambiosPi');
                $d = $this->NominaReportesModel->porcentajesIntegracion($empresa, $o);
            } elseif ($reporte === 'xmlcfdi') {
                $o['tipoXml'] = isset($p['tipoXml']) ? (string) $p['tipoXml'] : '';
                $d = $this->NominaReportesModel->cfdiXml($empresa, isset($p['del']) ? $p['del'] : '', isset($p['al']) ? $p['al'] : '', $o);
            } elseif ($reporte === 'viaticos') {
                $o['estatusVia'] = isset($p['estatusVia']) ? (string) $p['estatusVia'] : '';
                $d = $this->NominaReportesModel->viaticos($empresa, isset($p['del']) ? $p['del'] : '', isset($p['al']) ? $p['al'] : '', $o);
            } elseif ($reporte === 'cfdiviat') {
                $d = $this->NominaReportesModel->cfdiViaticos($empresa, isset($p['del']) ? $p['del'] : '', isset($p['al']) ? $p['al'] : '', $o);
            } elseif ($reporte === 'cfdicancel') {
                $d = $this->NominaReportesModel->cfdiCancelados($empresa, isset($p['del']) ? $p['del'] : '', isset($p['al']) ? $p['al'] : '', $o);
            } elseif ($reporte === 'ptu') {
                $d = $this->NominaReportesModel->ptu($empresa, isset($p['ejercicio']) ? (int) $p['ejercicio'] : 0, $o);
            } elseif ($reporte === 'incidencias') {
                $o['tipoInc'] = isset($p['tipoInc']) ? (string) $p['tipoInc'] : '';
                $d = $this->NominaReportesModel->incidencias($empresa, isset($p['del']) ? $p['del'] : '', isset($p['al']) ? $p['al'] : '', $o);
            } elseif ($reporte === 'relperiodo') {
                $d = $this->NominaReportesModel->relacionesPeriodo($empresa, isset($p['del']) ? $p['del'] : '', isset($p['al']) ? $p['al'] : '', $o);
            } elseif ($reporte === 'ahorro') {
                $d = $this->NominaReportesModel->ahorro($empresa, isset($p['del']) ? $p['del'] : '', isset($p['al']) ? $p['al'] : '', $o);
            } elseif ($reporte === 'auxiliares') {
                $d = $this->NominaReportesModel->auxiliares($empresa, isset($p['del']) ? $p['del'] : '', isset($p['al']) ? $p['al'] : '', $o);
            } else $d = $reporte === 'aguinaldo'
                ? $this->NominaReportesModel->determinacionAguinaldo($empresa, (int) (isset($p['nomina']) ? $p['nomina'] : 0), $o)
                : $this->NominaReportesModel->listado($empresa, (int) (isset($p['nomina']) ? $p['nomina'] : 0), $o);
        } catch (Exception $e) {
            echo '<p style="font-family:Tahoma;color:#a00">No se pudo generar el reporte: ' . htmlspecialchars($e->getMessage()) . '</p>';
            return;
        }
        $empresaNombre = '';
        foreach ($this->NominaModel->empresas() as $e) if ((int) $e['id'] === $empresa) $empresaNombre = $e['nombre'];
        $d['empresa'] = $empresaNombre; $d['opciones'] = $o; $d['grupoTexto'] = isset($p['grupoTexto']) ? $p['grupoTexto'] : '';
        if ($reporte === 'idse' && $si('descargarIdse')) { $this->descargarIdse($d); return; }
        if ($reporte === 'xmlcfdi') { $this->descargarCfdi($d); return; }
        $d['postOriginal'] = $p;
        if ($reporte === 'tabular') { $this->listadoTabular($d); return; }
        if ($reporte === 'empleados') { $this->empleadosExcel($d); return; }
        if ($reporte === 'listado') { $this->load->view('NominaReporteListadoView', $d); return; }
        // Desglose de moneda / Relación de pagos de nómina / Relaciones de la nómina
        $d['reporte'] = $reporte;
        if ($reporte === 'pagos' && $o['orden'] === 'cuenta')   // como Microsip: por cuenta bancaria solo entran cheques y transferencias
            $d['empleados'] = array_values(array_filter($d['empleados'], function ($e) { return in_array($e['formaPago'], array('C', 'T'), true); }));
        $this->load->view('NominaReporteRelacionView', $d);
    }

    /** Exportar información para el IDSE: archivo DISPMAG (ANSI, CRLF) por registro patronal; con varios registros, un ZIP con uno por registro. */
    private function descargarIdse(array $d)
    {
        $porReg = array();
        foreach ($d['idse'] as $x) $porReg[$x['registro'] !== '' ? $x['registro'] : 'SIN_REGISTRO'][] = $x['linea'];
        $per = $d['periodo']['del'] . ' al ' . $d['periodo']['al'];
        if (!$porReg) { echo '<p style="font-family:Tahoma;color:#a00">No hay movimientos en el período.</p>'; return; }
        $archivos = array();
        foreach ($porReg as $reg => $lineas)
            $archivos['IDSE ' . $reg . ' ' . $per . '.txt'] = iconv('UTF-8', 'Windows-1252//TRANSLIT', implode("\r\n", $lineas) . "\r\n");
        if (count($archivos) === 1) {
            $n = key($archivos);
            $this->output->set_content_type('text/plain', 'windows-1252')->set_header('Content-Disposition: attachment; filename="' . $n . '"')->set_output(current($archivos));
            return;
        }
        $zip = $this->zip($archivos);
        $this->output->set_content_type('application/zip')->set_header('Content-Disposition: attachment; filename="IDSE ' . $per . '.zip"')->set_output($zip);
    }

    /** Exportar comprobantes fiscales digitales: ZIP con los XML timbrados (bytes originales) y un índice CSV. */
    private function descargarCfdi(array $d)
    {
        $c = $d['comprobantes'];
        $per = 'del ' . date('d/m/Y', strtotime($d['periodo']['del'])) . ' al ' . date('d/m/Y', strtotime($d['periodo']['al']));
        if (!$c) { echo '<p style="font-family:Tahoma;color:#a00">' . htmlspecialchars($d['empresa']) . ': no hay comprobantes timbrados con fecha de pago ' . $per . '.</p>'; return; }
        $limpio = function ($t) { return trim(preg_replace('/[^A-Za-z0-9&Ññ_-]+/u', '_', (string) $t), '_'); };
        $archivos = array(); $usados = array();
        $csv = "\xEF\xBB\xBFFecha de pago,Número,Nombre,RFC,Tipo de nómina,UUID,Archivo\r\n";
        foreach ($c as $x) {
            $nom = $x['fecha'] . '_' . $limpio($x['numero']) . '_' . $limpio($x['rfc']) . '_' . $limpio($x['uuid']) . ($x['indem'] ? '_INDEM' : '') . '.xml';
            if (isset($usados[$nom])) $nom = substr($nom, 0, -4) . '_' . (++$usados[$nom]) . '.xml'; else $usados[$nom] = 1;
            $archivos[$nom] = $x['xml'];
            $csv .= implode(',', array_map(function ($v) { return '"' . str_replace('"', '""', (string) $v) . '"'; },
                array(date('d/m/Y', strtotime($x['fecha'])), $x['numero'], $x['nombre'], $x['rfc'], $x['tipo'], $x['uuid'], $nom))) . "\r\n";
        }
        $archivos['indice.csv'] = $csv;
        $zip = $this->zip($archivos);
        $nombre = 'CFDI nomina ' . $limpio($d['empresa']) . ' ' . $d['periodo']['del'] . ' al ' . $d['periodo']['al'] . '.zip';
        $this->output->set_content_type('application/zip')
            ->set_header('Content-Disposition: attachment; filename="' . $nombre . '"')
            ->set_header('Content-Length: ' . strlen($zip))->set_output($zip);
    }

    /** ZIP en memoria (deflate de zlib; no depende de la extensión zip de PHP). $archivos = nombre => contenido. */
    private function zip(array $archivos)
    {
        $datos = ''; $dir = ''; $n = 0;
        $t = getdate(); $hora = ($t['hours'] << 11) | ($t['minutes'] << 5) | ($t['seconds'] >> 1); $dia = (($t['year'] - 1980) << 9) | ($t['mon'] << 5) | $t['mday'];
        foreach ($archivos as $nombre => $cont) {
            $comp = gzdeflate($cont, 6); $crc = crc32($cont); $ofs = strlen($datos);
            $enc = pack('vvvvvVVVvv', 20, 0x0800, 8, $hora, $dia, $crc, strlen($comp), strlen($cont), strlen($nombre), 0);
            $datos .= "PK\x03\x04" . $enc . $nombre . $comp;
            $dir .= "PK\x01\x02" . pack('vvvvvvVVVvvvvvVV', 20, 20, 0x0800, 8, $hora, $dia, $crc, strlen($comp), strlen($cont), strlen($nombre), 0, 0, 0, 0, 32, $ofs) . $nombre;
            $n++;
        }
        return $datos . $dir . "PK\x05\x06" . pack('vvvvVVv', 0, 0, $n, $n, strlen($dir), strlen($datos), 0);
    }

    /** Listado de la nómina tabular: Excel con los conceptos de percepción y deducción en columnas. */
    private function listadoTabular(array $d)
    {
        require_once APPPATH . '/third_party/PHPExcel.php';
        $xls = new PHPExcel();
        $h = $xls->getActiveSheet();
        $h->setTitle('Listado de la nómina');
        $n = $d['nomina'];
        $h->setCellValue('A1', $d['empresa']);
        $h->setCellValue('A2', 'Listado de la nómina tabular — pago ' . date('d/m/Y', strtotime($n['pago'])) .
            ($n['del'] ? ' (del ' . date('d/m/Y', strtotime($n['del'])) . ' al ' . date('d/m/Y', strtotime($n['al'])) . ')' : ''));
        $h->getStyle('A1:A2')->getFont()->setBold(true);

        $fijas = array('numero' => 'Número', 'nombre' => 'Nombre', 'rfc' => 'RFC', 'imss' => 'Núm. IMSS', 'departamento' => 'Departamento',
            'puesto' => 'Puesto', 'sd' => 'Salario diario', 'sdi' => 'Salario integrado', 'dias' => 'Días trab.', 'faltas' => 'Faltas');
        $cols = array();
        foreach ($fijas as $k => $t) $cols[] = array('t' => $t, 'f' => function ($e) use ($k) { return $e[$k]; }, 'dinero' => in_array($k, array('sd', 'sdi'), true));
        foreach (array('P' => 'detPercepciones', 'R' => 'detDeducciones') as $nat => $campo) {
            foreach ($d['conceptos'] as $c) {
                if ($c['naturaleza'] !== $nat) continue;
                $clave = $c['clave'];
                $cols[] = array('t' => $clave . ' ' . $c['concepto'], 'dinero' => true, 'f' => function ($e) use ($campo, $clave) {
                    $s = 0; foreach ($e[$campo] as $x) if ($x['clave'] === $clave) $s += $x['importe']; return $s ?: null; });
            }
            $cols[] = $nat === 'P'
                ? array('t' => 'Total percepciones', 'dinero' => true, 'f' => function ($e) { return $e['percepciones']; })
                : array('t' => 'Total deducciones', 'dinero' => true, 'f' => function ($e) { return $e['deducciones']; });
        }
        $cols[] = array('t' => 'Neto', 'dinero' => true, 'f' => function ($e) { return $e['neto']; });

        $f = 4;
        foreach ($cols as $i => $c) $h->setCellValueByColumnAndRow($i, $f, $c['t']);
        $ult = PHPExcel_Cell::stringFromColumnIndex(count($cols) - 1);
        $h->getStyle("A$f:$ult$f")->applyFromArray(array('font' => array('bold' => true), 'alignment' => array('wrap' => true, 'vertical' => 'top'),
            'fill' => array('type' => PHPExcel_Style_Fill::FILL_SOLID, 'color' => array('rgb' => 'DCE6F1'))));
        foreach ($d['empleados'] as $e) {
            $f++;
            foreach ($cols as $i => $c) {
                $v = $c['f']($e);
                if ($i === 0) $h->setCellValueExplicitByColumnAndRow($i, $f, (string) $v, PHPExcel_Cell_DataType::TYPE_STRING);
                else $h->setCellValueByColumnAndRow($i, $f, $v);
            }
        }
        $f++;
        $h->setCellValue("B$f", 'Totales (' . count($d['empleados']) . ' empleados)');
        $h->getStyle("A$f:$ult$f")->getFont()->setBold(true);
        foreach ($cols as $i => $c) if ($i >= count($fijas)) {
            $l = PHPExcel_Cell::stringFromColumnIndex($i);
            $h->setCellValue("$l$f", '=SUM(' . $l . '5:' . $l . ($f - 1) . ')');
        }
        foreach ($cols as $i => $c) {
            $l = PHPExcel_Cell::stringFromColumnIndex($i);
            if ($c['dinero']) $h->getStyle("{$l}5:$l$f")->getNumberFormat()->setFormatCode('#,##0.00');
            $h->getColumnDimension($l)->setWidth($i === 1 ? 38 : ($i < count($fijas) ? 14 : 13));
        }
        $h->getRowDimension(4)->setRowHeight(45);
        $h->freezePane('C5');

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="Listado de la nomina tabular ' . $n['pago'] . '.xlsx"');
        header('Cache-Control: max-age=0');
        PHPExcel_IOFactory::createWriter($xls, 'Excel2007')->save('php://output');
    }

    /** Empleados (como Microsip): Excel con los datos más relevantes del catálogo de empleados y, si se pide, sus campos particulares. */
    private function empleadosExcel(array $d)
    {
        require_once APPPATH . '/third_party/PHPExcel.php';
        $xls = new PHPExcel();
        $h = $xls->getActiveSheet();
        $h->setTitle('Empleados');
        // clave => título, tipo (s texto tal cual, f fecha, m dinero, n número, p porcentaje, '' texto)
        $cols = array(
            'numero' => array('Número', 's'), 'nombre' => array('Nombre completo', ''), 'paterno' => array('Apellido paterno', ''),
            'materno' => array('Apellido materno', ''), 'nombres' => array('Nombre(s)', ''), 'estatus' => array('Estatus', ''),
            'ingreso' => array('Fecha de ingreso', 'f'), 'baja' => array('Fecha de baja', 'f'), 'departamento' => array('Departamento', ''),
            'puesto' => array('Puesto', ''), 'frecuencia' => array('Frecuencia de pago', ''), 'registro' => array('Registro patronal', 's'),
            'turno' => array('Turno', ''), 'jefe' => array('Jefe inmediato', ''), 'esJefe' => array('Es jefe', ''),
            'contrato' => array('Tipo de contrato', ''), 'jornada' => array('Tipo de jornada', ''), 'horasJornada' => array('Horas de la jornada', 'n'),
            'regimen' => array('Régimen', ''), 'sindicalizado' => array('Sindicalizado', ''), 'formaPago' => array('Forma de pago', ''),
            'grupoPago' => array('Grupo de pago electrónico', ''), 'cuenta' => array('Cuenta bancaria', 's'), 'tipoSalario' => array('Tipo de salario', ''),
            'sd' => array('Salario diario', 'm'), 'sh' => array('Salario por hora', 'm'), 'sdi' => array('Salario integrado', 'm'),
            'pctInteg' => array('% de integración', 'n'), 'zona' => array('Zona de salario mínimo', ''), 'tablaAntig' => array('Tabla de antigüedades', ''),
            'rfc' => array('RFC', 's'), 'curp' => array('CURP', 's'), 'imss' => array('Núm. IMSS', 's'), 'umf' => array('Unidad médica', 's'),
            'sexo' => array('Sexo', ''), 'nacimiento' => array('Fecha de nacimiento', 'f'), 'lugarNac' => array('Lugar de nacimiento', ''),
            'estadoCivil' => array('Estado civil', ''), 'hijos' => array('Núm. de hijos', 'n'), 'padre' => array('Nombre del padre', ''),
            'madre' => array('Nombre de la madre', ''), 'calle' => array('Calle', ''), 'numExt' => array('Núm. exterior', 's'),
            'numInt' => array('Núm. interior', 's'), 'colonia' => array('Colonia', ''), 'poblacion' => array('Población', ''),
            'ciudad' => array('Ciudad', ''), 'estado' => array('Estado', ''), 'cp' => array('Código postal', 's'), 'tel1' => array('Teléfono 1', 's'),
            'tel2' => array('Teléfono 2', 's'), 'email' => array('Correo electrónico', ''), 'ptu' => array('Participa en la PTU', ''),
            'cotizaImss' => array('Cotiza al IMSS', ''), 'pensionado' => array('Pensionado', ''));
        $defs = array();
        foreach ($cols as $k => $c) $defs[] = array('t' => $c[0], 'tipo' => $c[1], 'k' => $k);
        foreach ($d['particulares'] as $i => $p)
            $defs[] = array('t' => $p['nombre'], 'tipo' => $p['tipo'] === 'F' ? 'f' : ($p['tipo'] === 'N' ? 'n' : 's'), 'i' => $i, 'escala' => $p['escala']);

        $estatus = array('A' => 'activos', 'AI' => 'activos e inactivos', 'T' => 'todos (incluye bajas)');
        $h->setCellValue('A1', $d['empresa']);
        $h->setCellValue('A2', 'Empleados — ' . $estatus[$d['estatus']] . ($d['grupoTexto'] !== '' ? ' — ' . $d['grupoTexto'] : ''));
        $h->setCellValue('A3', 'Generado el ' . date('d/m/Y H:i'));
        $h->getStyle('A1:A2')->getFont()->setBold(true);
        $f = 5;
        foreach ($defs as $i => $c) $h->setCellValueByColumnAndRow($i, $f, $c['t']);
        $ult = PHPExcel_Cell::stringFromColumnIndex(count($defs) - 1);
        $h->getStyle("A$f:$ult$f")->applyFromArray(array('font' => array('bold' => true), 'alignment' => array('wrap' => true, 'vertical' => 'top'),
            'fill' => array('type' => PHPExcel_Style_Fill::FILL_SOLID, 'color' => array('rgb' => 'DCE6F1'))));
        foreach ($d['empleados'] as $e) {
            $f++;
            foreach ($defs as $i => $c) {
                $v = isset($c['k']) ? $e[$c['k']] : $e['particulares'][$c['i']];
                if ($v === null || $v === '') continue;
                if ($c['tipo'] === 'f') $h->setCellValueByColumnAndRow($i, $f, PHPExcel_Shared_Date::stringToExcel($v));
                elseif (in_array($c['tipo'], array('m', 'n'), true)) $h->setCellValueByColumnAndRow($i, $f, $v);
                else $h->setCellValueExplicitByColumnAndRow($i, $f, (string) $v, PHPExcel_Cell_DataType::TYPE_STRING);
            }
        }
        $ultFila = max($f, 6);
        foreach ($defs as $i => $c) {
            $l = PHPExcel_Cell::stringFromColumnIndex($i);
            $k = isset($c['k']) ? $c['k'] : '';
            $fmt = array('f' => 'dd/mm/yyyy', 'm' => '#,##0.00',
                'n' => isset($c['escala']) ? ($c['escala'] > 0 ? '#,##0.' . str_repeat('0', $c['escala']) : '0') : ($k === 'hijos' ? '0' : '0.00'));
            if (isset($fmt[$c['tipo']])) $h->getStyle("{$l}6:$l$ultFila")->getNumberFormat()->setFormatCode($fmt[$c['tipo']]);
            $h->getColumnDimension($l)->setWidth($k === 'nombre' ? 38 : (in_array($k, array('calle', 'jefe', 'padre', 'madre', 'email'), true) ? 30 : 15));
        }
        $f++;
        $res = array(); foreach ($d['porEstatus'] as $k => $n) $res[] = "$k: $n";
        $h->setCellValue("B$f", count($d['empleados']) . ' empleados' . ($res && count($res) > 1 ? ' (' . implode(', ', $res) . ')' : ''));
        $h->getStyle("B$f")->getFont()->setBold(true);
        $h->getRowDimension(5)->setRowHeight(32);
        $h->freezePane('C6');

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="Empleados ' . date('Y-m-d') . '.xlsx"');
        header('Cache-Control: max-age=0');
        PHPExcel_IOFactory::createWriter($xls, 'Excel2007')->save('php://output');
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
