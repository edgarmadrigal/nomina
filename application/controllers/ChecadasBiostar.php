<?php
defined('BASEPATH') OR exit('No direct script access allowed');
use CodeIgniter\Database\Exceptions\DataException;


class ChecadasBiostar extends CI_Controller {
	
	public function construct()
	{
		header('Access-Control-Allow-Origin: *');
		$this->load->model('Usuario');
	parent::__construct();
		if(isset($this->session->userdata['login'])){
			$logged = true;
		}
		else{
			$logged = false;
		}
    }

	public function index()
	{
		header('Access-Control-Allow-Origin: *');
		$data = [];
		$this->load->model('Usuario');
		$this->load->model('ChecadaBiostar');
        if (isset($this->session->userdata['login'])) {
			$data['user'] = $this->session->userdata['login']['user'];
			// "Descargar del reloj" y "Última descarga por reloj": solo Torreón y con permiso de Relojes Checadores
			$data['verRelojes'] = $this->puedeVerRelojes();
			// Gasolineras: su propio "Descargar del reloj" (relojes Anviz de sus empresas, vía Relojes Gasolineras)
			$data['verReporteDiario'] = $this->puedeVerRelojesGasolineras();
			$data['verRelojesGas'] = !$data['verRelojes'] && $data['verReporteDiario'];
           /// $data['checadas'] =json_encode( $this->ChecadaBiostar->consulta(NULL,NULL,NULL,NULL,NULL,NULL));
            if ($this->session->userdata['login']['exito']) {
				$this->load->view('header', $data);
				$this->load->view('ChecadasBiostar', $data);
				$this->load->view('footer', $data);
            } else {
                $this->load->view('login');
            }
        } else {
            $this->load->view('login');
		}		
    }
	function procesar()
{
    header('Access-Control-Allow-Origin: *');

		$this->load->model('Usuario');
    $NoSemana     = $this->input->post('NoSemana');
    $anio         = $this->input->post('anio');
    $planta       = $this->input->post('planta');
    $departamento = $this->input->post('departamento');
    $puesto       = $this->input->post('puesto');
    $noempleado   = $this->input->post('noempleado');
    $forzar       = $this->input->post('forzar'); // 0 o 1, viene del botón de confirmación

    if (empty($NoSemana))     $NoSemana = null;
    if (empty($anio))         $anio = null;
    if (empty($planta))       $planta = null;
    if (empty($departamento)) $departamento = null;
    if (empty($puesto))       $puesto = null;
    if (empty($noempleado))   $noempleado = null;
    $forzar = (empty($forzar)) ? 0 : 1;

    // El usuario se toma de la sesión, no del cliente.
    $usuario = null;
    if (isset($this->session->userdata['login']['user'])) {
       $data['user'] =  $this->session->userdata['login']['user'];
		$usuario=$data['user']->usuario;
		//
    }

    if (empty($usuario)) {
        echo json_encode([['Exito' => false, 'YaProcesado' => false, 'Mensaje' => 'Sesión inválida, vuelva a iniciar sesión.']]);
        return;
    }

    $error = $this->semanaInvalida($NoSemana, $anio);
    if ($error) {
        echo json_encode([['Exito' => false, 'YaProcesado' => false, 'Mensaje' => $error]]);
        return;
    }

    $this->load->model('ChecadaBiostar');
    if ($this->esGrupo($planta)) {
        echo json_encode($this->procesarTorreon($planta, $NoSemana, $anio, $departamento, $puesto, $noempleado, $usuario, $forzar));
        return;
    }
    $result = $this->ChecadaBiostar->procesar($NoSemana, $anio, $planta, $departamento, $puesto, $noempleado, $usuario, $forzar);
    echo json_encode($result);
}

/**
 * Torreón unificado: se procesa cada planta de Torreón del usuario. Sin forzar, las que ya estaban
 * procesadas se saltan y se pregunta una sola vez si se reprocesan (con forzar se reprocesan todas).
 */
private function procesarTorreon($grupo, $NoSemana, $anio, $departamento, $puesto, $noempleado, $usuario, $forzar)
{
    $plantas = $this->plantasGrupo($grupo);
    $de = self::GRUPOS[$grupo];
    if (!$plantas) return [['Exito' => false, 'YaProcesado' => false, 'Mensaje' => 'No tienes plantas de ' . $de . ' asignadas.']];
    $nombres = $this->nombresPlantas($plantas);
    $ok = []; $ya = []; $errores = [];
    foreach ($plantas as $id) {
        $r = $this->ChecadaBiostar->procesar($NoSemana, $anio, (string) $id, $departamento, $puesto, $noempleado, $usuario, $forzar);
        $info = isset($r[0]) ? $r[0] : [];
        $nombre = isset($nombres[$id]) ? $nombres[$id] : $id;
        if (!empty($info['Exito']))           $ok[] = $nombre;
        elseif (!empty($info['YaProcesado'])) $ya[] = $nombre;
        else                                  $errores[] = $nombre . ': ' . (isset($info['Mensaje']) ? $info['Mensaje'] : 'sin respuesta');
    }
    $msg = ($ok ? 'Procesadas ' . count($ok) . ' planta(s) de ' . $de . ': ' . implode(', ', $ok) . '.' : '')
         . ($errores ? "\nCon error:\n" . implode("\n", $errores) : '');
    if ($ya) {
        return [['Exito' => false, 'YaProcesado' => true,
                 'Mensaje' => trim($msg . "\n\n" . count($ya) . ' planta(s) ya estaban procesadas esta semana: ' . implode(', ', $ya)
                                  . ".\n¿Reprocesar TODAS las plantas de " . $de . "?")]];
    }
    return [['Exito' => (bool) $ok, 'YaProcesado' => false, 'Mensaje' => trim($msg) ?: 'No se procesó ninguna planta.']];
}
/**
 * La semana a procesar debe existir en ese año (1 a 52 o 53, semanas ISO como el SP) y no puede
 * ser posterior a la semana actual. Antes se procesó por error la "semana 111063" (un número de
 * empleado escrito en No Semana) y salía en el Inicio como semana del año 4154.
 */
private function semanaInvalida($NoSemana, $anio)
{
    if ($NoSemana === null || !ctype_digit((string) $NoSemana)) return 'Escribe el número de semana (1 a 53).';
    if ($anio === null || !ctype_digit((string) $anio) || (int) $anio < 2000 || (int) $anio > 2100) return 'Elige un año válido.';
    $mx = new DateTimeZone('America/Mexico_City');   // php.ini trae Europe/Berlin
    $semanas = (int) (new DateTime($anio . '-12-28', $mx))->format('W');
    if ((int) $NoSemana < 1 || (int) $NoSemana > $semanas) return 'El año ' . $anio . ' tiene ' . $semanas . ' semanas; la semana ' . $NoSemana . ' no existe.';
    $lunes = (new DateTime('now', $mx))->setISODate((int) $anio, (int) $NoSemana)->setTime(0, 0);
    $hoy = (new DateTime('now', $mx))->setTime(0, 0);
    if ($lunes > $hoy) return 'La semana ' . $NoSemana . ' de ' . $anio . ' empieza el ' . $lunes->format('d/m/Y') . ': todavía no se puede procesar una semana posterior a la actual.';
    return null;
}

public function ultimoProceso()
{
    header('Access-Control-Allow-Origin: *');
    $NoSemana = $this->input->post('NoSemana');
    $anio     = $this->input->post('anio');
    $planta   = $this->input->post('planta');

    if (empty($NoSemana)) $NoSemana = null;
    if (empty($anio))     $anio = null;
    if (empty($planta))   $planta = null;

    $this->load->model('ChecadaBiostar');
    if ($this->esGrupo($planta)) {
        // Unificado: cuántas plantas ya se procesaron y el proceso más reciente
        $plantas = $this->plantasGrupo($planta);
        $nombres = $this->nombresPlantas($plantas);
        $hechas = 0; $ultimo = null; $faltan = [];
        foreach ($plantas as $id) {
            $r = $this->ChecadaBiostar->ultimoProceso($NoSemana, $anio, (string) $id);
            $info = isset($r[0]) ? $r[0] : [];
            if (empty($info['YaProcesado'])) { $faltan[] = isset($nombres[$id]) ? $nombres[$id] : $id; continue; }
            $hechas++;
            if (!$ultimo || (string) $info['FechaUltimoProceso'] > (string) $ultimo['FechaUltimoProceso']) $ultimo = $info;
        }
        $texto = $hechas . ' de ' . count($plantas) . ' plantas de ' . self::GRUPOS[$planta] . ' procesadas'
               . ($ultimo ? '; la última por <b>' . htmlspecialchars($ultimo['UsuarioUltimoProceso']) . '</b> el <b>' . htmlspecialchars($ultimo['FechaUltimoProceso']) . '</b>' : '')
               . ($faltan ? '. Falta: ' . htmlspecialchars(implode(', ', $faltan)) : '') . '.';
        echo json_encode([['YaProcesado' => $hechas > 0, 'Texto' => $texto]]);
        return;
    }
    $result = $this->ChecadaBiostar->ultimoProceso($NoSemana, $anio, $planta);
    echo json_encode($result);
}
	function consulta()
    {       
		header('Access-Control-Allow-Origin: *'); 
        $NoSemana=$this->input->post('NoSemana');
        $anio=$this->input->post('anio');
        $planta=$this->input->post('planta');
        $departamento=$this->input->post('departamento');
        $puesto=$this->input->post('puesto');
        $noempleado=$this->input->post('noempleado');
       // echo $NoSemana.$anio.$departamento.$noempleado;
       if (empty($NoSemana)){
        $NoSemana=null;
       }if (empty($anio)){
        $anio=null;
       }if (empty($noempleado)){
        $noempleado=null;
       }if (empty($planta)){
        $planta=null;
       }if (empty($departamento)){
        $departamento=null;
       }
       if (empty($planta)){
        $planta=null;
       }
       if (empty($puesto)){
        $puesto=null;
       }
       // Torreón unificado: todas las plantas de Torreón del usuario juntas (el SP acepta '1,2,3')
       if ($this->esGrupo($planta)) {
        $plantas = $this->plantasGrupo($planta);
        if (!$plantas) { echo '[]'; return; }
        $planta = implode(',', $plantas);
       } elseif ($planta !== null && !in_array((int) $planta, array_map('intval', array_column($this->plantasUsuario(), 'id')), true)) {
        echo '[]'; return;   // solo checadas de las plantas que tiene permitidas
       } elseif ($planta === null) {
        // Sin planta: a quien tiene empresas limitadas solo se le consultan las suyas
        $this->load->model('PermisoModel');
        if ($this->PermisoModel->empresasSesion() !== null) {
            $ids = array_map('intval', array_column($this->plantasUsuario(), 'id'));
            if (!$ids) { echo '[]'; return; }
            $planta = implode(',', $ids);
        }
       }
       // print_r($NoSemana.' '.$anio.' '.$planta);
        //die();
        $this->load->model('ChecadaBiostar');
        $result = array('data' => array());
		$result =$this->ChecadaBiostar->consulta($NoSemana,$anio,$planta,$departamento,$puesto,$noempleado);
        echo json_encode($result);
    }
    



