<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Importar/Exportar > Importar CrossCheck (assets/js/importarCrossCheck.js).
 * El reloj de la Gasolinera La Goma se descarga con el programa CrossCheck a un .xls
 * (Departamento, Nro. de usuario, Nombre, Fecha/Hora, Operación, Descripción, Dispositivo Nro., ...).
 *
 * 1) analizar: lee el archivo, lo guarda ya interpretado en application/cache/crosscheck/<token>.json
 *    y regresa las personas con su equivalencia (dbo.CrossCheckEquivalencia) si ya la tienen.
 * 2) importar: guarda las equivalencias capturadas, da de alta en la empresa a quien no exista
 *    (con el nombre y departamento del archivo) e inserta las checadas que aún no estén.
 * Los "Registro inválido" (Operación = Eliminar) no se importan. Ver sql/crosscheck_gasolinera.sql.
 * Cada persona va a la empresa de su Departamento en el archivo: "Segura Flores" -> SEGURA_FLORES,
 * cualquier otro ("La Goma") -> GASOLINERA_LA_GOMA.
 */
class importarCrossCheck extends CI_Controller {

    const EMPRESA = 'GASOLINERA_LA_GOMA';            // la de los departamentos que no están en DEPARTAMENTOS
    const DEPARTAMENTOS = array('segura flores' => 'SEGURA_FLORES');

    public function index(){
        if (!isset($this->session->userdata['login']['user']) || empty($this->session->userdata['login']['exito'])) {
            $this->load->view('login'); return;
        }
        $data = array('user' => $this->session->userdata['login']['user'], 'empresaNombre' => 'Gasolineras La Goma y Segura Flores');
        $this->load->view('header', $data);
        $this->load->view('importarCrossCheckView', $data);
        $this->load->view('footer', $data);
    }

    /** Paso 1: subir y leer el .xls. No guarda nada en la base. */
    public function analizar(){
        if (!$this->logueado()) return;
        $emps = $this->empresas();
        if (!$emps) { $this->json(array('exito' => false, 'mensaje' => 'No existen las empresas de las gasolineras.')); return; }
        if (empty($_FILES['archivo']['tmp_name']) || !is_uploaded_file($_FILES['archivo']['tmp_name'])) {
            $this->json(array('exito' => false, 'mensaje' => 'Selecciona el archivo .xls que bajaste de CrossCheck.')); return;
        }
        $ext = strtolower(pathinfo($_FILES['archivo']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, array('xls', 'xlsx', 'csv'))) { $this->json(array('exito' => false, 'mensaje' => 'El archivo debe ser .xls, .xlsx o .csv.')); return; }

        try {
            $filas = $this->leerArchivo($_FILES['archivo']['tmp_name'], $ext);
        } catch (Exception $e) {
            $this->json(array('exito' => false, 'mensaje' => $e->getMessage())); return;
        }

        foreach ($filas as &$f) $f['emp'] = $this->empresaDe($f['depto'], $emps);
        unset($f);
        $validas = array_values(array_filter($filas, function ($f) { return !$f['invalida']; }));
        if (!$validas) { $this->json(array('exito' => false, 'mensaje' => 'El archivo no trae checadas válidas.')); return; }

        // Personas del archivo (por número de reloj)
        $personas = array();
        foreach ($filas as $f) {
            $n = $f['num'];
            if (!isset($personas[$n])) $personas[$n] = array('numReloj' => $n, 'nombre' => $f['nombre'], 'departamento' => $f['depto'],
                'empresaId' => $f['emp'], 'empresa' => $emps[$f['emp']], 'checadas' => 0, 'invalidas' => 0);
            $personas[$n][$f['invalida'] ? 'invalidas' : 'checadas']++;
        }
        // Equivalencias ya guardadas
        $eq = array();
        $lista = implode(',', array_keys($emps));
        foreach ($this->db->query("SELECT empresa_id, numReloj, empleado_id FROM dbo.CrossCheckEquivalencia WHERE empresa_id IN ($lista)")->result_array() as $r)
            $eq[$r['empresa_id'] . '|' . $r['numReloj']] = $r['empleado_id'];
        // Empleados de la empresa (para mostrar a quién corresponde cada número)
        $empleados = array();
        foreach ($this->db->query("SELECT empresa_id, empleado_id, NOMBRE_COMPLETO AS nombre, ESTATUS AS estatus FROM dbo.empleados WHERE empresa_id IN ($lista)")->result_array() as $r)
            $empleados[$r['empresa_id'] . '|' . $r['empleado_id']] = array('nombre' => $r['nombre'], 'estatus' => $r['estatus']);

        foreach ($personas as $n => &$p) { $k = $p['empresaId'] . '|' . $n; $p['empleado_id'] = isset($eq[$k]) ? $eq[$k] : ''; }
        unset($p);
        usort($personas, function ($a, $b) { return strnatcmp($a['numReloj'], $b['numReloj']); });

        $fechas = array_column($validas, 'fechahora');
        $dir = $this->dirTemporal();
        $token = bin2hex(random_bytes(8));
        file_put_contents($dir . $token . '.json', json_encode(array('archivo' => $_FILES['archivo']['name'], 'filas' => $validas), JSON_UNESCAPED_UNICODE));
        $this->limpiarTemporales($dir);

        $this->json(array('exito' => true, 'token' => $token, 'archivo' => $_FILES['archivo']['name'],
            'total' => count($filas), 'validas' => count($validas), 'invalidas' => count($filas) - count($validas),
            'desde' => min($fechas), 'hasta' => max($fechas),
            'personas' => $personas, 'empleados' => $empleados));
    }

