<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Catálogo de días festivos.
 * AJUSTE 2026-12-23: festivos por empresa. dbo.DiasFestivos.empresa_id NULL = festivo de TODAS las
 * empresas (los oficiales); con valor = solo de esa empresa (p. ej. el 24-dic de NAZARENO).
 * Los SP de asistencia (ActualizaChecadasBiostarDias, ConsultaAsistenciaExportarTablaTemporal)
 * filtran igual: empresa_id IS NULL OR empresa_id = @planta.
 */
class DiasFestivosModel extends CI_Model {

    private $conEmpresa = null;

    function __construct(){
        parent::__construct();
    }

    /** La columna empresa_id ya existe (script application/sql/festivos_por_empresa.sql). */
    public function porEmpresa(){
        if ($this->conEmpresa === null) $this->conEmpresa = $this->db->field_exists('empresa_id', 'DiasFestivos');
        return $this->conEmpresa;
    }

    /**
     * Lista los días festivos, opcionalmente filtrados por año y por empresa.
     * $empresa vacío = todos (de todas las empresas y de cada una); con valor = los de todas
     * las empresas más los de esa empresa.
     * La fecha se convierte explícitamente a VARCHAR (formato ISO YYYY-MM-DD) porque el driver
     * sqlsrv puede regresar las columnas DATE como objetos DateTime en vez de texto.
     */
    public function listar($anio = null, $empresa = null){
        $params = array();
        if ($this->porEmpresa()) {
            $sql = "SELECT d.id, d.anio, CONVERT(VARCHAR(10), d.fecha, 23) AS fecha, d.descripcion,
                           d.empresa_id, e.nombre AS empresa
                    FROM dbo.DiasFestivos d LEFT JOIN dbo.empresas e ON e.id = d.empresa_id
                    WHERE 1 = 1";
            if ($empresa !== null && $empresa !== '') {
                $sql .= " AND (d.empresa_id IS NULL OR d.empresa_id = ?)";
                $params[] = (int) $empresa;
            }
        } else {
            $sql = "SELECT d.id, d.anio, CONVERT(VARCHAR(10), d.fecha, 23) AS fecha, d.descripcion,
                           NULL AS empresa_id, NULL AS empresa
                    FROM dbo.DiasFestivos d WHERE 1 = 1";
        }
        if ($anio !== null && $anio !== '') {
            $sql .= " AND d.anio = ?";
            $params[] = $anio;
        }
        $sql .= $this->porEmpresa() ? " ORDER BY d.fecha, CASE WHEN d.empresa_id IS NULL THEN 0 ELSE 1 END, e.nombre" : " ORDER BY d.fecha";
        return $this->db->query($sql, $params)->result_array();
    }

    public function obtener($id){
        $col = $this->porEmpresa() ? 'empresa_id' : 'NULL AS empresa_id';
        $sql = "SELECT id, anio, CONVERT(VARCHAR(10), fecha, 23) AS fecha, descripcion, $col
                FROM dbo.DiasFestivos
                WHERE id = ?";
        return $this->db->query($sql, array($id))->row_array();
    }

    /**
     * anio se deriva de la fecha (YEAR(?)) para que nunca queden desincronizados.
     * $empresa null = todas las empresas.
     */
    public function agregar($fecha, $descripcion, $empresa = null){
        if (!$this->porEmpresa()) {
            return $this->db->query("INSERT INTO dbo.DiasFestivos (anio, fecha, descripcion) VALUES (YEAR(?), ?, ?)",
                array($fecha, $fecha, $descripcion));
        }
        return $this->db->query("INSERT INTO dbo.DiasFestivos (anio, fecha, descripcion, empresa_id) VALUES (YEAR(?), ?, ?, ?)",
            array($fecha, $fecha, $descripcion, $empresa === null ? null : (int) $empresa));
    }