    function consultaPlanta(){

		header('Access-Control-Allow-Origin: *');
        $result = $this->plantasUsuario();
        // Solo la pantalla de checadas pide la opción "Torreón unificado" (si tiene 2 o más plantas de Torreón)
        // y "Gasolineras (unificado)" hasta arriba si puede ver las dos gasolineras
        if ($this->input->post('unificado')) {
            $todas = $result;
            if (count($this->plantasTorreon($todas)) > 1)
                array_unshift($result, array('id' => self::TORREON, 'nombre' => 'TORREÓN UNIFICADO (todas)'));
            if (count($this->plantasGasolineras($todas)) > 1)
                array_unshift($result, array('id' => self::GASOLINERAS, 'nombre' => 'GASOLINERAS (UNIFICADO)'));
        } elseif ($this->input->post('gasolineras') && count($this->plantasGasolineras($result)) > 1) {
            // Reporte Asistencia: solo el unificado de las gasolineras
            array_unshift($result, array('id' => self::GASOLINERAS, 'nombre' => 'GASOLINERAS (UNIFICADO)'));
        }
        echo json_encode($result);
    }

    const TORREON = 'TORREON';
    const GASOLINERAS = 'GASOLINERAS';
    /** Opciones "unificado" del combo de plantas => cómo se nombran en los mensajes */
    const GRUPOS = array(self::TORREON => 'Torreón', self::GASOLINERAS => 'las gasolineras');