    /** Paso 2: guardar equivalencias, dar de alta a quien falte e insertar las checadas. */
    public function importar(){
        if (!$this->logueado()) return;
        $token = preg_replace('/[^a-f0-9]/', '', (string) $this->input->post('token'));
        $ruta = $this->dirTemporal() . $token . '.json';
        if ($token === '' || !is_file($ruta)) { $this->json(array('exito' => false, 'mensaje' => 'Vuelve a subir el archivo (la vista previa ya expiró).')); return; }
        $datos = json_decode(file_get_contents($ruta), true);
        $emps = $this->empresas();

        $mapa = $this->input->post('mapa');   // numReloj => empleado_id
        if (!is_array($mapa)) $mapa = array();
        $limpio = array();
        foreach ($mapa as $numReloj => $num) {
            $numReloj = trim((string) $numReloj);
            $num = trim((string) $num);
            if ($num === '') continue;
            if (!preg_match('/^\d{1,10}$/', $num)) { $this->json(array('exito' => false, 'mensaje' => 'El número de empleado de ' . $numReloj . ' debe ser solo dígitos.')); return; }
            $limpio[$numReloj] = $num;
        }
        if (!$limpio) { $this->json(array('exito' => false, 'mensaje' => 'Captura el número de empleado de al menos una persona.')); return; }

        // Nombre/departamento del archivo por número de reloj
        $info = array();
        foreach ($datos['filas'] as $f) if (!isset($info[$f['num']])) $info[$f['num']] = $f;
        $empDe = array();   // numReloj => empresa_id
        $usados = array();
        foreach ($limpio as $numReloj => $num) {
            $e = isset($info[$numReloj]) ? (int) $info[$numReloj]['emp'] : 0;
            if (!isset($emps[$e])) { $this->json(array('exito' => false, 'mensaje' => 'Vuelve a subir el archivo.')); return; }
            if (isset($usados[$e . '|' . $num])) { $this->json(array('exito' => false, 'mensaje' => 'El número de empleado ' . $num . ' está asignado a dos personas de ' . $emps[$e] . '.')); return; }
            $usados[$e . '|' . $num] = true;
            $empDe[$numReloj] = $e;
        }

        $u = $this->session->userdata('login')['user'];
        $usuario = isset($u->usuario) ? $u->usuario : '';
        $altas = 0;

        $this->db->trans_start();
        foreach ($limpio as $numReloj => $num) {
            $emp = $empDe[$numReloj];
            $nombreReloj = isset($info[$numReloj]) ? $info[$numReloj]['nombre'] : null;
            $this->db->query("IF EXISTS (SELECT 1 FROM dbo.CrossCheckEquivalencia WHERE empresa_id = ? AND numReloj = ?)
                                  UPDATE dbo.CrossCheckEquivalencia SET empleado_id = ?, nombreReloj = ?, fechaModifico = GETDATE(), usuarioModifico = ?
                                   WHERE empresa_id = ? AND numReloj = ?
                              ELSE
                                  INSERT INTO dbo.CrossCheckEquivalencia (empresa_id, numReloj, empleado_id, nombreReloj, usuarioModifico) VALUES (?, ?, ?, ?, ?)",
                array($emp, $numReloj, $num, $nombreReloj, $usuario, $emp, $numReloj, $emp, $numReloj, $num, $nombreReloj, $usuario));

            $existe = $this->db->query("SELECT COUNT(*) AS n FROM dbo.empleados WHERE empresa_id = ? AND empleado_id = ?", array($emp, $num))->row_array();
            if (!(int) $existe['n'] && isset($info[$numReloj])) {
                $nom = $this->partirNombre($info[$numReloj]['nombre']);
                $this->db->insert('empleados', array(
                    'empresa_id' => $emp, 'empleado_id' => $num, 'NUMERO' => $num, 'NO_BYTE' => 0,
                    'NOMBRE_COMPLETO' => $nom['paterno'] . '/' . $nom['materno'] . ',' . $nom['nombres'],
                    'APELLIDO_PATERNO' => $nom['paterno'], 'APELLIDO_MATERNO' => $nom['materno'], 'NOMBRES' => $nom['nombres'],
                    'NOMBRE_DEPARTAMENTO' => $info[$numReloj]['depto'] !== '' ? mb_strtoupper($info[$numReloj]['depto'], 'UTF-8') : null,
                    'ESTATUS' => 'A'));
                $altas++;
            }
        }

        // Checadas: solo de quien tiene número; sin duplicar las que ya estén (mismo empleado, minuto y planta)
        $vistas = array();
        $porInsertar = array();
        $sinNumero = 0;
        foreach ($datos['filas'] as $f) {
            if (!isset($limpio[$f['num']])) { $sinNumero++; continue; }
            $num = $limpio[$f['num']];
            $fh = substr($f['fechahora'], 0, 16) . ':00';
            $clave = $empDe[$f['num']] . '|' . $num . '|' . $fh;
            if (isset($vistas[$clave])) continue;
            $vistas[$clave] = true;
            $porInsertar[] = array($num, $fh, 'CROSSCHECK ' . $f['dispositivo'], $empDe[$f['num']]);
        }
        $insertadas = 0;
        foreach (array_chunk($porInsertar, 300) as $bloque) {
            $valores = array(); $p = array();
            foreach ($bloque as $b) { $valores[] = '(?, ?, ?, ?)'; array_push($p, $b[0], $b[1], $b[2], $b[3]); }
            $desde = "FROM (SELECT num, CAST(fh AS SMALLDATETIME) AS fh, reloj, CAST(emp AS INT) AS emp FROM (VALUES " . implode(',', $valores) . ") x(num, fh, reloj, emp)) v
                 WHERE NOT EXISTS (SELECT 1 FROM dbo.checadas c
                                    WHERE c.idPlanta = v.emp AND c.usuarioid_norm = v.num COLLATE SQL_Latin1_General_CP1_CI_AS AND c.fechahora = v.fh)";
            // affected_rows() no sirve aquí (el trigger de checadas regresa un SELECT): se cuentan antes
            $n = $this->db->query("SELECT COUNT(*) AS n " . $desde, $p)->row_array();
            $insertadas += (int) $n['n'];
            $this->db->query(
                "INSERT INTO dbo.checadas (usuarioid, dia_id, fechahora, fecha, hora, reloj, fechaSubida, idPlanta)
                 SELECT v.num, CAST(DATEPART(weekday, v.fh) + @@DATEFIRST - 1 AS INT) % 7, v.fh, CAST(v.fh AS DATE), CAST(v.fh AS TIME(0)), v.reloj, GETDATE(), v.emp "
                 . $desde, $p);
        }
        $this->db->trans_complete();
        if (!$this->db->trans_status()) { $this->json(array('exito' => false, 'mensaje' => 'No se pudo importar; no se guardó nada.')); return; }

        $yaEstaban = count($porInsertar) - $insertadas;
        $this->json(array('exito' => true, 'mensaje' =>
            'Se importaron ' . $insertadas . ' checada(s)' . ($yaEstaban ? ' (' . $yaEstaban . ' ya estaban)' : '') . '.'
            . ($altas ? ' Se dieron de alta ' . $altas . ' empleado(s) en las gasolineras.' : '')
            . ($sinNumero ? ' Se omitieron ' . $sinNumero . ' checada(s) de personas sin número de empleado.' : '')
            . ' Para que salgan en el reporte, asígnales horario y procesa la semana.'));
    }

