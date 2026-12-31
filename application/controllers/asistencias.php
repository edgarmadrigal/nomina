<?php 

defined('BASEPATH') OR exit('No direct script access allowed'); 
// Iniciar buffer para evitar salidas accidentales desde includes externos
if (!ob_get_level()) { ob_start(); }
# Cargamos la librería dompdf.
require_once 'dompdfOtro/lib/html5lib/Parser.php';
require_once 'dompdfOtro/lib/php-font-lib/src/FontLib/Autoloader.php';
require_once 'dompdfOtro/lib/php-svg-lib/src/autoload.php';
require_once 'dompdfOtro/src/Autoloader.php';
require_once 'dompdfOtro/src/FontMetrics.php';
Dompdf\Autoloader::register();
use Dompdf\Dompdf;

class asistencias extends CI_Controller {
  	function __construct() {
        parent::__construct();
        $this->load->database();
        $this->load->model('import_model', 'import');
        $this->load->model('Asistencia');
    }

    const GASOLINERAS = 'GASOLINERAS';

    /**
     * Plantas a usar: la elegida, o las dos gasolineras (La Goma y Segura Flores) que puede ver el
     * usuario cuando eligió "GASOLINERAS (UNIFICADO)".
     */
    private function plantas($planta){
      if ($planta !== self::GASOLINERAS) return array($planta);
      $this->load->model('PermisoModel');
      $ids = array_map('intval', array_column($this->db->query(
          "SELECT id FROM dbo.empresas WHERE nombre IN ('GASOLINERA_LA_GOMA', 'SEGURA_FLORES') ORDER BY nombre")->result_array(), 'id'));
      $permitidas = $this->PermisoModel->empresasSesion();
      if ($permitidas !== null) $ids = array_values(array_intersect($ids, $permitidas));
      return array_values(array_filter($ids, function ($id) { return $this->PermisoModel->puedeVerEmpresa($id); }));
    }

    /** Asistencia de la planta (o de las dos gasolineras juntas, una tras otra). */
    private function consulta($NoSemana,$anio,$planta,$departamento,$puesto,$noempleado){
      $data = array();
      foreach ($this->plantas($planta) as $p)
        $data = array_merge($data, $this->Asistencia->consulta($NoSemana,$anio,$p,$departamento,$puesto,$noempleado));
      return $data;
    }

    public function index(){
      header('Access-Control-Allow-Origin: *');
      $data = [];
      //$this->load->model('Asistencia');
          if (isset($this->session->userdata['login'])) {
              $data['user'] = $this->session->userdata['login']['user'];
              //$data['checadas'] =json_encode( $this->Checada->consulta(NULL,NULL,NULL,NULL));                    
              if ($this->session->userdata['login']['exito']) {
                $this->load->view('header', $data);
                $this->load->view('asistencia', $data);
                $this->load->view('footer', $data);
              } else {
                  $this->load->view('login');
            }
          }else {
           $this->load->view('login');
        }
    }
    
    public function actualizarTodo(){        
      
        header('Access-Control-Allow-Origin: *');
        $NoSemana=$this->input->post('NoSemana');
        if (empty($NoSemana)){
          $NoSemana=intval(date("W")); 
        }
        $this->load->model('Asistencia');
        $data = $this->Asistencia->actualizaTabla($NoSemana);
        echo json_encode($data);
    }
    
    public function actualizar(){      
      header('Access-Control-Allow-Origin: *');
      $NoSemana=$this->input->post('NoSemana');
      $anio=$this->input->post('anio');
      $planta=$this->input->post('planta');
      $this->load->model('PermisoModel');
      if ($this->PermisoModel->esHistorica($planta)) {
        $this->output->set_status_header(409);
        echo 'Esta planta es anterior a la unificación de Torreón: solo se puede consultar (información hasta el 27-dic-2026). Desde 2027 se procesa TORREON.';
        return;
      }
      $this->load->model('Asistencia');
      foreach ($this->plantas($planta) as $p) $this->Asistencia->actualizaPlanta($NoSemana, $anio, $p);
    echo json_encode(array('ok' => true));  
    }
    