    private function esGrupo($planta){
        return is_string($planta) && isset(self::GRUPOS[$planta]);
    }

    private function plantasGrupo($grupo){
        return $grupo === self::GASOLINERAS ? $this->plantasGasolineras() : $this->plantasTorreon();
    }

    /** Ids de las gasolineras (La Goma y Segura Flores) que puede ver el usuario. */
    private function plantasGasolineras($plantas = null){
        $permitidas = array_map('intval', array_column($plantas === null ? $this->plantasUsuario() : $plantas, 'id'));
        $gas = array_map('intval', array_column($this->db->query(
            "SELECT id FROM dbo.empresas WHERE nombre IN ('GASOLINERA_LA_GOMA', 'SEGURA_FLORES')")->result_array(), 'id'));
        return array_values(array_intersect($permitidas, $gas));
    }

    /** Empresas que el usuario puede consultar (Catálogos > Usuarios > Permisos). */
    private function plantasUsuario(){
        $this->load->model('ChecadaBiostar');
        $result = $this->ChecadaBiostar->consultaPlanta();
        if (isset($this->session->userdata['login']['user']->id)) {
            $this->load->model('PermisoModel');
            $result = $this->PermisoModel->filtrarPlantas($this->session->userdata['login']['user']->id, $result);
            $result = $this->PermisoModel->agregarEventuales($this->session->userdata['login']['user']->id, $result);
        }
        return $result;
    }