    /** Lee el archivo y regresa [{num, nombre, depto, fechahora 'Y-m-d H:i:s', dispositivo, invalida}]. */
    private function leerArchivo($tmp, $ext){
        require_once APPPATH . 'third_party/PHPExcel.php';
        $tipo = $ext === 'csv' ? 'CSV' : PHPExcel_IOFactory::identify($tmp);
        $hoja = PHPExcel_IOFactory::createReader($tipo)->load($tmp)->getActiveSheet();
        $datos = $hoja->toArray(null, false, false, false);
        if (count($datos) < 2) throw new Exception('El archivo está vacío.');

        $norm = function ($s) {
            $s = mb_strtolower(trim((string) $s), 'UTF-8');
            return strtr($s, array('á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n'));
        };
        $col = array();
        foreach ($datos[0] as $i => $h) $col[$norm($h)] = $i;
        $buscar = function ($nombres) use ($col) { foreach ($nombres as $n) if (isset($col[$n])) return $col[$n]; return null; };
        $cNum   = $buscar(array('nro. de usuario', 'id de usuario'));
        $cFecha = $buscar(array('fecha/hora'));
        $cNom   = $buscar(array('nombre'));
        $cDepto = $buscar(array('departamento'));
        $cDesc  = $buscar(array('descripcion de la exepcion', 'descripcion de la excepcion'));
        $cOper  = $buscar(array('operacion'));
        $cDisp  = $buscar(array('dispositivo nro.'));
        if ($cNum === null || $cFecha === null)
            throw new Exception('No es un archivo de CrossCheck: faltan las columnas "Nro. de usuario" y "Fecha/Hora".');

        $filas = array();
        $limite = date('Y-m-d H:i:s', strtotime('+10 minutes'));
        foreach (array_slice($datos, 1) as $r) {
            $num = trim((string) $r[$cNum]);
            $fh = $r[$cFecha];
            if ($num === '' || $fh === null || $fh === '') continue;
            if (is_numeric($fh)) $fh = date('Y-m-d H:i:s', PHPExcel_Shared_Date::ExcelToPHP($fh));
            else {
                $t = strtotime(str_replace('/', '-', trim($fh)));
                if ($t === false) continue;
                $fh = date('Y-m-d H:i:s', $t);
            }
            if ($fh > $limite) continue;   // ninguna checada puede ser del futuro
            $desc = $cDesc !== null ? $norm($r[$cDesc]) : '';
            $oper = $cOper !== null ? $norm($r[$cOper]) : '';
            $filas[] = array(
                'num' => $num,
                'nombre' => $cNom !== null ? trim(preg_replace('/\s+/u', ' ', (string) $r[$cNom])) : '',
                'depto' => $cDepto !== null ? trim((string) $r[$cDepto]) : '',
                'fechahora' => $fh,
                'dispositivo' => $cDisp !== null ? trim((string) $r[$cDisp]) : '',
                'invalida' => strpos($desc, 'invalido') !== false || $oper === 'eliminar');
        }
        if (!$filas) throw new Exception('El archivo no trae checadas.');
        return $filas;
    }

