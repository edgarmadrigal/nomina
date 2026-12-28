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

    /** Datos del diálogo "Datos para la impresión" de los reportes (nóminas y grupos de empleados). */
    public function reporteOpciones()
    {
        if (function_exists('session_write_close')) session_write_close();
        $empresa = (int) $this->input->post('empresa');
        try {
            $this->load->model('NominaReportesModel');
            $this->json(array('exito' => true) + $this->NominaReportesModel->opciones($empresa));
        } catch (Exception $e) {
            $this->json(array('exito' => false, 'mensaje' => $e->getMessage()));
        }
    }

    /**
     * Vista previa / impresión de un reporte (se abre en otra pestaña) o su archivo de Excel.
     * POST: empresa, reporte (listado|tabular|moneda|pagos|relaciones|aguinaldo|impuestos|subsidio|auxiliares|ahorro|incidencias|ptu), nomina (o del/al para impuestos, subsidio, auxiliares, ahorro e incidencias; ejercicio para ptu), tipoInc, grupo, valor, orden, conceptos, soloTotales, paginaNueva, moneda, obligaciones
     */
    public function reporte()
    {
        if (function_exists('session_write_close')) session_write_close();
        $p = $this->input->post();
        $empresa = (int) $p['empresa'];
        $reporte = isset($p['reporte']) && in_array($p['reporte'], array('listado', 'tabular', 'moneda', 'pagos', 'relaciones', 'aguinaldo', 'impuestos', 'subsidio', 'auxiliares', 'ahorro', 'incidencias', 'ptu'), true) ? $p['reporte'] : 'listado';
        $si = function ($k) use ($p) { return !empty($p[$k]) && $p[$k] !== '0'; };
        $soloListado = $reporte === 'listado';
        $o = array('grupo' => isset($p['grupo']) ? $p['grupo'] : 'todos', 'valor' => isset($p['valor']) ? $p['valor'] : '',
            'orden' => isset($p['orden']) ? $p['orden'] : 'numero',
            'conceptos' => ($si('conceptos') && $soloListado) || in_array($reporte, array('tabular', 'relaciones'), true),
            'soloTotales' => $si('soloTotales') && $reporte !== 'tabular', 'paginaNueva' => $si('paginaNueva') && $reporte !== 'tabular',
            'moneda' => ($si('moneda') && $soloListado) || $reporte === 'moneda', 'obligaciones' => $si('obligaciones') && $soloListado,
            // Relaciones de la nómina y Auxiliares: un concepto ("P|clave" / "R|clave") o todos
            'concepto' => in_array($reporte, array('relaciones', 'auxiliares', 'ahorro'), true) && $si('unConcepto') && !empty($p['concepto']) ? (string) $p['concepto'] : '');
        if ($o['orden'] === 'cuenta' && $reporte !== 'pagos') $o['orden'] = 'numero';
        $this->load->model('NominaReportesModel');
        try {
            if (in_array($reporte, array('impuestos', 'subsidio'), true)) {   // por período de fechas, no por nómina
                $d = $this->NominaReportesModel->impuestos($empresa, isset($p['del']) ? $p['del'] : '', isset($p['al']) ? $p['al'] : '', $o);
                // Subsidio para el empleo: solo a quienes se les aplicó o entregó SUBEM
                if ($reporte === 'subsidio') $d['empleados'] = array_values(array_filter($d['empleados'], function ($e) { return $e['subeAplicado'] > 0 || $e['subeEntregado'] > 0; }));
            } elseif ($reporte === 'ptu') {
                $d = $this->NominaReportesModel->ptu($empresa, isset($p['ejercicio']) ? (int) $p['ejercicio'] : 0, $o);
            } elseif ($reporte === 'incidencias') {
                $o['tipoInc'] = isset($p['tipoInc']) ? (string) $p['tipoInc'] : '';
                $d = $this->NominaReportesModel->incidencias($empresa, isset($p['del']) ? $p['del'] : '', isset($p['al']) ? $p['al'] : '', $o);
            } elseif ($reporte === 'ahorro') {
                $d = $this->NominaReportesModel->ahorro($empresa, isset($p['del']) ? $p['del'] : '', isset($p['al']) ? $p['al'] : '', $o);
            } elseif ($reporte === 'auxiliares') {
                $d = $this->NominaReportesModel->auxiliares($empresa, isset($p['del']) ? $p['del'] : '', isset($p['al']) ? $p['al'] : '', $o);
            } else $d = $reporte === 'aguinaldo'
                ? $this->NominaReportesModel->determinacionAguinaldo($empresa, (int) $p['nomina'], $o)
                : $this->NominaReportesModel->listado($empresa, (int) $p['nomina'], $o);
        } catch (Exception $e) {
            echo '<p style="font-family:Tahoma;color:#a00">No se pudo generar el reporte: ' . htmlspecialchars($e->getMessage()) . '</p>';
            return;
        }
        $empresaNombre = '';
        foreach ($this->NominaModel->empresas() as $e) if ((int) $e['id'] === $empresa) $empresaNombre = $e['nombre'];
        $d['empresa'] = $empresaNombre; $d['opciones'] = $o; $d['grupoTexto'] = isset($p['grupoTexto']) ? $p['grupoTexto'] : '';
        if ($reporte === 'tabular') { $this->listadoTabular($d); return; }
        if ($reporte === 'listado') { $this->load->view('NominaReporteListadoView', $d); return; }
        // Desglose de moneda / Relación de pagos de nómina / Relaciones de la nómina
        $d['reporte'] = $reporte;
        if ($reporte === 'pagos' && $o['orden'] === 'cuenta')   // como Microsip: por cuenta bancaria solo entran cheques y transferencias
            $d['empleados'] = array_values(array_filter($d['empleados'], function ($e) { return in_array($e['formaPago'], array('C', 'T'), true); }));
        $this->load->view('NominaReporteRelacionView', $d);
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