    /** Ids de las plantas de Torreón (empresas.esTorreon = 1, más EVENTUALES que checa en Torreón) que puede ver el usuario. */
    private function plantasTorreon($plantas = null){
        $this->load->model('PermisoModel');
        $permitidas = array_map('intval', array_column($plantas === null ? $this->plantasUsuario() : $plantas, 'id'));
        $torreon = array_map('intval', array_column($this->db->query(
            "SELECT id FROM dbo.empresas WHERE esTorreon = 1 OR id = ?", array(PermisoModel::EMPRESA_EVENTUALES))->result_array(), 'id'));
        return array_values(array_intersect($permitidas, $torreon));
    }

    private function nombresPlantas(array $ids){
        if (!$ids) return array();
        $r = $this->db->query("SELECT id, nombre FROM dbo.empresas WHERE id IN (" . implode(',', array_map('intval', $ids)) . ")")->result_array();
        return array_column($r, 'nombre', 'id');
    }

    // Descarga las checadas directo de los relojes Suprema (tools/RelojSync)
    function descargarReloj(){
        header('Access-Control-Allow-Origin: *');
        if (!isset($this->session->userdata['login']['user'])) {
            echo json_encode(['Exito' => false, 'Mensaje' => 'Sesión inválida, vuelva a iniciar sesión.']);
            return;
        }
        ini_set('max_execution_time', 0);

        if (!$this->puedeVerRelojes()) {
            echo json_encode(['Exito' => false, 'Mensaje' => 'La descarga de relojes solo está disponible para usuarios de Torreón con permiso de Relojes Checadores.']);
            return;
        }

        $exe = FCPATH . 'tools/RelojSync/publish/RelojSync.exe';
        if (!file_exists($exe)) {
            echo json_encode(['Exito' => false, 'Mensaje' => 'No está instalado RelojSync.exe en tools/RelojSync/publish.']);
            return;
        }

        $salida = [];
        $codigo = 0;
        exec(escapeshellarg($exe) . ' sync 2>&1', $salida, $codigo);
        echo json_encode([
            'Exito'   => $codigo === 0,
            'Mensaje' => implode("\n", $salida),
        ]);
    }