    /** "ALVARADO DE LA RIVA RUBI ALEJANDRA" -> ALVARADO / DE LA RIVA / RUBI ALEJANDRA (CrossCheck pone apellidos primero). */
    private function partirNombre($nombre){
        $t = preg_split('/\s+/u', mb_strtoupper(trim($nombre), 'UTF-8'));
        $particulas = array('DE', 'DEL', 'LA', 'LAS', 'LOS', 'Y', 'VAN', 'VON', 'MC');
        $apellido = function () use (&$t, $particulas) {
            $a = array();
            while ($t) { $x = array_shift($t); $a[] = $x; if (!in_array($x, $particulas)) break; }
            return implode(' ', $a);
        };
        $paterno = $apellido();
        $materno = count($t) >= 2 ? $apellido() : '';
        return array('paterno' => mb_substr($paterno, 0, 60, 'UTF-8'), 'materno' => mb_substr($materno, 0, 60, 'UTF-8'),
                     'nombres' => mb_substr(implode(' ', $t), 0, 80, 'UTF-8'));
    }

    private function dirTemporal(){
        $dir = APPPATH . 'cache/crosscheck/';
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        return $dir;
    }

    private function limpiarTemporales($dir){
        foreach (glob($dir . '*.json') ?: array() as $f) if (filemtime($f) < time() - 86400) @unlink($f);
    }

    private function logueado(){
        if (!empty($this->session->userdata['login']['exito'])) return true;
        $this->json(array('exito' => false, 'mensaje' => 'Tu sesión terminó; vuelve a entrar.'));
        return false;
    }

    /** id => etiqueta de las empresas de las gasolineras (la primera es la de por omisión). */
    private function empresas(){
        $res = array();
        foreach (array_merge(array(self::EMPRESA), array_values(self::DEPARTAMENTOS)) as $nombre) {
            $r = $this->db->query("SELECT id FROM dbo.empresas WHERE nombre = ?", array($nombre))->row_array();
            if ($r) $res[(int) $r['id']] = ucwords(strtolower(str_replace(array('GASOLINERA_', '_'), array('', ' '), $nombre)));
        }
        return $res;
    }

    /** Empresa según el Departamento del archivo (sin acentos ni mayúsculas). */
    private function empresaDe($depto, $emps){
        $d = mb_strtolower(trim($depto), 'UTF-8');
        foreach (self::DEPARTAMENTOS as $dep => $nombre) {
            if ($d !== $dep) continue;
            $r = $this->db->query("SELECT id FROM dbo.empresas WHERE nombre = ?", array($nombre))->row_array();
            if ($r && isset($emps[(int) $r['id']])) return (int) $r['id'];
        }
        return (int) key($emps);
    }

    private function json($d){
        $this->output->set_content_type('application/json')->set_output(json_encode($d, JSON_UNESCAPED_UNICODE));
    }
}
