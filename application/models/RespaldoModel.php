<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Respaldos automáticos (application/sql/respaldos.sql y respaldos_job.sql).
 * Los ejecuta el job "Nominas - Respaldos" de SQL Server Agent cada 15 minutos;
 * aquí solo se configuran, se consultan y se piden manualmente.
 */
class RespaldoModel extends CI_Model {

    const JOB = 'Nominas - Respaldos';

    function __construct(){
        parent::__construct();
        // BACKUP manda mensajes informativos ("Processed N pages..."); sin esto sqlsrv los toma como error
        if (function_exists('sqlsrv_configure')) sqlsrv_configure('WarningsReturnAsErrors', 0);
    }

    /** Configuración por tipo con el último respaldo correcto de cada uno. */
    public function config(){
        $sql = "SELECT c.tipo, c.descripcion, c.activo, c.hora, c.cadaMinutos, c.retencionDias, c.diasExportar, c.solicitado,
                       CONVERT(VARCHAR(19), u.fin, 120) AS ultimoOk,
                       u.tamanoBytes AS ultimoTamano,
                       (SELECT COUNT(*) FROM dbo.RespaldoLog l WHERE l.tipo = c.tipo AND l.estado = 'OK') AS archivos,
                       (SELECT SUM(l.tamanoBytes) FROM dbo.RespaldoLog l WHERE l.tipo = c.tipo AND l.estado = 'OK') AS espacioBytes,
                       (SELECT TOP 1 l.estado FROM dbo.RespaldoLog l WHERE l.tipo = c.tipo AND l.estado <> 'SOLICITADO' ORDER BY l.id DESC) AS ultimoEstado
                FROM dbo.RespaldoConfig c
                OUTER APPLY (SELECT TOP 1 l.fin, l.tamanoBytes FROM dbo.RespaldoLog l
                             WHERE l.tipo = c.tipo AND l.estado = 'OK' ORDER BY l.fin DESC) u
                ORDER BY CASE c.tipo WHEN 'BASE' THEN 1 WHEN 'LOG' THEN 2 WHEN 'CHECADAS' THEN 3 ELSE 4 END";
        return $this->db->query($sql)->result_array();
    }

    public function guardarConfig($tipo, $d){
        $sql = "UPDATE dbo.RespaldoConfig
                SET activo = ?, hora = ?, cadaMinutos = ?, retencionDias = ?, diasExportar = ?
                WHERE tipo = ?";
        return $this->db->query($sql, array($d['activo'], $d['hora'], $d['cadaMinutos'], $d['retencionDias'], $d['diasExportar'], $tipo));
    }

    public function historial($tipo, $dias){
        $sql = "SELECT TOP 500 id, tipo, estado, origen, archivo, archivo2, tamanoBytes, registros, mensaje,
                       CONVERT(VARCHAR(19), inicio, 120) AS inicio,
                       CONVERT(VARCHAR(19), fin, 120) AS fin,
                       DATEDIFF(SECOND, inicio, ISNULL(fin, GETDATE())) AS segundos
                FROM dbo.RespaldoLog
                WHERE (? = '' OR tipo = ?) AND inicio >= DATEADD(DAY, -?, GETDATE()) AND estado <> 'SOLICITADO'
                ORDER BY id DESC";
        return $this->db->query($sql, array($tipo, $tipo, (int) $dias))->result_array();
    }