    function ActualizarChecadasNomiplus(){
        
		header('Access-Control-Allow-Origin: *');
        $this->load->model('ChecadaBiostar');
        $result = array('data' => array());
        $result =$this->ChecadaBiostar->ActualizarChecadasNomiplus();
        
        echo json_encode($result);
    }
    function consultaDepartamento(){

        $planta=$this->input->post('planta');
        header('Access-Control-Allow-Origin: *');
        $this->load->model('ChecadaBiostar');
        $result = array('data' => array());
        $result =$this->ChecadaBiostar->consultaDepartamento($planta);
        
        echo json_encode($result);
    }

    function consultaPuesto(){

        $planta=$this->input->post('planta');
		header('Access-Control-Allow-Origin: *');
        $this->load->model('ChecadaBiostar');
        $result = array('data' => array());
        $result =$this->ChecadaBiostar->consultaPuesto($planta);
        
        echo json_encode($result);
    }
    
    public function consulta_checadas()
    {
		header('Access-Control-Allow-Origin: *');
		//$empresa=$this->input->post('empresa');
		//echo json_encode($empresa);
		$this->load->model('ChecadaBiostar');
		$data['data']=$this->ChecadaBiostar->consulta();


		echo json_encode($data);
    }
	


    /** Torreón y con el permiso de Catálogos > Relojes Checadores. */
    private function puedeVerRelojes(){
        if (!$this->usuarioEsTorreon()) return false;
        $this->load->model('PermisoModel');
        return $this->PermisoModel->puedeVerRelojes();
    }