    public function borrar(){      
      header('Access-Control-Allow-Origin: *');
      $NoSemana=$this->input->post('NoSemana');
      $anio=$this->input->post('anio');
      $planta=$this->input->post('planta');
      $this->load->model('PermisoModel');
      if ($this->PermisoModel->esHistorica($planta)) {
        $this->output->set_status_header(409);
        echo 'Esta planta es anterior a la unificación de Torreón: solo se puede consultar (información hasta el 27-dic-2026). Desde 2027 se procesa TORREON.';
        return;
      }
      $this->load->model('Asistencia');
      $data = array();
      foreach ($this->plantas($planta) as $p) $data = array_merge($data, (array) $this->Asistencia->borrar($NoSemana,$anio,$p));
      echo json_encode($data);    
      /*
      * Cuando cargamos una librería
      * es similar a hacer en PHP puro esto:
      * require_once("libreria.php");
      * $lib=new Libreria();
      */
    }

    public function reporteAsistencia(){
      
      header('Access-Control-Allow-Origin: *'); 
       
      $NoSemana=$this->input->get('NoSemana');
      $anio=$this->input->get('anio');
      $planta=$this->input->get('planta');
      $departamento=$this->input->get('departamento');
      $puesto=$this->input->get('puesto');
      $noempleado=$this->input->get('noempleado');
      // echo $NoSemana.$anio.$departamento.$noempleado;
      if (empty($NoSemana)){
        $NoSemana=null;
       }if (empty($anio)){
        $anio=null;
       }if (empty($noempleado)){
        $noempleado=null;
       }if (empty($planta)){
        $planta=null;
       }
       if (empty($departamento)){
        $departamento=NULL;
       }
       if (empty($planta)){
        $planta=NULL;
       }
       if (empty($puesto)){
        $puesto=NULL;
       }
      $this->load->model('Asistencia');


      //$data = array('data' => array()); 

      $data = $this->consulta($NoSemana,$anio,$planta,$departamento,$puesto,$noempleado);
 
      //$data=print_r(json_encode($data));
      //die();
      $dompdf = new Dompdf(array('isPhpEnabled' => true));      
      $titulo='Reporte de Asistencia';
      $fechaactual = getdate();
      $fechaactual="Fecha de Impresion: $fechaactual[mday] / $fechaactual[mon] / $fechaactual[year]";
      $FechaInicio = isset($data[0]['FechaInicio']) ? $data[0]['FechaInicio'] : '';
      $FechaFin = isset($data[0]['FechaFin']) ? $data[0]['FechaFin'] : '';
      if (empty($NoSemana) && isset($data[0]['NoSemana'])) {
        $NoSemana = $data[0]['NoSemana'];
      }
      
      $Numerodepartamento='21';
      $Nombredepartamento='PEDRISENA';
      $sumasegundosTiempoExtra=0;
      $sumaminutosTiempoExtra=0;
      $sumahorasTiempoExtra=0;
      $AsistenciaSemanal=0;

      $sumaAsistencia=0;
      $totalAsistencia=0;

      $TotalsegundosTiempoExtra=0;
      $TotalminutosTiempoExtra=0;
      $TotalhorasTiempoExtra=0;
      
      $NumeroEmpleado='96358';
      $NombreEmpleado='EDGAR';
      $sumaRetardos=0;
      $sumaFaltas=0;
      //$sumaTiempoExtra= new DateTime('00:00:00');
      $sumaTiempoExtra="00:00:00";
      //$total=new DateTime('00:00:00');
      $total=0;
      
      //$dt = new DateTime('00:00:00');
      $dt = 0;
      $horas=0;
      $segundos=0;
      $minutos=0;

      $TotalFaltas=0;
      $TotalRetardos=0;
      //$TotalTiempoExtra= new DateTime('00:00:00');
      $TotalTiempoExtra="00:00:00";
      $TotalEmpleados=0;

      ob_start();      
      require (dirname(__DIR__, 1)."/views/ReporteAsistencia.php");
      $html = ob_get_contents();//$this->output->get_output();
      ob_get_clean();
      
      $dompdf->loadHtml(utf8_decode($html));

      // (Optional) Setup the paper size and orientation
      $dompdf->setPaper('A4', 'portrait');

      // Render the HTML as PDF
      $dompdf->render();
      
      // Parameters
      $x          = 505;
      $y          = 790;
      $text       = "Página {PAGE_NUM} de {PAGE_COUNT}";     
      $font       = $dompdf->getFontMetrics()->get_font('Helvetica', 'normal');   
      $size       = 10;    
      $color      = array(0,0,0);
      $word_space = 0.0;
      $char_space = 0.0;
      $angle      = 0.0;

      $dompdf->getCanvas()->page_text(
        $x, $y, $text, $font, $size, $color, $word_space, $char_space, $angle
      );
      
      // Output the generated PDF to Browser (clean output buffers and send headers)
      $pdf = $dompdf->output();
      while (ob_get_level()) { ob_end_clean(); }
      header('Content-Type: application/pdf');
      header('Content-Disposition: inline; filename="ReporteAsistencia.pdf"');
      header('Content-Length: '.strlen($pdf));
      echo $pdf;
      exit;
       

    }
    public function reporteAsistenciaNominas(){
      
      header('Access-Control-Allow-Origin: *'); 
       
      $NoSemana=$this->input->get('NoSemana');
      $anio=$this->input->get('anio');
      $planta=$this->input->get('planta');
      $departamento=$this->input->get('departamento');
      $puesto=$this->input->get('puesto');
      $noempleado=$this->input->get('noempleado');
      // echo $NoSemana.$anio.$departamento.$noempleado;
      if (empty($NoSemana)){
        $NoSemana=null;
       }if (empty($anio)){
        $anio=null;
       }if (empty($noempleado)){
        $noempleado=null;
       }if (empty($planta)){
        $planta=null;
       }
       if (empty($departamento)){
        $departamento=NULL;
       }
       if (empty($planta)){
        $planta=NULL;
       }
       if (empty($puesto)){
        $puesto=NULL;
       }
      $this->load->model('Asistencia');


      //$data = array('data' => array()); 

      $data = $this->consulta($NoSemana,$anio,$planta,$departamento,$puesto,$noempleado);
 
      //$data=print_r(json_encode($data));
      //die();
      $dompdf = new Dompdf(array('isPhpEnabled' => true));      
      $titulo='Reporte de Asistencia';
      $fechaactual = getdate();
      $fechaactual="Fecha de Impresion: $fechaactual[mday] / $fechaactual[mon] / $fechaactual[year]";
      $FechaInicio = isset($data[0]['FechaInicio']) ? $data[0]['FechaInicio'] : '';
      $FechaFin = isset($data[0]['FechaFin']) ? $data[0]['FechaFin'] : '';
      if (empty($NoSemana) && isset($data[0]['NoSemana'])) {
        $NoSemana = $data[0]['NoSemana'];
      }
      
      $Numerodepartamento='21';
      $Nombredepartamento='PEDRISENA';
      $sumasegundosTiempoExtra=0;
      $sumaminutosTiempoExtra=0;
      $sumahorasTiempoExtra=0;
      $AsistenciaSemanal=0;

      $sumaAsistencia=0;
      $totalAsistencia=0;

      $TotalsegundosTiempoExtra=0;
      $TotalminutosTiempoExtra=0;
      $TotalhorasTiempoExtra=0;
      
      $NumeroEmpleado='96358';
      $NombreEmpleado='EDGAR';
      $sumaRetardos=0;
      $sumaFaltas=0;
      //$sumaTiempoExtra= new DateTime('00:00:00');
      $sumaTiempoExtra="00:00:00";
      //$total=new DateTime('00:00:00');
      $total=0;
      
      //$dt = new DateTime('00:00:00');
      $dt = 0;
      $horas=0;
      $segundos=0;
      $minutos=0;

      $TotalFaltas=0;
      $TotalRetardos=0;
      //$TotalTiempoExtra= new DateTime('00:00:00');
      $TotalTiempoExtra="00:00:00";
      $TotalEmpleados=0;

      ob_start();      
      require (dirname(__DIR__, 1)."/views/ReporteAsistenciaNominas.php");
      $html = ob_get_contents();//$this->output->get_output();
      ob_get_clean();
      
      $dompdf->loadHtml(utf8_decode($html));

      // (Optional) Setup the paper size and orientation
      $dompdf->setPaper('A4', 'portrait');

      // Render the HTML as PDF
      $dompdf->render();
      
      // Parameters
      $x          = 505;
      $y          = 790;
      $text       = "Página {PAGE_NUM} de {PAGE_COUNT}";     
      $font       = $dompdf->getFontMetrics()->get_font('Helvetica', 'normal');   
      $size       = 10;    
      $color      = array(0,0,0);
      $word_space = 0.0;
      $char_space = 0.0;
      $angle      = 0.0;

      $dompdf->getCanvas()->page_text(
        $x, $y, $text, $font, $size, $color, $word_space, $char_space, $angle
      );
      
      // Output the generated PDF to Browser (clean output buffers and send headers)
      $pdf = $dompdf->output();
      while (ob_get_level()) { ob_end_clean(); }
      header('Content-Type: application/pdf');
      header('Content-Disposition: inline; filename="ReporteAsistencia.pdf"');
      header('Content-Length: '.strlen($pdf));
      echo $pdf;
      exit;
       

    }
  }