    /** Estado del job, tamaño del log y espacio libre en el servidor. */
    public function estado(){
        $job = $this->db->query(
            "SELECT TOP 1 j.enabled,
                    CASE WHEN s.next_run_date > 0 THEN CONVERT(VARCHAR(19),
                        msdb.dbo.agent_datetime(s.next_run_date, s.next_run_time), 120) END AS siguiente,
                    (SELECT TOP 1 CONVERT(VARCHAR(19), msdb.dbo.agent_datetime(h.run_date, h.run_time), 120)
                     FROM msdb.dbo.sysjobhistory h WHERE h.job_id = j.job_id AND h.step_id = 0
                     ORDER BY h.instance_id DESC) AS ultimaCorrida,
                    (SELECT TOP 1 h.run_status FROM msdb.dbo.sysjobhistory h
                     WHERE h.job_id = j.job_id AND h.step_id = 0 ORDER BY h.instance_id DESC) AS ultimoResultado
             FROM msdb.dbo.sysjobs j
             LEFT JOIN msdb.dbo.sysjobschedules s ON s.job_id = j.job_id
             WHERE j.name = ?", array(self::JOB))->row_array();

        $log = $this->db->query(
            "SELECT CAST(total_log_size_in_bytes / 1048576.0 AS INT) AS logMB,
                    CAST(used_log_space_in_bytes / 1048576.0 AS INT) AS logUsadoMB
             FROM sys.dm_db_log_space_usage")->row_array();

        $disco = $this->db->query(
            "SELECT TOP 1 CAST(available_bytes / 1073741824.0 AS DECIMAL(10,1)) AS libreGB,
                          CAST(total_bytes / 1073741824.0 AS DECIMAL(10,1)) AS totalGB,
                          volume_mount_point AS unidad
             FROM sys.master_files f
             CROSS APPLY sys.dm_os_volume_stats(f.database_id, f.file_id)
             WHERE f.database_id = DB_ID('Nominas')")->row_array();

        $carpeta = $this->db->query("SELECT dbo.RespaldoCarpeta('') AS carpeta")->row_array();

        return array('job' => $job, 'log' => $log, 'disco' => $disco,
                     'carpeta' => $carpeta ? rtrim($carpeta['carpeta'], '\\') : '',
                     'destinos' => $this->destinos());
    }

    /** Carpeta principal (ruta vacía = la predeterminada) y copias adicionales (hasta 3). */
    public function destinos(){
        $filas = $this->db->query(
            "SELECT orden, ISNULL(ruta, '') AS ruta, activo, tipo, servicio, CASE WHEN NULLIF(sas, N'') IS NULL THEN 0 ELSE 1 END AS tieneSas,
                    CONVERT(NVARCHAR(300), SERVERPROPERTY('InstanceDefaultBackupPath')) + N'\\Nominas' AS predeterminada
             FROM dbo.RespaldoDestino ORDER BY orden")->result_array();
        // el token SAS nunca se manda a la página, solo si ya hay uno guardado
        $d = array('ruta1' => '', 'copias' => array(),
                   'predeterminada' => $this->db->query("SELECT CONVERT(NVARCHAR(300), SERVERPROPERTY('InstanceDefaultBackupPath')) + N'\\Nominas' AS p")->row()->p);
        foreach ($filas as $f) {
            if ($f['orden'] == 1) { $d['ruta1'] = $f['ruta']; continue; }
            $d['copias'][] = array('servicio' => $f['servicio'], 'ruta' => $f['ruta'], 'tieneSas' => (int) $f['tieneSas']);
        }
        return $d;
    }

    /**
     * Prueba que SQL Server pueda escribir en la carpeta (dbo.RespaldoProbarCarpeta).
     * Devuelve null si está bien o el mensaje de error.
     */
    public function probarCarpeta($ruta){
        $debug = $this->db->db_debug;
        $this->db->db_debug = FALSE;
        $q = $this->db->query("EXEC dbo.RespaldoProbarCarpeta ?", array($ruta));
        $error = $q ? null : $this->db->error();
        $this->db->db_debug = $debug;
        if (!$error) return null;
        // quita el prefijo del driver: [Microsoft][ODBC Driver 17 for SQL Server][SQL Server]
        $msg = preg_replace('/^(\[[^\]]*\])+/', '', $error['message']);
        if (strpos($msg, 'Invalid Parameter') !== false) {
            $msg = 'No se pudo entrar a ' . $ruta . ' desde el servidor de SQL. Si es carpeta de red, revisa el nombre del equipo y que esté compartida.';
        } elseif (strpos($msg, 'xp_create_subdir') !== false) {
            $msg = 'No se pudo crear la carpeta ' . $ruta . ' en el servidor de SQL: ' . preg_replace("/^.*returned error \d+, '(.*)'.*$/s", '$1', $msg);
        }
        return $msg;
    }

    /** Prueba la copia en la nube (dbo.RespaldoProbarNube). Devuelve null si está bien o el mensaje de error. */
    public function probarNube($url, $sas){
        $debug = $this->db->db_debug;
        $this->db->db_debug = FALSE;
        $q = $this->db->query("EXEC dbo.RespaldoProbarNube ?, ?", array($url, $sas));
        $error = $q ? null : $this->db->error();
        $this->db->db_debug = $debug;
        return $error ? preg_replace('/^(\[[^\]]*\])+/', '', $error['message']) : null;
    }

    /** Token SAS guardado (para no pedirlo otra vez al cambiar otra cosa). */
    public function sasGuardado($url){
        $f = $this->db->query("SELECT TOP 1 sas FROM dbo.RespaldoDestino WHERE orden > 1 AND tipo = 'NUBE' AND ruta = ?", array($url))->row_array();
        return $f ? (string) $f['sas'] : '';
    }

    /** $copias: [['servicio' => ..., 'ruta' => ..., 'sas' => ...], ...] (máximo 3). */
    public function guardarDestinos($ruta1, $copias){
        $this->db->trans_start();
        $this->db->query("UPDATE dbo.RespaldoDestino SET ruta = ?, activo = 1 WHERE orden = 1", array($ruta1 === '' ? null : $ruta1));
        $this->db->query("DELETE FROM dbo.RespaldoDestino WHERE orden > 1");
        foreach (array_values($copias) as $i => $c) {
            $this->db->query("INSERT INTO dbo.RespaldoDestino (orden, ruta, activo, tipo, servicio, sas) VALUES (?, ?, 1, ?, ?, ?)",
                array($i + 2, $c['ruta'], $c['servicio'] === 'AZURE' ? 'NUBE' : 'CARPETA', $c['servicio'],
                      $c['servicio'] === 'AZURE' ? $c['sas'] : null));
        }
        $this->db->trans_complete();
    }

    /** BASE y LOG se hacen en el momento; CHECADAS se pide al job (paso PowerShell); CODIGO lo arma PHP; ROSTROS en segundo plano. */
    public function respaldarAhora($tipo, $usuario){
        $origen = substr('Manual (' . $usuario . ')', 0, 60);
        if ($tipo === 'CODIGO') return $this->respaldoCodigo($origen);
        if ($tipo === 'ROSTROS') return $this->lanzarRostros($origen);
        if ($tipo === 'EQUIPO') {   // lo arma EDGAR (tiene la VM, la VPN y Tailscale): se le pide y lo hace en minutos
            if ($this->db->query("SELECT 1 AS x FROM dbo.RespaldoLog WHERE tipo = 'EQUIPO' AND estado IN ('SOLICITADO', 'EN PROCESO') AND inicio >= DATEADD(HOUR, -2, GETDATE())")->row())
                return array('exito' => false, 'mensaje' => 'Ya hay un respaldo de equipos y conexiones pedido o en proceso.');
            $this->db->query("INSERT INTO dbo.RespaldoLog (tipo, estado, origen) VALUES ('EQUIPO', 'SOLICITADO', ?)", array($origen));
            return array('exito' => true, 'mensaje' => 'Se pidió el respaldo; la computadora EDGAR lo hace en los próximos 15 minutos y aparece en el historial.');
        }
        if ($tipo === 'CHECADAS') {
            $this->db->query("INSERT INTO dbo.RespaldoLog (tipo, estado, origen) VALUES ('CHECADAS', 'SOLICITADO', ?)", array($origen));
            $this->db->query("UPDATE dbo.RespaldoConfig SET solicitado = 1 WHERE tipo = 'CHECADAS'");
            $this->db->query("EXEC msdb.dbo.sp_start_job @job_name = ?, @step_name = N'Checadas'", array(self::JOB));
            return array('exito' => true, 'mensaje' => 'Se pidió el respaldo de checadas; en unos segundos aparece en el historial.');
        }
        $this->db->query("EXEC dbo.EjecutaRespaldos @forzar = ?, @origen = ?", array($tipo, $origen));
        $ult = $this->db->query("SELECT TOP 1 estado, mensaje FROM dbo.RespaldoLog WHERE tipo = ? ORDER BY id DESC", array($tipo))->row_array();
        $ok = $ult && $ult['estado'] === 'OK';
        return array('exito' => $ok, 'mensaje' => $ok ? 'Respaldo terminado.' : ('El respaldo falló: ' . ($ult ? $ult['mensaje'] : '')));
    }

    /**
     * ZIP de checadas: se guarda en NominasRespaldos.dbo.ArchivoChecadas (la cuenta de
     * SQL Agent no puede escribir en la carpeta de respaldos). Llega en base64 porque el
     * driver sqlsrv no maneja bien binarios grandes.
     */
    // ---------------- Código del sistema (application/sql/respaldo_codigo.sql) ----------------

    /** Carpetas del proyecto que no van en el ZIP (rutas relativas, en minúsculas). */
    private $fueraDelZip = array('.git', 'uploads', '~', 'user_guide', 'tools/relojsync/bin', 'tools/relojsync/obj', 'tools/relojsync/publish');

    /**
     * Arma un ZIP con el código del sistema (FCPATH) y lo guarda en NominasRespaldos.dbo.ArchivoCodigo,
     * registrado en RespaldoLog (tipo CODIGO). Borra los de más días que los configurados.
     */
    public function respaldoCodigo($origen){
        ini_set('max_execution_time', 0);
        ignore_user_abort(true);
        $id = (int) $this->db->query(
            "DECLARE @t TABLE (id INT); SET NOCOUNT ON;
             INSERT INTO dbo.RespaldoLog (tipo, estado, origen) OUTPUT INSERTED.id INTO @t VALUES ('CODIGO', 'EN PROCESO', ?);
             SELECT id FROM @t", array($origen))->row()->id;
        $sello  = (new DateTime('now', new DateTimeZone('America/Mexico_City')))->format('Ymd_Hi');   // php.ini trae Europe/Berlin
        $nombre = 'Codigo_nomina_' . $sello . '.zip';
        $zipRuta = rtrim(sys_get_temp_dir(), '\\/') . DIRECTORY_SEPARATOR . $nombre;
        try {
            $base = rtrim(str_replace('\\', '/', realpath(FCPATH)), '/');
            $zip = new ZipArchive();
            if ($zip->open($zipRuta, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new Exception('No se pudo crear el ZIP en ' . $zipRuta);
            $archivos = 0; $omitidos = 0;
            $it = new RecursiveIteratorIterator(
                new RecursiveCallbackFilterIterator(
                    new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS | FilesystemIterator::UNIX_PATHS),
                    function ($f) use ($base) {
                        $rel = strtolower(substr(str_replace('\\', '/', $f->getPathname()), strlen($base) + 1));
                        return !in_array($rel, $this->fueraDelZip, true);
                    }),
                RecursiveIteratorIterator::LEAVES_ONLY);
            foreach ($it as $f) {
                if (!$f->isFile()) continue;
                $rel = substr(str_replace('\\', '/', $f->getPathname()), strlen($base) + 1);
                if ($f->isReadable() && $zip->addFile($f->getPathname(), 'nomina/' . $rel)) $archivos++; else $omitidos++;
            }
            if (!$zip->close()) throw new Exception('No se pudo cerrar el ZIP.');
            $tamano = filesize($zipRuta);

            // El binario va como flujo (stream) para no cargar todo el ZIP en memoria
            $fh = fopen($zipRuta, 'rb');
            $ok = sqlsrv_query($this->db->conn_id,
                "INSERT INTO NominasRespaldos.dbo.ArchivoCodigo (idRespaldo, nombre, datos) VALUES (?, ?, ?)",
                array($id, $nombre, array($fh, SQLSRV_PARAM_IN, SQLSRV_PHPTYPE_STREAM(SQLSRV_ENC_BINARY), SQLSRV_SQLTYPE_VARBINARY('max'))));
            fclose($fh);
            if ($ok === false) {
                $e = sqlsrv_errors();
                throw new Exception('No se pudo guardar el ZIP en NominasRespaldos: ' . ($e ? $e[0]['message'] : ''));
            }
            $borrados = $this->limpiarCodigo();
            $mensaje = 'Archivos: ' . $archivos . ($omitidos ? ', no se pudieron leer: ' . $omitidos : '')
                     . '. Sin .git, uploads ni lo compilado de RelojSync.' . ($borrados ? ' Se borraron ' . $borrados . ' respaldo(s) viejo(s).' : '');
            $this->db->query("UPDATE dbo.RespaldoLog SET estado = 'OK', fin = GETDATE(), archivo = ?, tamanoBytes = ?, registros = ?, mensaje = ? WHERE id = ?",
                array('NominasRespaldos: ' . $nombre, $tamano, $archivos, $mensaje, $id));
            return array('exito' => true, 'mensaje' => 'Respaldo del código terminado: ' . $archivos . ' archivos, ' . round($tamano / 1048576, 1) . ' MB.');
        } catch (Exception $e) {
            $this->db->query("UPDATE dbo.RespaldoLog SET estado = 'ERROR', fin = GETDATE(), mensaje = ? WHERE id = ?", array(substr($e->getMessage(), 0, 4000), $id));
            return array('exito' => false, 'mensaje' => 'El respaldo del código falló: ' . $e->getMessage());
        } finally {
            if (is_file($zipRuta)) @unlink($zipRuta);
        }
    }

    /** Borra los ZIP de código más viejos que los días a guardar. */
    private function limpiarCodigo(){
        $r = $this->db->query(
            "DECLARE @dias INT = (SELECT retencionDias FROM dbo.RespaldoConfig WHERE tipo = 'CODIGO');
             DECLARE @b TABLE (id INT); SET NOCOUNT ON;
             DELETE a OUTPUT DELETED.idRespaldo INTO @b
               FROM NominasRespaldos.dbo.ArchivoCodigo a
              WHERE a.fecha < DATEADD(DAY, -ISNULL(@dias, 15), GETDATE());
             UPDATE l SET estado = 'BORRADO' FROM dbo.RespaldoLog l JOIN @b b ON b.id = l.id;
             SELECT COUNT(*) AS n FROM @b")->row();
        return $r ? (int) $r->n : 0;
    }

    /** Lo usa la tarea programada: true si está activo, ya pasó la hora de hoy y hoy no se ha hecho. */
    public function tocaCodigo(){
        $r = $this->db->query(
            "SELECT CASE WHEN c.activo = 1 AND CONVERT(CHAR(5), GETDATE(), 108) >= ISNULL(c.hora, '22:00')
                          AND NOT EXISTS (SELECT 1 FROM dbo.RespaldoLog l WHERE l.tipo = 'CODIGO' AND l.estado IN ('OK', 'EN PROCESO')
                                          AND l.inicio >= CONVERT(DATE, GETDATE()))
                         THEN 1 ELSE 0 END AS toca
             FROM dbo.RespaldoConfig c WHERE c.tipo = 'CODIGO'")->row();
        return $r && (int) $r->toca === 1;
    }

    // ---------------- Equipos y conexiones (application/sql/respaldo_equipo.sql) ----------------

    const VM_NOMBRE  = 'WINDOWS 10';
    const VBOXMANAGE = 'C:\\Program Files\\Oracle\\VirtualBox\\VBoxManage.exe';

    /** Tareas de Windows del sistema o de programas comerciales: esas no se respaldan. */
    private $tareasAjenas = '/^\\\\(Microsoft|OneDrive|Adobe|Corel|Opera|Google|Zoom|MEGA|IObit|Git for Windows|EqualizerAPO|PlatformExperiences|User_Feed|SoftLanding|CreateExplorerShell|NvTm|NVIDIA|Intel|Dropbox|CCleaner|Avast|AVG)/i';

    /** Extensiones de archivos de configuración/scripts que se toman de C:\herramientas. */
    private $extEquipo = array('ps1', 'psm1', 'bat', 'cmd', 'vbs', 'py', 'json', 'txt', 'cs', 'csproj', 'sln', 'ini', 'config', 'xml', 'ovpn', 'conf', 'md', 'reg', 'sql', 'php', 'flag');

    /** Tablas de configuración que van en JSON (las que no existan se saltan). */
    private $tablasEquipo = array('RelojDispositivo', 'ConfigSistema', 'RespaldoConfig', 'RespaldoDestino', 'empresas', 'MicrosipEmpresa', 'MenuOpcion');

    /**
     * Arma el ZIP mensual con la preparación de EDGAR, de la máquina virtual y la configuración de SQL,
     * y lo guarda en NominasRespaldos.dbo.ArchivoEquipo (RespaldoLog tipo EQUIPO). Debe correr en EDGAR
     * (tarea "Nominas - Respaldo equipo"): es la que tiene la VM, OpenVPN y Tailscale.
     * $idLog: el RespaldoLog SOLICITADO desde la web, si lo hay.
     */
    public function respaldoEquipo($origen, $idLog = 0){
        ini_set('max_execution_time', 0);
        ignore_user_abort(true);
        if ($idLog) {
            $id = (int) $idLog;
            $this->db->query("UPDATE dbo.RespaldoLog SET estado = 'EN PROCESO', inicio = GETDATE() WHERE id = ?", array($id));
        } else {
            $id = (int) $this->db->query(
                "DECLARE @t TABLE (id INT); SET NOCOUNT ON;
                 INSERT INTO dbo.RespaldoLog (tipo, estado, origen) OUTPUT INSERTED.id INTO @t VALUES ('EQUIPO', 'EN PROCESO', ?);
                 SELECT id FROM @t", array(substr($origen, 0, 60)))->row()->id;
        }
        $tz = new DateTimeZone('America/Mexico_City');   // php.ini trae Europe/Berlin
        $sello  = (new DateTime('now', $tz))->format('Ymd_Hi');
        $nombre = 'Equipo_conexiones_' . $sello . '.zip';
        $temp   = rtrim(sys_get_temp_dir(), '\\/') . DIRECTORY_SEPARATOR;
        $zipRuta = $temp . $nombre;
        $avisos = array();
        try {
            $zip = new ZipArchive();
            if ($zip->open($zipRuta, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new Exception('No se pudo crear el ZIP en ' . $zipRuta);
            $equipo = strtoupper(gethostname());
            $p = $equipo . '/';

            // --- esta computadora (EDGAR) ---
            if (is_dir('C:\\herramientas')) $this->zipCarpeta($zip, 'C:\\herramientas', $p . 'herramientas', true, array('dahuanetsdk', 'logs', 'bin', 'obj', 'fotos'));
            $this->zipTareas($zip, $p . 'tareas', $avisos);
            $vpn = getenv('APPDATA') . '\\OpenVPN Connect';
            if (is_dir($vpn . '\\profiles')) $this->zipCarpeta($zip, $vpn . '\\profiles', $p . 'OpenVPN Connect/profiles', false);
            foreach (array('config.json', 'settings.json') as $f) if (is_file($vpn . '\\' . $f)) $zip->addFile($vpn . '\\' . $f, $p . 'OpenVPN Connect/' . $f);
            foreach (array('C:\\Program Files\\OpenVPN\\config', getenv('USERPROFILE') . '\\OpenVPN\\config') as $d)
                if (is_dir($d)) $this->zipCarpeta($zip, $d, $p . 'OpenVPN/' . basename(dirname($d)) . '_config', false);
            $ts = 'C:\\Program Files\\Tailscale\\tailscale.exe';
            if (is_file($ts)) {
                $zip->addFromString($p . 'red/tailscale_status.txt', $this->salida('"' . $ts . '" status'));
                $zip->addFromString($p . 'red/tailscale_status.json', $this->salida('"' . $ts . '" status --json'));
            }
            $zip->addFromString($p . 'red/ipconfig.txt', $this->salida('ipconfig /all'));
            $zip->addFromString($p . 'red/route_print.txt', $this->salida('route print'));
            $zip->addFromString($p . 'red/firewall_entrada.txt', $this->salida('netsh advfirewall firewall show rule name=all dir=in'));
            if (is_file('C:\\Windows\\System32\\drivers\\etc\\hosts')) $zip->addFile('C:\\Windows\\System32\\drivers\\etc\\hosts', $p . 'red/hosts');
            if (is_dir('C:\\xampp\\apache\\conf')) $this->zipCarpeta($zip, 'C:\\xampp\\apache\\conf', $p . 'xampp/apache/conf', false);
            foreach (array('C:\\xampp\\php\\php.ini', 'C:\\xampp\\mysql\\bin\\my.ini', 'C:\\xampp\\xampp-control.ini') as $f)
                if (is_file($f)) $zip->addFile($f, $p . 'xampp/' . str_replace('\\', '/', substr($f, 9)));
            $app = rtrim(str_replace('/', '\\', FCPATH), '\\');
            if (is_dir($app . '\\application\\config')) $this->zipCarpeta($zip, $app . '\\application\\config', $p . 'nomina/application/config', false);
            foreach ((array) glob($app . '\\tools\\RelojSync\\*.bat') as $f) $zip->addFile($f, $p . 'nomina/tools/RelojSync/' . basename($f));
            foreach (array('tools\\RelojSync\\relojsync.json', 'tools\\RelojSync\\publish\\relojsync.json') as $f)
                if (is_file($app . '\\' . $f)) $zip->addFile($app . '\\' . $f, $p . 'nomina/' . str_replace('\\', '/', $f));

            // --- máquina virtual de producción ---
            if (is_file(self::VBOXMANAGE)) {
                $vb = '"' . self::VBOXMANAGE . '"';
                $info = $this->salida($vb . ' showvminfo "' . self::VM_NOMBRE . '" --machinereadable');
                $zip->addFromString($p . 'virtualbox/showvminfo.txt', $info);
                $zip->addFromString($p . 'virtualbox/list_vms.txt', $this->salida($vb . ' list vms'));
                if (preg_match('/^CfgFile="(.+)"$/m', $info, $m) && is_file(stripslashes($m[1]))) {
                    $zip->addFile(stripslashes($m[1]), $p . 'virtualbox/' . basename(stripslashes($m[1])));
                }
                $n = $this->zipVM($zip, 'VM/', $temp, $avisos);
                if ($n === 0) $avisos[] = 'No se pudo leer la máquina virtual (¿apagada?).';
            } else {
                $avisos[] = 'En ' . $equipo . ' no está VirtualBox: no se respaldó la máquina virtual.';
            }

            // --- SQL Server ---
            $nTablas = 0;
            foreach ($this->tablasEquipo as $t) {
                $r = $this->consultaDirecta("IF OBJECT_ID('dbo." . $t . "') IS NOT NULL SELECT * FROM dbo." . $t);
                if (is_array($r)) { $zip->addFromString('SQL/' . $t . '.json', $this->json($r)); $nTablas++; }
            }
            $r = $this->consultaDirecta("SELECT s.name, s.product, s.provider, s.data_source, s.provider_string, s.catalog, s.is_linked,
                                                l.uses_self_credential, l.remote_name
                                         FROM sys.servers s LEFT JOIN sys.linked_logins l ON l.server_id = s.server_id ORDER BY s.name");
            if (is_array($r)) $zip->addFromString('SQL/servidores_vinculados.json', $this->json($r));
            $r = $this->consultaDirecta("SELECT j.name AS job, j.enabled, s.step_id, s.step_name, s.subsystem, s.database_name, s.command
                                         FROM msdb.dbo.sysjobs j JOIN msdb.dbo.sysjobsteps s ON s.job_id = j.job_id ORDER BY j.name, s.step_id");
            if (is_array($r)) $zip->addFromString('SQL/jobs_pasos.json', $this->json($r));
            $r = $this->consultaDirecta("SELECT j.name AS job, sc.name AS horario, sc.enabled, sc.freq_type, sc.freq_interval, sc.freq_subday_type,
                                                sc.freq_subday_interval, sc.active_start_time
                                         FROM msdb.dbo.sysjobs j JOIN msdb.dbo.sysjobschedules js ON js.job_id = j.job_id
                                         JOIN msdb.dbo.sysschedules sc ON sc.schedule_id = js.schedule_id ORDER BY j.name");
            if (is_array($r)) $zip->addFromString('SQL/jobs_horarios.json', $this->json($r));

            $zip->addFromString('LEEME.txt', $this->leemeEquipo($equipo, $avisos));
            $archivos = $zip->numFiles;
            if (!$zip->close()) throw new Exception('No se pudo cerrar el ZIP.');
            $tamano = filesize($zipRuta);

            $fh = fopen($zipRuta, 'rb');
            $ok = sqlsrv_query($this->db->conn_id,
                "INSERT INTO NominasRespaldos.dbo.ArchivoEquipo (idRespaldo, nombre, datos) VALUES (?, ?, ?)",
                array($id, $nombre, array($fh, SQLSRV_PARAM_IN, SQLSRV_PHPTYPE_STREAM(SQLSRV_ENC_BINARY), SQLSRV_SQLTYPE_VARBINARY('max'))));
            fclose($fh);
            if ($ok === false) {
                $e = sqlsrv_errors();
                throw new Exception('No se pudo guardar el ZIP en NominasRespaldos: ' . ($e ? $e[0]['message'] : ''));
            }
            $borrados = $this->limpiarArchivo('ArchivoEquipo', 'EQUIPO', 400);
            $mensaje = 'Archivos: ' . $archivos . ' (' . $equipo . ', VM y ' . $nTablas . ' tablas).'
                     . ($avisos ? ' No se pudo todo: ' . implode(' ', $avisos) : '')
                     . ($borrados ? ' Se borraron ' . $borrados . ' respaldo(s) viejo(s).' : '');
            $this->db->query("UPDATE dbo.RespaldoLog SET estado = 'OK', fin = GETDATE(), archivo = ?, tamanoBytes = ?, registros = ?, mensaje = ? WHERE id = ?",
                array('NominasRespaldos: ' . $nombre, $tamano, $archivos, substr($mensaje, 0, 4000), $id));
            return array('exito' => true, 'mensaje' => 'Respaldo de equipos y conexiones terminado: ' . $archivos . ' archivos, ' . round($tamano / 1048576, 1) . ' MB.'
                         . ($avisos ? ' Avisos: ' . implode(' ', $avisos) : ''));
        } catch (Exception $e) {
            $this->db->query("UPDATE dbo.RespaldoLog SET estado = 'ERROR', fin = GETDATE(), mensaje = ? WHERE id = ?", array(substr($e->getMessage(), 0, 4000), $id));
            return array('exito' => false, 'mensaje' => 'El respaldo de equipos y conexiones falló: ' . $e->getMessage());
        } finally {
            if (is_file($zipRuta)) @unlink($zipRuta);
        }
    }

    /**
     * Qué hacer en la tarea programada: el id de un respaldo pedido desde la web, true si ya toca el del mes
     * (día 1 a la hora configurada; si se perdió, en cuanto se pueda, pero no más de un intento fallido cada 2 horas)
     * o false.
     */
    public function tocaEquipo(){
        $s = $this->db->query("SELECT TOP 1 id FROM dbo.RespaldoLog WHERE tipo = 'EQUIPO' AND estado = 'SOLICITADO' ORDER BY id")->row();
        if ($s) return (int) $s->id;
        $c = $this->db->query("SELECT activo, hora FROM dbo.RespaldoConfig WHERE tipo = 'EQUIPO'")->row_array();
        if (!$c || !(int) $c['activo']) return false;
        $ahora = new DateTime('now', new DateTimeZone('America/Mexico_City'));
        $hora = preg_match('/^(\d{2}):(\d{2})/', (string) $c['hora'], $m) ? array((int) $m[1], (int) $m[2]) : array(3, 0);
        $turno = (clone $ahora)->modify('first day of this month')->setTime($hora[0], $hora[1]);
        if ($turno > $ahora) $turno->modify('first day of last month')->setTime($hora[0], $hora[1]);
        $r = $this->db->query("SELECT SUM(CASE WHEN estado IN ('OK', 'EN PROCESO') AND inicio >= ? THEN 1 ELSE 0 END) AS hecho,
                                      SUM(CASE WHEN estado = 'ERROR' AND inicio >= DATEADD(HOUR, -2, GETDATE()) THEN 1 ELSE 0 END) AS fallo
                               FROM dbo.RespaldoLog WHERE tipo = 'EQUIPO'", array($turno->format('Y-m-d H:i:s')))->row();
        return !($r && ((int) $r->hecho > 0 || (int) $r->fallo > 0));
    }

    /** Agrega una carpeta al ZIP. $soloConfig: solo scripts/configuración de menos de 2 MB; $saltar: carpetas (en minúsculas) que no entran. */
    private function zipCarpeta(ZipArchive $zip, $dir, $prefijo, $soloConfig, array $saltar = array()){
        $dir = rtrim($dir, '\\/');
        $it = new RecursiveIteratorIterator(
            new RecursiveCallbackFilterIterator(
                new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
                function ($f) use ($saltar) { return !($f->isDir() && in_array(strtolower($f->getFilename()), $saltar, true)); }),
            RecursiveIteratorIterator::LEAVES_ONLY);
        $n = 0;
        foreach ($it as $f) {
            if (!$f->isFile() || !$f->isReadable()) continue;
            if ($soloConfig && (!in_array(strtolower($f->getExtension()), $this->extEquipo, true) || $f->getSize() > 2097152)) continue;
            $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($dir) + 1));
            if ($zip->addFile($f->getPathname(), $prefijo . '/' . $rel)) $n++;
        }
        return $n;
    }

    /** Exporta en XML las tareas programadas propias de esta computadora (para schtasks /create /xml). */
    private function zipTareas(ZipArchive $zip, $prefijo, array &$avisos){
        $lista = $this->salida('schtasks /query /fo csv /nh');
        $nombres = array();
        foreach (preg_split('/\r?\n/', $lista) as $l) {
            if (preg_match('/^"([^"]+)"/', $l, $m) && !preg_match($this->tareasAjenas, $m[1])) $nombres[$m[1]] = true;
        }
        $n = 0;
        foreach (array_keys($nombres) as $t) {
            $xml = $this->salida('schtasks /query /xml /tn "' . str_replace('"', '', $t) . '"');
            if (strpos($xml, '<Task') === false) continue;
            // schtasks lo escribe en la página de la consola (850) aunque diga UTF-16: se deja en UTF-16 para que /create /xml lo acepte
            $xml = "\xFF\xFE" . mb_convert_encoding($xml, 'UTF-16LE', 'CP850');
            $zip->addFromString($prefijo . '/' . trim(preg_replace('/[^A-Za-z0-9 _.()-]+/', '_', $t), '_ ') . '.xml', $xml);
            $n++;
        }
        $zip->addFromString($prefijo . '/lista_completa.txt', $this->salida('schtasks /query /fo list /v'));
        if (!$n) $avisos[] = 'No se pudieron exportar las tareas programadas.';
        return $n;
    }

    /**
     * Entra a la máquina virtual con la cuenta de publicar.php (VBoxManage guestcontrol): ahí un script de
     * PowerShell junta su configuración en un ZIP, se trae y se agrega con el prefijo $prefijo.
     * Regresa cuántos archivos se agregaron (0 si no se pudo).
     */
    private function zipVM(ZipArchive $zip, $prefijo, $temp, array &$avisos){
        $this->config->load('publicar', TRUE, TRUE);
        $usuario = preg_replace('/^.*\\\\/', '', (string) $this->config->item('publicar_usuario', 'publicar'));
        $clave = (string) $this->config->item('publicar_clave', 'publicar');
        if ($usuario === '' || $clave === '') { $avisos[] = 'No hay cuenta de la VM en application/config/publicar.php.'; return 0; }
        $clvArch = $temp . 'eq_' . uniqid() . '.tmp';
        $ps1 = $temp . 'equipo_vm_' . uniqid() . '.ps1';
        $zipHost = $temp . 'equipo_vm_' . uniqid() . '.zip';
        // en la carpeta temporal de esa cuenta (no puede listar C:\Windows\Temp y ahí el borrado fallaba en silencio)
        $tmpVM = 'C:\\Users\\' . $usuario . '\\AppData\\Local\\Temp\\';
        $unico = uniqid();
        $zipVM = $tmpVM . 'equipo_vm_' . $unico . '.zip';
        $ps1VM = $tmpVM . 'equipo_vm_' . $unico . '.ps1';
        $n = 0;
        try {
            file_put_contents($clvArch, $clave);
            file_put_contents($ps1, $this->scriptEquipoVM($zipVM, $tmpVM . 'equipo_vm_' . $unico));
            $base = '"' . self::VBOXMANAGE . '" guestcontrol "' . self::VM_NOMBRE . '" ';
            $cuenta = ' --username "' . str_replace('"', '', $usuario) . '" --passwordfile "' . $clvArch . '" ';
            $o1 = $this->salida($base . 'copyto' . $cuenta . '"' . $ps1 . '" "' . $ps1VM . '"');
            $o2 = $this->salida($base . 'run' . $cuenta . '--timeout 900000 --exe "C:\\Windows\\System32\\WindowsPowerShell\\v1.0\\powershell.exe" -- -NoProfile -ExecutionPolicy Bypass -File "' . $ps1VM . '"');
            $o3 = $this->salida($base . 'copyfrom' . $cuenta . '"' . $zipVM . '" "' . $zipHost . '"');
            $this->salida($base . 'run' . $cuenta . '--timeout 60000 --exe "C:\\Windows\\System32\\WindowsPowerShell\\v1.0\\powershell.exe" -- -NoProfile -Command "Remove-Item ' . $zipVM . ',' . $ps1VM . ' -Force"');
            $vm = new ZipArchive();
            if (is_file($zipHost) && $vm->open($zipHost) === true) {
                for ($i = 0; $i < $vm->numFiles; $i++) {
                    $nom = str_replace('\\', '/', $vm->getNameIndex($i));   // Compress-Archive de PowerShell 5 guarda con \
                    if (substr($nom, -1) === '/') continue;
                    if ($zip->addFromString($prefijo . $nom, $vm->getFromIndex($i))) $n++;
                }
                $vm->close();
            } else {
                $avisos[] = 'VM: ' . trim(substr(str_replace($clave, '***', $o1 . ' ' . $o2 . ' ' . $o3), 0, 300));
            }
        } finally {
            foreach (array($clvArch, $ps1, $zipHost) as $f) if (is_file($f)) @unlink($f);
        }
        return $n;
    }

    /** Script que corre dentro de la VM: copia su configuración a una carpeta y la comprime en $zipVM. */
    private function scriptEquipoVM($zipVM, $dirVM){
        $ext = implode(',', array_map(function ($e) { return "'*." . $e . "'"; }, $this->extEquipo));
        return <<<PS1
\$ErrorActionPreference = 'SilentlyContinue'
\$d = '$dirVM'
Remove-Item \$d -Recurse -Force
New-Item -ItemType Directory \$d | Out-Null
function Copiar(\$src, \$dst) { if (Test-Path \$src) { New-Item -ItemType Directory (Split-Path "\$d\\\$dst") -Force | Out-Null; Copy-Item \$src "\$d\\\$dst" -Recurse -Force } }
Copiar 'C:\\xampp\\apache\\conf' 'xampp\\apache\\conf'
Copiar 'C:\\xampp\\php\\php.ini' 'xampp\\php\\php.ini'
Copiar 'C:\\xampp\\xampp-control.ini' 'xampp\\xampp-control.ini'
Copiar 'C:\\xampp\\htdocs\\nomina\\application\\config' 'nomina\\application\\config'
Copiar 'C:\\xampp\\htdocs\\nomina\\tools\\RelojSync\\relojsync.json' 'nomina\\tools\\RelojSync\\relojsync.json'
Copiar 'C:\\xampp\\htdocs\\nomina\\tools\\RelojSync\\publish\\relojsync.json' 'nomina\\tools\\RelojSync\\publish\\relojsync.json'
Get-ChildItem 'C:\\xampp\\htdocs\\nomina\\tools\\RelojSync\\*.bat' | ForEach-Object { Copiar \$_.FullName ('nomina\\tools\\RelojSync\\' + \$_.Name) }
Get-ChildItem 'C:\\ReplicaNominas' -File | Where-Object { \$_.Length -lt 2MB -and \$_.Extension -ne '.log' } | ForEach-Object { Copiar \$_.FullName ('ReplicaNominas\\' + \$_.Name) }
if (Test-Path 'C:\\herramientas') {
  Get-ChildItem 'C:\\herramientas' -Recurse -File -Include $ext | Where-Object { \$_.Length -lt 2MB -and \$_.FullName -notmatch '\\\\(logs|bin|obj)\\\\' } |
    ForEach-Object { Copiar \$_.FullName ('herramientas' + \$_.FullName.Substring(15)) }
}
Copiar 'C:\\Windows\\System32\\drivers\\etc\\hosts' 'red\\hosts'
New-Item -ItemType Directory "\$d\\red" -Force | Out-Null
ipconfig /all | Out-File "\$d\\red\\ipconfig.txt" -Encoding utf8
route print | Out-File "\$d\\red\\route_print.txt" -Encoding utf8
netsh advfirewall firewall show rule name=all dir=in | Out-File "\$d\\red\\firewall_entrada.txt" -Encoding utf8
Get-ChildItem 'C:\\Users\\Public\\Documents' -File -Include *.bat,*.ps1,*.cmd,*.txt -Recurse | Where-Object { \$_.Length -lt 2MB } | ForEach-Object { Copiar \$_.FullName ('Public_Documents\\' + \$_.Name) }
sc.exe qc Apache2.4 2>&1 | Out-File "\$d\\servicio_apache.txt" -Encoding utf8
New-Item -ItemType Directory "\$d\\tareas" -Force | Out-Null
schtasks /query /fo list /v | Out-File "\$d\\tareas\\lista_completa.txt" -Encoding utf8
Get-ScheduledTask | Where-Object { \$_.TaskPath -notlike '\\Microsoft\\*' } | ForEach-Object {
  \$n = (\$_.TaskPath.Trim('\\') + ' ' + \$_.TaskName).Trim() -replace '[^A-Za-z0-9 _.()-]', '_'
  Export-ScheduledTask -TaskName \$_.TaskName -TaskPath \$_.TaskPath | Out-File "\$d\\tareas\\\$n.xml" -Encoding unicode
}
Get-Service | Where-Object { \$_.StartType -eq 'Automatic' } | Select-Object Name, DisplayName, Status | Format-Table -AutoSize | Out-String -Width 250 | Out-File "\$d\\servicios_automaticos.txt" -Encoding utf8
Remove-Item '$zipVM' -Force
Compress-Archive -Path "\$d\\*" -DestinationPath '$zipVM' -Force
Remove-Item \$d -Recurse -Force
PS1;
    }

    /** Corre un comando y regresa lo que escribe (stdout y stderr). */
    private function salida($cmd){
        return (string) shell_exec($cmd . ' 2>&1');
    }

    /** SELECT directo con sqlsrv (sin el db_debug de CodeIgniter): filas o null si falla. */
    private function consultaDirecta($sql){
        $st = @sqlsrv_query($this->db->conn_id, $sql);
        if ($st === false) return null;
        $filas = array();
        do {
            while ($f = sqlsrv_fetch_array($st, SQLSRV_FETCH_ASSOC)) {
                foreach ($f as $k => $v) if ($v instanceof DateTime) $f[$k] = $v->format('Y-m-d H:i:s');
                $filas[] = $f;
            }
        } while (sqlsrv_next_result($st));
        sqlsrv_free_stmt($st);
        return $filas;
    }

    private function json($datos){
        $j = json_encode($datos, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        return $j === false ? '[]' : $j;
    }

    /** Borra de $tabla (NominasRespaldos) lo más viejo que los días configurados del tipo. */
    private function limpiarArchivo($tabla, $tipo, $diasDefecto){
        if (!in_array($tabla, array('ArchivoEquipo'), true)) return 0;
        $r = $this->db->query(
            "DECLARE @dias INT = (SELECT retencionDias FROM dbo.RespaldoConfig WHERE tipo = ?);
             DECLARE @b TABLE (id INT); SET NOCOUNT ON;
             DELETE a OUTPUT DELETED.idRespaldo INTO @b
               FROM NominasRespaldos.dbo." . $tabla . " a
              WHERE a.fecha < DATEADD(DAY, -ISNULL(@dias, ?), GETDATE());
             UPDATE l SET estado = 'BORRADO' FROM dbo.RespaldoLog l JOIN @b b ON b.id = l.id;
             SELECT COUNT(*) AS n FROM @b", array($tipo, (int) $diasDefecto))->row();
        return $r ? (int) $r->n : 0;
    }

    private function leemeEquipo($equipo, array $avisos){
        $f = (new DateTime('now', new DateTimeZone('America/Mexico_City')))->format('Y-m-d H:i');
        return "RESPALDO DE EQUIPOS Y CONEXIONES - Nóminas\r\n"
             . "Hecho: " . $f . " en " . $equipo . "\r\n\r\n"
             . "CONTIENE CONTRASEÑAS Y LLAVES (VPN, certificados, cuentas de la base). No lo compartas.\r\n\r\n"
             . "Carpetas:\r\n"
             . "  " . $equipo . "/herramientas      C:\\herramientas (scripts de la VM, RelojSyncVPN, fotos de cámaras; sin binarios)\r\n"
             . "  " . $equipo . "/tareas            tareas programadas en XML\r\n"
             . "  " . $equipo . "/OpenVPN Connect   perfil .ovpn (VPN de la oficina de IBF) y ajustes\r\n"
             . "  " . $equipo . "/red               Tailscale, ipconfig, rutas, firewall, hosts\r\n"
             . "  " . $equipo . "/xampp, nomina     Apache/PHP, application/config, relojsync.json\r\n"
             . "  " . $equipo . "/virtualbox        definición de la máquina virtual (.vbox) y su información\r\n"
             . "  VM/                  lo mismo de la máquina virtual de producción (SISAI)\r\n"
             . "  SQL/                 tablas de configuración (JSON), servidores vinculados y jobs del Agent\r\n\r\n"
             . "Cómo restaurar:\r\n"
             . "  - Tarea programada: schtasks /create /tn \"<nombre>\" /xml \"<archivo>.xml\" (como administrador si es de SYSTEM).\r\n"
             . "  - OpenVPN Connect: Import Profile > File > el .ovpn; marcar Connect latest al iniciar y guardar la contraseña.\r\n"
             . "  - Tailscale: instalar, iniciar sesión con la misma cuenta; las rutas de subred (p. ej. 192.168.1.0/24 de\r\n"
             . "    DESKTOP-9I0E5U7) se aprueban en la consola de administración de Tailscale.\r\n"
             . "  - RelojSync en EDGAR para el reloj por VPN: C:\\herramientas\\RelojSyncVPN (compilar tools/RelojSync del código\r\n"
             . "    y copiar el relojsync.json de aquí); la tarea \"Nominas - RelojSync VPN\" está en tareas/.\r\n"
             . "  - Tareas de la VM: la cuenta con que se entra no ve las de SYSTEM (por eso solo hay lista_completa.txt);\r\n"
             . "    como administrador (edgar) en la VM:\r\n"
             . "      schtasks /create /tn \"RelojSync\" /ru SYSTEM /sc minute /mo 30 /st 00:15 /tr \"C:\\xampp\\htdocs\\nomina\\tools\\RelojSync\\sync_tarea.bat\" /f\r\n"
             . "    Apache como servicio: VM/Public_Documents/Instalar_Apache_Servicio.bat (como administrador).\r\n"
             . "    URL pública: tailscale funnel --bg https+insecure://127.0.0.1:8443, como edgar en la VM (los nodos se ven en " . $equipo . "/red/tailscale_status.txt).\r\n"
             . "  - Máquina virtual: VBoxManage registervm \"<ruta>\\WINDOWS 10.vbox\" (el disco .vdi va aparte, no está aquí).\r\n"
             . "  - Tablas de SQL: son de consulta; la base completa está en el respaldo BASE.\r\n"
             . ($avisos ? "\r\nAvisos de este respaldo:\r\n  - " . implode("\r\n  - ", $avisos) . "\r\n" : '');
    }

    /**
     * Manda al navegador el ZIP de código guardado. Es grande (decenas de MB): se lee como flujo
     * sin búfer, por pedazos, porque el driver sqlsrv no deja consultas con búfer de más de 50 MB.
     * Regresa false si no existe.
     */
    public function enviarArchivoCodigo($id){
        return $this->enviarArchivo('ArchivoCodigo', $id);
    }

    public function enviarArchivoRostros($id){
        return $this->enviarArchivo('ArchivoRostros', $id);
    }

    public function enviarArchivoEquipo($id){
        return $this->enviarArchivo('ArchivoEquipo', $id);
    }

    /** $tabla: ArchivoCodigo o ArchivoRostros (fijo, nunca viene del usuario). */
    private function enviarArchivo($tabla, $id){
        if (!in_array($tabla, array('ArchivoCodigo', 'ArchivoRostros', 'ArchivoEquipo'), true)) return false;
        $st = sqlsrv_query($this->db->conn_id,
            "SELECT a.nombre, DATALENGTH(a.datos) AS tamano, a.datos
               FROM NominasRespaldos.dbo." . $tabla . " a
               JOIN dbo.RespaldoLog l ON l.id = a.idRespaldo AND l.estado = 'OK'
              WHERE a.idRespaldo = ?", array((int) $id), array('Scrollable' => SQLSRV_CURSOR_FORWARD));
        if ($st === false || !sqlsrv_fetch($st)) return false;
        $nombre = sqlsrv_get_field($st, 0);
        $tamano = sqlsrv_get_field($st, 1);
        $flujo  = sqlsrv_get_field($st, 2, SQLSRV_PHPTYPE_STREAM(SQLSRV_ENC_BINARY));
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $nombre . '"');
        header('Content-Length: ' . $tamano);
        while (!feof($flujo)) { echo fread($flujo, 1048576); flush(); }
        fclose($flujo);
        sqlsrv_free_stmt($st);
        return true;
    }

    // ---------------- Copia en una computadora (p. ej. la carpeta de MEGA de EDGAR) ----------------

    /** Días que se guardan en la copia de la computadora, por tipo (la nube gratuita tiene poco espacio). */
    private $diasCopiaLocal = array('BASE' => 7, 'CHECADAS' => 30, 'CODIGO' => 7, 'ROSTROS' => 28, 'EQUIPO' => 400);
    private $carpetasCopiaLocal = array('BASE' => 'Base', 'CHECADAS' => 'Checadas', 'CODIGO' => 'Codigo', 'ROSTROS' => 'Rostros', 'EQUIPO' => 'Equipo');

    /** Configuración y resultado de la última copia (ConfigSistema respaldo_copia_local / _ultima). */
    public function copiaLocalEstado(){
        $c = array();
        foreach ($this->db->query("SELECT clave, valor FROM dbo.ConfigSistema WHERE clave IN ('respaldo_copia_local', 'respaldo_copia_local_ultima')")->result_array() as $r) $c[$r['clave']] = $r['valor'];
        return array('carpeta' => isset($c['respaldo_copia_local']) ? $c['respaldo_copia_local'] : '',
                     'ultima' => isset($c['respaldo_copia_local_ultima']) ? json_decode($c['respaldo_copia_local_ultima'], true) : null,
                     'dias' => $this->diasCopiaLocal);
    }

    /**
     * Baja a una carpeta de ESTA computadora los respaldos que aún no tiene: la base completa (.bak, se lee
     * del disco del servidor de SQL con OPENROWSET BULK) y los ZIP de checadas, código y rostros (de
     * NominasRespaldos). Si la carpeta es la de MEGA/Drive/OneDrive, su aplicación los sube a la nube.
     * Borra de esa carpeta lo más viejo que $diasCopiaLocal. Lo corre la tarea "Nominas - Copia respaldos MEGA".
     */
    public function copiaLocal(){
        ini_set('max_execution_time', 0);
        $cfg = $this->copiaLocalEstado();
        $base = rtrim(str_replace('/', '\\', (string) $cfg['carpeta']), '\\');
        $res = array('fecha' => (new DateTime('now', new DateTimeZone('America/Mexico_City')))->format('Y-m-d H:i:s'),
                     'equipo' => gethostname(), 'copiados' => 0, 'mb' => 0, 'borrados' => 0, 'error' => null);
        try {
            if ($base === '') throw new Exception('No hay carpeta configurada (ConfigSistema respaldo_copia_local).');
            if (!is_dir($base)) throw new Exception('No existe la carpeta ' . $base . ' en ' . gethostname() . '.');
            $raiz = $base . '\\Respaldos Nominas';
            foreach ($this->carpetasCopiaLocal as $sub) if (!is_dir($raiz . '\\' . $sub)) @mkdir($raiz . '\\' . $sub, 0777, true);

            $filas = $this->db->query(
                "SELECT l.id, l.tipo, l.archivo, CONVERT(VARCHAR(19), l.fin, 120) AS fin FROM dbo.RespaldoLog l
                 WHERE l.estado = 'OK' AND l.tipo IN ('BASE', 'CHECADAS', 'CODIGO', 'ROSTROS', 'EQUIPO')
                   AND l.fin >= DATEADD(DAY, -CASE l.tipo WHEN 'BASE' THEN ? WHEN 'CHECADAS' THEN ? WHEN 'CODIGO' THEN ? WHEN 'EQUIPO' THEN ? ELSE ? END, GETDATE())
                 ORDER BY l.id",
                array($this->diasCopiaLocal['BASE'], $this->diasCopiaLocal['CHECADAS'], $this->diasCopiaLocal['CODIGO'], $this->diasCopiaLocal['EQUIPO'], $this->diasCopiaLocal['ROSTROS']))->result_array();
            foreach ($filas as $f) {
                $nombre = basename(str_replace('NominasRespaldos: ', '', str_replace('\\', '/', (string) $f['archivo'])));
                if ($nombre === '' || !preg_match('/^[A-Za-z0-9_.-]+$/', $nombre)) continue;
                $destino = $raiz . '\\' . $this->carpetasCopiaLocal[$f['tipo']] . '\\' . $nombre;
                // el archivo lleva la fecha del respaldo (con eso se borra al cumplir sus días)
                $fecha = DateTime::createFromFormat('Y-m-d H:i:s', (string) $f['fin'], new DateTimeZone('America/Mexico_City'));
                $mtime = $fecha ? $fecha->getTimestamp() : time();
                if (is_file($destino)) { if (abs(filemtime($destino) - $mtime) > 60) @touch($destino, $mtime); continue; }
                if ($f['tipo'] === 'BASE') {
                    if (!preg_match('/^[A-Za-z]:\\\\[^\'"<>|*?]+\.bak$/i', (string) $f['archivo'])) continue;
                    $sql = "SELECT BulkColumn FROM OPENROWSET(BULK N'" . str_replace("'", "''", $f['archivo']) . "', SINGLE_BLOB) x";
                    $par = array();
                } else {
                    $tabla = array('CHECADAS' => 'ArchivoChecadas', 'CODIGO' => 'ArchivoCodigo', 'ROSTROS' => 'ArchivoRostros', 'EQUIPO' => 'ArchivoEquipo');
                    $sql = "SELECT datos FROM NominasRespaldos.dbo." . $tabla[$f['tipo']] . " WHERE idRespaldo = ?";
                    $par = array((int) $f['id']);
                }
                $st = sqlsrv_query($this->db->conn_id, $sql, $par, array('Scrollable' => SQLSRV_CURSOR_FORWARD));
                if ($st === false || !sqlsrv_fetch($st)) continue;   // ya no existe en el servidor (se borró por antigüedad)
                $flujo = sqlsrv_get_field($st, 0, SQLSRV_PHPTYPE_STREAM(SQLSRV_ENC_BINARY));
                $out = fopen($destino . '.part', 'wb');
                $n = 0;
                while (!feof($flujo)) $n += fwrite($out, fread($flujo, 1048576));
                fclose($out); fclose($flujo); sqlsrv_free_stmt($st);
                if ($n <= 0) { @unlink($destino . '.part'); continue; }
                rename($destino . '.part', $destino);
                @touch($destino, $mtime);
                $res['copiados']++; $res['mb'] += round($n / 1048576, 1);
            }
            // lo viejo se borra de la carpeta (y la aplicación de la nube lo borra allá)
            foreach ($this->carpetasCopiaLocal as $tipo => $sub) {
                foreach ((array) glob($raiz . '\\' . $sub . '\\*') as $a) {
                    if (is_file($a) && filemtime($a) < time() - ($this->diasCopiaLocal[$tipo] + 1) * 86400) { @unlink($a); $res['borrados']++; }
                }
            }
        } catch (Exception $e) {
            $res['error'] = $e->getMessage();
        }
        $this->db->query("IF EXISTS (SELECT 1 FROM dbo.ConfigSistema WHERE clave = 'respaldo_copia_local_ultima')
                              UPDATE dbo.ConfigSistema SET valor = ?, fechaModifico = GETDATE(), usuarioModifico = 'automatico' WHERE clave = 'respaldo_copia_local_ultima'
                          ELSE INSERT INTO dbo.ConfigSistema (clave, valor, fechaModifico, usuarioModifico) VALUES ('respaldo_copia_local_ultima', ?, GETDATE(), 'automatico')",
                         array(json_encode($res), json_encode($res)));
        return $res;
    }

    // ---------------- Rostros de los relojes (application/sql/respaldo_rostros.sql) ----------------

    /** Relojes que se respaldan (deviceId => descripción), de ConfigSistema 'relojes_respaldo_rostros'. */
    private function relojesRostros(){
        $r = $this->db->query("SELECT valor FROM dbo.ConfigSistema WHERE clave = 'relojes_respaldo_rostros'")->row_array();
        $ids = array_filter(array_map(function ($x) { return preg_replace('/\D/', '', $x); },
                                      explode(',', $r && trim((string) $r['valor']) !== '' ? $r['valor'] : '542189366,542389460')));
        $out = array();
        foreach ($this->db->query("SELECT CONVERT(VARCHAR(20), deviceId) AS deviceId, descripcion FROM dbo.RelojDispositivo
                                   WHERE sdk = 'BS2' AND activo = 1")->result_array() as $d) {
            if (in_array($d['deviceId'], $ids, true)) $out[$d['deviceId']] = $d['descripcion'];
        }
        return $out;
    }

    private function rostrosEnProceso(){
        $r = $this->db->query("SELECT COUNT(*) AS n FROM dbo.RespaldoLog WHERE tipo = 'ROSTROS' AND estado = 'EN PROCESO'
                               AND inicio >= DATEADD(HOUR, -3, GETDATE())")->row();
        return $r && (int) $r->n > 0;
    }

    /** "Respaldar ahora" desde la web: tarda varios minutos por reloj, así que corre en segundo plano. */
    private function lanzarRostros($origen){
        if ($this->rostrosEnProceso()) return array('exito' => false, 'mensaje' => 'Ya se está haciendo un respaldo de rostros; espera a que termine.');
        $id = $this->nuevoLogRostros($origen);
        $php = PHP_BINDIR . DIRECTORY_SEPARATOR . 'php.exe';
        if (!is_file($php)) $php = 'C:\\xampp\\php\\php.exe';
        $cmd = 'start "" /B "' . $php . '" "' . str_replace('/', '\\', FCPATH) . 'index.php" controllerRespaldos rostrosProgramado ' . $id;
        $h = popen($cmd, 'r');
        if ($h !== false) pclose($h);
        return array('exito' => true, 'mensaje' => 'Se empezó el respaldo de rostros. Tarda unos minutos por reloj; aparece en el historial cuando termine.');
    }

    private function nuevoLogRostros($origen){
        return (int) $this->db->query(
            "DECLARE @t TABLE (id INT); SET NOCOUNT ON;
             INSERT INTO dbo.RespaldoLog (tipo, estado, origen) OUTPUT INSERTED.id INTO @t VALUES ('ROSTROS', 'EN PROCESO', ?);
             SELECT id FROM @t", array(substr($origen, 0, 60)))->row()->id;
    }

    /**
     * Toca si está activo y no hay respaldo (correcto o en proceso) desde el último domingo a la hora
     * configurada. El domingo se hace a esa hora; si se perdió (equipo apagado, reloj sin red) se repone
     * de noche (19:00 a 05:00) para no ocupar el reloj mientras la gente checa.
     */
    public function tocaRostros(){
        $c = $this->db->query("SELECT activo, hora FROM dbo.RespaldoConfig WHERE tipo = 'ROSTROS'")->row_array();
        if (!$c || !(int) $c['activo']) return false;
        $tz = new DateTimeZone('America/Mexico_City');   // php.ini trae Europe/Berlin
        $ahora = new DateTime('now', $tz);
        $hora = preg_match('/^(\d{2}):(\d{2})/', (string) $c['hora'], $m) ? array((int) $m[1], (int) $m[2]) : array(20, 0);
        $turno = clone $ahora;
        $turno->modify('-' . (int) $ahora->format('w') . ' days')->setTime($hora[0], $hora[1]);   // domingo de esta semana
        if ($turno > $ahora) $turno->modify('-7 days');
        $r = $this->db->query("SELECT COUNT(*) AS n FROM dbo.RespaldoLog WHERE tipo = 'ROSTROS' AND estado IN ('OK', 'EN PROCESO') AND inicio >= ?",
                              array($turno->format('Y-m-d H:i:s')))->row();
        if ($r && (int) $r->n > 0) return false;
        $h = (int) $ahora->format('G');
        return $ahora->format('Y-m-d') === $turno->format('Y-m-d') || $h >= 19 || $h < 5;
    }

    /** Corre RelojSync (en su carpeta, por las DLL del SDK) y regresa el JSON= o el ERROR=. */
    private function relojSync(array $args){
        $exe = FCPATH . 'tools/RelojSync/publish/RelojSync.exe';
        if (!is_file($exe)) return array('error' => 'No está instalado RelojSync.exe.');
        $cmd = '"' . str_replace('/', '\\', $exe) . '"';
        foreach ($args as $a) $cmd .= ' "' . str_replace('"', '', (string) $a) . '"';
        $p = proc_open($cmd, array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes,
                       str_replace('/', '\\', dirname($exe)), null, array('bypass_shell' => true));
        if (!is_resource($p)) return array('error' => 'No se pudo lanzar RelojSync.');
        fclose($pipes[0]);
        $salida = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        proc_close($p);
        if (preg_match('/^JSON=(.*)$/m', $salida, $m)) return array('json' => json_decode(trim($m[1]), true));
        if (preg_match('/^ERROR=(.*)$/m', $salida, $m)) return array('error' => trim($m[1]));
        return array('error' => trim(substr($salida . ' ' . $err, -500)) ?: 'RelojSync no respondió.');
    }

    /**
     * Lee los rostros de cada reloj configurado, revisa una muestra contra el reloj y guarda un ZIP en
     * NominasRespaldos.dbo.ArchivoRostros (RespaldoLog tipo ROSTROS). Si un reloj falla se sigue con los
     * demás; el respaldo queda OK si al menos uno se pudo leer.
     */
    public function respaldoRostros($origen, $id = 0){
        ini_set('max_execution_time', 0);
        ignore_user_abort(true);
        if (!$id) $id = $this->nuevoLogRostros($origen);
        $sello  = (new DateTime('now', new DateTimeZone('America/Mexico_City')))->format('Ymd_Hi');
        $nombre = 'Rostros_relojes_' . $sello . '.zip';
        $dir = rtrim(sys_get_temp_dir(), '\\/') . DIRECTORY_SEPARATOR . 'rostros_' . $sello . '_' . $id;
        @mkdir($dir, 0777, true);
        $zipRuta = $dir . '.zip';
        $partes = array(); $fallas = array(); $archivos = array(); $usuarios = 0;
        try {
            $relojes = $this->relojesRostros();
            if (!$relojes) throw new Exception('No hay relojes BioStar 2 activos configurados para respaldar (ConfigSistema relojes_respaldo_rostros).');
            foreach ($relojes as $dev => $desc) {
                $base = preg_replace('/[^A-Za-z0-9_-]+/', '_', $desc) . '_' . $dev;
                $bin = $dir . DIRECTORY_SEPARATOR . $base . '.bin';
                $r = $this->relojSync(array('respaldarrostros', $dev, $bin));
                if (isset($r['error'])) { $fallas[] = $desc . ': ' . $r['error']; continue; }
                $x = $r['json'];
                $v = $this->relojSync(array('verificarrostros', $dev, $bin, 20));
                $verif = isset($v['json']) ? ' (revisados contra el reloj: ' . (int) $v['json']['iguales'] . ' de ' . (int) $v['json']['revisados'] . ' iguales)'
                                           : ' (no se pudo revisar contra el reloj: ' . $v['error'] . ')';
                $partes[] = $desc . ': ' . (int) $x['usuarios'] . ' usuarios, ' . (int) $x['conRostro'] . ' con rostro'
                          . (empty($x['conFoto']) ? ' (sin la foto de pantalla: este reloj no la entrega)' : '') . $verif;
                $usuarios += (int) $x['usuarios'];
                $archivos[$base . '.bin'] = $bin;
                $archivos[$base . '.bin.csv'] = $bin . '.csv';
            }
            if (!$archivos) throw new Exception('No se pudo leer ningún reloj. ' . implode(' | ', $fallas));

            $zip = new ZipArchive();
            if ($zip->open($zipRuta, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new Exception('No se pudo crear el ZIP.');
            foreach ($archivos as $n => $ruta) $zip->addFile($ruta, $n);
            $zip->addFromString('LEEME.txt',
                "Respaldo de rostros de los relojes checadores BioStar 2 (" . $sello . ").\r\n\r\n"
              . implode("\r\n", $partes) . "\r\n\r\n"
              . "Cada .bin trae los usuarios del reloj con su rostro, foto, nombre y vigencia; el .csv es la lista para consultarla.\r\n"
              . "Para volver a cargarlos a un reloj (en el equipo que tiene tools\\RelojSync\\publish):\r\n"
              . "  RelojSync.exe restaurarrostros <deviceId del reloj> <archivo.bin>                (solo a quien no tenga rostro)\r\n"
              . "  RelojSync.exe restaurarrostros <deviceId del reloj> <archivo.bin> reemplazar     (a todos)\r\n"
              . "  RelojSync.exe restaurarrostros <deviceId del reloj> <archivo.bin> numeros.json   (solo esos números, [\"1234\",...])\r\n"
              . "Para revisar un respaldo sin escribir nada: RelojSync.exe verificarrostros <deviceId> <archivo.bin> [cuantos]\r\n");
            if (!$zip->close()) throw new Exception('No se pudo cerrar el ZIP.');
            $tamano = filesize($zipRuta);

            $fh = fopen($zipRuta, 'rb');
            $ok = sqlsrv_query($this->db->conn_id,
                "INSERT INTO NominasRespaldos.dbo.ArchivoRostros (idRespaldo, nombre, datos) VALUES (?, ?, ?)",
                array($id, $nombre, array($fh, SQLSRV_PARAM_IN, SQLSRV_PHPTYPE_STREAM(SQLSRV_ENC_BINARY), SQLSRV_SQLTYPE_VARBINARY('max'))));
            fclose($fh);
            if ($ok === false) {
                $e = sqlsrv_errors();
                throw new Exception('No se pudo guardar el ZIP en NominasRespaldos: ' . ($e ? $e[0]['message'] : ''));
            }
            $borrados = $this->limpiarRostros();
            $mensaje = implode('. ', $partes) . '.' . ($fallas ? ' No se pudo respaldar: ' . implode(' | ', $fallas) : '')
                     . ($borrados ? ' Se borraron ' . $borrados . ' respaldo(s) viejo(s).' : '');
            $this->db->query("UPDATE dbo.RespaldoLog SET estado = 'OK', fin = GETDATE(), archivo = ?, tamanoBytes = ?, registros = ?, mensaje = ? WHERE id = ?",
                array('NominasRespaldos: ' . $nombre, $tamano, $usuarios, substr($mensaje, 0, 4000), $id));
            return array('exito' => true, 'mensaje' => 'Respaldo de rostros terminado. ' . $mensaje);
        } catch (Exception $e) {
            $this->db->query("UPDATE dbo.RespaldoLog SET estado = 'ERROR', fin = GETDATE(), mensaje = ? WHERE id = ?", array(substr($e->getMessage(), 0, 4000), $id));
            return array('exito' => false, 'mensaje' => 'El respaldo de rostros falló: ' . $e->getMessage());
        } finally {
            foreach ((array) glob($dir . DIRECTORY_SEPARATOR . '*') as $f) @unlink($f);
            @rmdir($dir);
            if (is_file($zipRuta)) @unlink($zipRuta);
        }
    }

    /** Borra los ZIP de rostros más viejos que los días a guardar. */
    private function limpiarRostros(){
        $r = $this->db->query(
            "DECLARE @dias INT = (SELECT retencionDias FROM dbo.RespaldoConfig WHERE tipo = 'ROSTROS');
             DECLARE @b TABLE (id INT); SET NOCOUNT ON;
             DELETE a OUTPUT DELETED.idRespaldo INTO @b
               FROM NominasRespaldos.dbo.ArchivoRostros a
              WHERE a.fecha < DATEADD(DAY, -ISNULL(@dias, 56), GETDATE());
             UPDATE l SET estado = 'BORRADO' FROM dbo.RespaldoLog l JOIN @b b ON b.id = l.id;
             SELECT COUNT(*) AS n FROM @b")->row();
        return $r ? (int) $r->n : 0;
    }

    public function archivoChecadas($id){
        $fila = $this->db->query(
            "SELECT a.nombre,
                    CAST('' AS XML).value('xs:base64Binary(sql:column(\"a.datos\"))', 'VARCHAR(MAX)') AS b64
             FROM NominasRespaldos.dbo.ArchivoChecadas a
             JOIN dbo.RespaldoLog l ON l.id = a.idRespaldo AND l.estado = 'OK'
             WHERE a.idRespaldo = ?", array($id))->row_array();
        if (!$fila) return null;
        return array('nombre' => $fila['nombre'], 'datos' => base64_decode($fila['b64']));
    }

    // ------------------------------------------------------------------------------------------
    // Alerta por correo cuando un respaldo lleva más de un día de retraso
    // ------------------------------------------------------------------------------------------
    const ALERTA_PARA = 'ocastaneda@apparelinternational.com; emadrigal@apparelinternational.com';
    private $nombresTipo = array('BASE' => 'Base de datos completa', 'LOG' => 'Log de transacciones', 'CHECADAS' => 'Checadas (CSV en ZIP)',
                                 'CODIGO' => 'Código del sistema (PHP en ZIP)', 'ROSTROS' => 'Rostros de los relojes (semanal)', 'EQUIPO' => 'Equipos y conexiones (mensual)');

    /**
     * Respaldos automáticos (activos) cuyo último respaldo correcto tiene más de un día de retraso:
     * más de (su frecuencia + 24 h). Base, checadas y código son diarios (48 h), el log cada N minutos
     * (N min + 24 h) y los rostros semanales (8 días).
     */
    public function respaldosAtrasados(){
        $atrasados = array();
        $ahora = new DateTime('now', new DateTimeZone('America/Mexico_City'));
        foreach ($this->config() as $c) {
            if (!(int) $c['activo']) continue;
            $frecuenciaH = $c['tipo'] === 'LOG' ? max(1, (int) $c['cadaMinutos']) / 60 : ($c['tipo'] === 'ROSTROS' ? 168 : ($c['tipo'] === 'EQUIPO' ? 744 : 24));
            $limiteH = $frecuenciaH + 24;
            $horas = $c['ultimoOk'] ? ($ahora->getTimestamp() - (new DateTime($c['ultimoOk'], new DateTimeZone('America/Mexico_City')))->getTimestamp()) / 3600 : null;
            if ($horas === null || $horas > $limiteH) {
                $atrasados[$c['tipo']] = array('tipo' => $c['tipo'], 'nombre' => isset($this->nombresTipo[$c['tipo']]) ? $this->nombresTipo[$c['tipo']] : $c['tipo'],
                    'ultimoOk' => $c['ultimoOk'], 'horas' => $horas, 'limiteH' => $limiteH, 'ultimoEstado' => $c['ultimoEstado']);
            }
        }
        return $atrasados;
    }

    /**
     * Revisa los respaldos y manda el correo de alerta. Por cada tipo atrasado se avisa una vez al día
     * mientras siga atrasado (ConfigSistema respaldo_alerta = {tipo: fecha del último aviso}); cuando
     * se recupera se borra de ahí. $para: otro destinatario (pruebas); $prueba: manda aunque no haya atrasos.
     */
    public function revisarAlertas($para = null, $prueba = false){
        $atrasados = $this->respaldosAtrasados();
        $fila = $this->db->query("SELECT valor FROM dbo.ConfigSistema WHERE clave = 'respaldo_alerta'")->row_array();
        $avisos = $fila ? (array) json_decode($fila['valor'], true) : array();
        $ahora = time();
        foreach (array_keys($avisos) as $t) if (!isset($atrasados[$t])) unset($avisos[$t]);   // ya se recuperó
        $nuevos = array();
        foreach ($atrasados as $t => $a) if ($prueba || !isset($avisos[$t]) || $ahora - strtotime($avisos[$t]) >= 86400) $nuevos[$t] = $a;

        $res = array('atrasados' => array_keys($atrasados), 'avisados' => array(), 'error' => null);
        if ($nuevos || $prueba) {
            $envio = $this->enviarCorreoOutlook($para ?: self::ALERTA_PARA,
                ($prueba ? '[PRUEBA] ' : '') . 'Nóminas: respaldo(s) sin guardarse desde hace más de un día', $this->htmlAlerta($nuevos ?: $atrasados, $prueba));
            if ($envio !== true) $res['error'] = $envio;
            elseif (!$prueba) foreach ($nuevos as $t => $a) { $avisos[$t] = date('Y-m-d H:i:s'); $res['avisados'][] = $t; }
        }
        $json = json_encode($avisos);
        $this->db->query("IF EXISTS (SELECT 1 FROM dbo.ConfigSistema WHERE clave = 'respaldo_alerta')
                              UPDATE dbo.ConfigSistema SET valor = ?, fechaModifico = GETDATE(), usuarioModifico = 'automatico' WHERE clave = 'respaldo_alerta'
                          ELSE INSERT INTO dbo.ConfigSistema (clave, valor, fechaModifico, usuarioModifico) VALUES ('respaldo_alerta', ?, GETDATE(), 'automatico')",
                         array($json, $json));
        return $res;
    }

    private function htmlAlerta(array $atrasados, $prueba){
        $h = '<div style="font-family:Segoe UI,Arial,sans-serif;font-size:14px">';
        if ($prueba) $h .= '<p style="color:#888"><i>Correo de prueba de la alerta de respaldos.</i></p>';
        if (!$atrasados) return $h . '<p>Todos los respaldos automáticos están al día.</p></div>';
        $h .= '<p>Estos respaldos automáticos del sistema de Nóminas <b>no se han guardado desde hace más de un día</b>:</p>'
            . '<table cellpadding="6" style="border-collapse:collapse;border:1px solid #ccc">'
            . '<tr style="background:#f2f2f2"><th align="left">Respaldo</th><th align="left">Último correcto</th><th align="left">Hace</th><th align="left">Último estado</th></tr>';
        foreach ($atrasados as $a) {
            $hace = $a['horas'] === null ? 'nunca' : ($a['horas'] >= 48 ? floor($a['horas'] / 24) . ' días' : floor($a['horas']) . ' horas');
            $h .= '<tr><td style="border-top:1px solid #ddd">' . htmlspecialchars($a['nombre']) . '</td><td style="border-top:1px solid #ddd">' . htmlspecialchars($a['ultimoOk'] ?: '—')
                . '</td><td style="border-top:1px solid #ddd;color:#c00"><b>' . $hace . '</b></td><td style="border-top:1px solid #ddd">' . htmlspecialchars($a['ultimoEstado'] ?: '—') . '</td></tr>';
        }
        return $h . '</table><p>Revisa <b>Catálogos &gt; Respaldos</b> en el sistema (historial y errores) y el job "Nominas - Respaldos" de SQL Server Agent en AIN-MSSRV2.</p>'
                  . '<p style="color:#888;font-size:12px">Aviso automático; se repite una vez al día mientras siga sin respaldarse.</p></div>';
    }

    /** Manda el correo con el Outlook de esta computadora (cuenta de la sesión; no usa contraseñas). true o el error. */
    private function enviarCorreoOutlook($para, $asunto, $html){
        $ps = FCPATH . 'tools\\Correo\\enviar_outlook.ps1';
        $tmp = tempnam(sys_get_temp_dir(), 'alerta');
        file_put_contents($tmp, $html);
        $cmd = 'powershell -NoProfile -ExecutionPolicy Bypass -File ' . escapeshellarg($ps) . ' -Para ' . escapeshellarg($para)
             . ' -Asunto ' . escapeshellarg(base64_encode($asunto)) . ' -ArchivoHtml ' . escapeshellarg($tmp) . ' 2>&1';
        exec($cmd, $salida, $codigo);
        @unlink($tmp);
        $txt = trim(implode(' ', $salida));
        return ($codigo === 0 && strpos($txt, 'OK') !== false) ? true : ($txt !== '' ? $txt : 'código ' . $codigo);
    }
}