    /**
     * "Reporte diario de registros" de las gasolineras en Excel, con el formato de CrossChex:
     * por empleado y día, todas sus checadas con segundos (de lo bajado de los relojes Anviz),
     * cuántas veces checó y Working Time = suma de pares (1a-2a, 3a-4a...) en horas, como CrossChex.
     * GET: NoSemana, anio, planta (GASOLINERAS, 45 o 46).
     */
    function reporteDiario(){
        if (!isset($this->session->userdata['login']['user']) || !$this->puedeVerRelojesGasolineras()) {
            show_error('No tienes permiso para este reporte.', 403); return;
        }
        $NoSemana = (string) $this->input->get('NoSemana');
        $anio     = (string) $this->input->get('anio');
        $error = $this->semanaInvalida($NoSemana, $anio);
        if ($error) { show_error($error, 400); return; }

        $plantas = $this->plantasGasolineras();
        $planta = (string) $this->input->get('planta');
        if (ctype_digit($planta) && in_array((int) $planta, $plantas, true)) $plantas = array((int) $planta);
        $lista = implode(',', array_map('intval', $plantas));

        $mx = new DateTimeZone('America/Mexico_City');
        $lunes = (new DateTime('now', $mx))->setISODate((int) $anio, (int) $NoSemana)->setTime(0, 0);
        $domingo = (clone $lunes)->modify('+6 days');
        $desde = $lunes->format('Y-m-d');
        $hasta = (clone $lunes)->modify('+7 days')->format('Y-m-d');

        $empleados = array();   // num => [nombre, gasolinera]
        foreach ($this->db->query("SELECT CONVERT(VARCHAR(20), e.empleado_id) AS num, e.NOMBRE_COMPLETO AS nombre, x.nombre AS empresa, x.id AS idEmpresa
                FROM dbo.empleados e JOIN dbo.empresas x ON x.id = e.empresa_id
                WHERE e.empresa_id IN ($lista)")->result_array() as $e) {
            $nombre = trim(preg_replace('/\s+/', ' ', str_replace(array('/', ','), ' ', $e['nombre'])));
            $depto = ((int) $e['idEmpresa'] === 46) ? 'Segura Flores' : (((int) $e['idEmpresa'] === 45) ? 'La Goma' : $e['empresa']);
            $empleados[(int) $e['num']] = array($nombre, $depto);
        }
        // Checadas de la semana en los relojes de las gasolineras: las de sus empleados (en cualquiera de los
        // dos relojes) y los números que no existen como empleado, si checaron en un reloj de sus plantas.
        $marcas = array();   // num => 'Y-m-d' => ['H:i:s', ...]
        foreach ($this->db->query("SELECT CONVERT(VARCHAR(20), e.usuarioid) AS num, CONVERT(VARCHAR(19), e.fechahora, 120) AS fh, d.idPlanta
                FROM dbo.RelojEvento e JOIN dbo.RelojDispositivo d ON d.deviceId = e.deviceId AND d.sdk = 'AN'
                WHERE e.esChecada = 1 AND e.fechahora >= ? AND e.fechahora < ?
                ORDER BY e.usuarioid, e.fechahora", array($desde, $hasta))->result_array() as $m) {
            $num = (int) $m['num'];
            if (!isset($empleados[$num]) && !in_array((int) $m['idPlanta'], $plantas, true)) continue;
            $marcas[$num][substr($m['fh'], 0, 10)][] = substr($m['fh'], 11, 8);
        }
        // Un número que no existe en estas empresas pero sí en otra gasolinera no se muestra como "no registrado"
        $otros = array();
        if ($marcas) {
            foreach ($this->db->query("SELECT DISTINCT empleado_id FROM dbo.empleados WHERE empresa_id IN (" .
                    implode(',', array_map('intval', $this->plantasGasolineras())) . ")")->result_array() as $r) $otros[(int) $r['empleado_id']] = true;
        }

        require_once APPPATH . "/third_party/PHPExcel.php";
        $xls = new PHPExcel();
        $h = $xls->getActiveSheet();
        $h->setTitle('Semana ' . (int) $NoSemana);
        foreach (array('A' => 13, 'B' => 9, 'C' => 18, 'D' => 18, 'E' => 30, 'F' => 8, 'G' => 10) as $col => $w)
            $h->getColumnDimension($col)->setWidth($w);
        $fino = array('style' => PHPExcel_Style_Border::BORDER_THIN, 'color' => array('rgb' => '000000'));
        $todos = array('borders' => array('allborders' => $fino));

        $h->mergeCells('A1:G1')->setCellValue('A1', 'Reporte diario de registros');
        $h->getStyle('A1')->applyFromArray(array('font' => array('bold' => true, 'size' => 16),
            'alignment' => array('horizontal' => PHPExcel_Style_Alignment::HORIZONTAL_CENTER)));
        $h->mergeCells('A2:G2')->setCellValue('A2', $desde . ' hasta ' . $domingo->format('Y-m-d'));
        $h->getStyle('A2')->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_RIGHT);
        $h->setCellValue('A4', 'Fecha')->setCellValue('B4', 'Semana')->setCellValue('C4', 'Hora')
          ->setCellValue('F4', 'Veces')->setCellValue('G4', "Working\nTime");
        $h->mergeCells('C4:E4');
        $h->getStyle('A4:G4')->applyFromArray($todos + array('font' => array('bold' => true),
            'alignment' => array('horizontal' => PHPExcel_Style_Alignment::HORIZONTAL_CENTER,
                                 'vertical' => PHPExcel_Style_Alignment::VERTICAL_CENTER, 'wrap' => true)));
        $h->getStyle('C4')->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_LEFT);
        $h->getRowDimension(4)->setRowHeight(30);

        $dias = array('Lun', 'Mar', 'Mie', 'Jue', 'Vie', 'Sab', 'Dom');
        $nums = array_unique(array_merge(array_keys($empleados), array_keys($marcas)));
        sort($nums);
        $f = 5;
        foreach ($nums as $num) {
            if (!isset($empleados[$num]) && isset($otros[$num])) continue;
            list($nombre, $depto) = isset($empleados[$num]) ? $empleados[$num] : array('(No registrado en el sistema)', '');
            $h->setCellValue('A' . $f, $num)->setCellValue('B' . $f, $nombre)->setCellValue('E' . $f, $depto);
            $h->mergeCells("B$f:D$f");
            $h->getStyle("A$f:G$f")->applyFromArray(array('font' => array('bold' => true),
                'fill' => array('type' => PHPExcel_Style_Fill::FILL_SOLID, 'color' => array('rgb' => 'D9D9D9')),
                'borders' => array('top' => $fino, 'bottom' => $fino),
                'alignment' => array('horizontal' => PHPExcel_Style_Alignment::HORIZONTAL_LEFT)));
            $f++;
            $inicio = $f;
            for ($i = 0; $i < 7; $i++) {
                $dia = (clone $lunes)->modify("+$i days");
                $ts = isset($marcas[$num][$dia->format('Y-m-d')]) ? $marcas[$num][$dia->format('Y-m-d')] : array();
                sort($ts);
                $h->setCellValue('A' . $f, $dia->format('d/m/Y'))->setCellValue('B' . $f, $dias[$i])
                  ->setCellValue('C' . $f, implode(' - ', $ts));
                $h->mergeCells("C$f:E$f");
                if ($ts) {
                    $h->setCellValue('F' . $f, count($ts));
                    if (count($ts) >= 2) {
                        $seg = 0;
                        for ($k = 0; $k + 1 < count($ts); $k += 2) $seg += strtotime('2000-01-01 ' . $ts[$k + 1]) - strtotime('2000-01-01 ' . $ts[$k]);
                        $h->setCellValue('G' . $f, round($seg / 3600, 2));
                    }
                }
                $f++;
            }
            $h->getStyle("A$inicio:G" . ($f - 1))->applyFromArray($todos + array('alignment' => array(
                'horizontal' => PHPExcel_Style_Alignment::HORIZONTAL_CENTER, 'vertical' => PHPExcel_Style_Alignment::VERTICAL_CENTER)));
            $h->getStyle("C$inicio:C" . ($f - 1))->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_LEFT);
            $h->getStyle("G$inicio:G" . ($f - 1))->getNumberFormat()->setFormatCode('0.00');
        }
        if ($f === 5) $h->setCellValue('A5', 'No hay empleados ni checadas de gasolineras en esa semana.');
        $h->freezePane('A5');
        $h->getPageSetup()->setFitToWidth(1)->setFitToHeight(0)->setRowsToRepeatAtTopByStartAndEnd(4, 4);