    public function actualizar($id, $fecha, $descripcion, $empresa = null){
        if (!$this->porEmpresa()) {
            return $this->db->query("UPDATE dbo.DiasFestivos SET anio = YEAR(?), fecha = ?, descripcion = ? WHERE id = ?",
                array($fecha, $fecha, $descripcion, $id));
        }
        return $this->db->query("UPDATE dbo.DiasFestivos SET anio = YEAR(?), fecha = ?, descripcion = ?, empresa_id = ? WHERE id = ?",
            array($fecha, $fecha, $descripcion, $empresa === null ? null : (int) $empresa, $id));
    }

    public function eliminar($id){
        return $this->db->query("DELETE FROM dbo.DiasFestivos WHERE id = ?", array($id));
    }

    /**
     * Choque al guardar un festivo en esa fecha: ya hay uno de todas las empresas, o ya hay uno de la
     * misma empresa. Regresa '' si no choca, o el texto del aviso. $excluirId = el que se está editando.
     */
    public function choqueFecha($fecha, $empresa = null, $excluirId = null){
        $params = array($fecha);
        $excluir = '';
        if ($excluirId !== null && $excluirId !== '') { $excluir = " AND id <> ?"; }
        if (!$this->porEmpresa()) {
            if ($excluir) $params[] = $excluirId;
            $r = $this->db->query("SELECT COUNT(*) AS total FROM dbo.DiasFestivos WHERE fecha = ?$excluir", $params)->row_array();
            return $r['total'] > 0 ? 'Ya existe un festivo registrado en esa fecha.' : '';
        }
        if ($excluir) $params[] = $excluirId;
        $r = $this->db->query("SELECT SUM(CASE WHEN empresa_id IS NULL THEN 1 ELSE 0 END) AS todas,
                                      SUM(CASE WHEN empresa_id = ? THEN 1 ELSE 0 END) AS misma
                               FROM dbo.DiasFestivos WHERE fecha = ?$excluir",
            array_merge(array($empresa === null ? -1 : (int) $empresa), $params))->row_array();
        if ((int) $r['todas'] > 0) return 'Esa fecha ya es festivo para todas las empresas.';
        if ($empresa !== null && (int) $r['misma'] > 0) return 'Esa empresa ya tiene un festivo en esa fecha.';
        return '';
    }

    /** Compatibilidad: true si ya hay un festivo que choque (ver choqueFecha). */
    public function existeFecha($fecha, $excluirId = null, $empresa = null){
        return $this->choqueFecha($fecha, $empresa, $excluirId) !== '';
    }

    /**
     * Festivos entre dos fechas (fin exclusivo) agrupados para las pantallas de checadas:
     * [fecha => [0 => descripción (todas las empresas), empresa_id => descripción, ...]].
     */
    public function porFecha($desde = null, $hasta = null){
        $col = $this->porEmpresa() ? 'ISNULL(empresa_id, 0)' : '0';
        $sql = "SELECT CONVERT(VARCHAR(10), fecha, 23) AS fecha, $col AS empresa_id, descripcion FROM dbo.DiasFestivos WHERE 1 = 1";
        $params = array();
        if ($desde) { $sql .= " AND fecha >= ?"; $params[] = $desde; }
        if ($hasta) { $sql .= " AND fecha < ?"; $params[] = $hasta; }
        $res = array();
        foreach ($this->db->query($sql, $params)->result_array() as $f)
            $res[$f['fecha']][(int) $f['empresa_id']] = $f['descripcion'];
        return $res;
    }

    /**
     * Llama al proc dbo.GeneraDiasFestivos para poblar los 7 festivos oficiales (de todas las
     * empresas) del año dado. El proc evita duplicados, así que es seguro volver a llamarlo.
     */
    public function generarAnio($anio){
        return $this->db->query("EXEC dbo.GeneraDiasFestivos ?", array($anio))->result_array();
    }

    public function aniosDisponibles(){
        return $this->db->query("SELECT DISTINCT anio FROM dbo.DiasFestivos ORDER BY anio")->result_array();
    }
}