        if (ob_get_length() !== false) @ob_clean();
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="Reporte diario de registros semana ' . (int) $NoSemana . ' ' . (int) $anio . '.xlsx"');
        header('Cache-Control: max-age=0');
        $writer = PHPExcel_IOFactory::createWriter($xls, 'Excel2007');
        $writer->save('php://output');
        exit;
    }

    /** Admin o con permiso de Catálogos > Relojes Gasolineras, y que vea alguna gasolinera. */
    private function puedeVerRelojesGasolineras(){
        $u = $this->session->userdata['login']['user'];
        if (!isset($u->id) || !$this->plantasGasolineras()) return false;
        if (isset($u->idPerfil) && (int) $u->idPerfil === 1) return true;
        $this->load->model('PermisoModel');
        return $this->PermisoModel->tieneOpcion((int) $u->id, 'RelojesGasolineras');
    }

    // Los relojes que descarga RelojSync son de Torreón: solo usuarios cuya planta tiene empresas.esTorreon = 1
    private function usuarioEsTorreon(){
        if (!isset($this->session->userdata['login']['user']->idPlanta)) return false;
        $row = $this->db->query("SELECT esTorreon FROM dbo.empresas WHERE id = ?",
                                array($this->session->userdata['login']['user']->idPlanta))->row_array();
        return $row && (int) $row['esTorreon'] === 1;
    }

}
