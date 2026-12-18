<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Nómina con el mismo entorno que Microsip Nómina (solo administrador).
 * Cada carpeta de la barra vertical (Nóminas / Movimientos / Catálogos) se define aquí: consulta de Firebird
 * (OPENQUERY al Microsip de la empresa, solo lectura) y columnas de la vista. Mientras el sistema no
 * reemplace a Microsip, las carpetas muestran lo que hay en Microsip.
 */
class NominaEntornoModel extends CI_Model {

    const MAX_FILAS = 5000;

    /** Empleado (número y nombre) para las carpetas de movimientos. */
    const EMP = "TRIM(e.NUMERO) AS NUMERO, e.NOMBRE_COMPLETO AS EMPLEADO";

    /**
     * grupo, titulo, icono (font-awesome) y color, sql (con {desde}/{hasta} si la vista tiene período),
     * columnas: campo => [título, tipo (texto|num|dinero|fecha|fechahora|codigo), ancho]
     */
    public static function carpetas()
    {
        $emp = self::EMP;
        return array(
            /* ---------------- Nóminas ---------------- */
            'aperturas' => array('grupo' => 'Nóminas', 'titulo' => 'Aperturas de nómina', 'icono' => 'fa-folder-open', 'color' => '#d9a400', 'periodo' => true,
                'sql' => "SELECT n.NOMINA_ID AS ID, n.FECHA_PAGO AS FECHA_PAGO, n.FECHA_INICIAL AS FECHA_INICIAL, n.FECHA_FINAL AS FECHA_FINAL, n.TIPO_NOM AS TIPO_NOM, " .
                         "f.NOMBRE AS FRECUENCIA, n.DIAS_PERIODO AS DIAS, n.ULT_NOMINA_MES AS ULT_MES, n.APLICADO AS APLICADO, " .
                         "(SELECT COUNT(*) FROM PAGOS_NOMINA p WHERE p.NOMINA_ID = n.NOMINA_ID) AS PAGOS " .
                         "FROM NOMINAS n LEFT JOIN FRECUENCIAS_PAGO f ON f.FREPAG_ID = n.FREPAG_ID " .
                         "WHERE n.FECHA_PAGO BETWEEN '{desde}' AND '{hasta}' ORDER BY n.FECHA_PAGO DESC",
                'columnas' => array('FECHA_PAGO' => array('Fecha de pago', 'fecha', 100), 'TIPO_NOM' => array('Tipo', 'tiponom', 110),
                    'FRECUENCIA' => array('Frecuencia de pago', 'texto', 150), 'FECHA_INICIAL' => array('Del', 'fecha', 90), 'FECHA_FINAL' => array('Al', 'fecha', 90),
                    'DIAS' => array('Días', 'num', 60), 'PAGOS' => array('Pagos', 'num', 70), 'ULT_MES' => array('Última del mes', 'sino', 100), 'APLICADO' => array('Aplicada', 'sino', 80))),
            'excepciones' => array('grupo' => 'Nóminas', 'titulo' => 'Excepciones particulares', 'icono' => 'fa-user-times', 'color' => '#c0392b', 'periodo' => true,
                'sql' => "SELECT x.EXCEP_EMP_ID AS ID, n.FECHA_PAGO AS FECHA_PAGO, $emp, x.FALTAS AS FALTAS, x.HORAS_EXT AS HORAS_EXT, x.DIAS_INCAP AS DIAS_INCAP, " .
                         "x.DIAS_VAC AS DIAS_VAC, x.DIAS_A_COT AS DIAS_A_COT, x.SEPTIMO_DIA AS SEPTIMO " .
                         "FROM EXCEP_EMPLEADOS x JOIN NOMINAS n ON n.NOMINA_ID = x.NOMINA_ID JOIN EMPLEADOS e ON e.EMPLEADO_ID = x.EMPLEADO_ID " .
                         "WHERE n.FECHA_PAGO BETWEEN '{desde}' AND '{hasta}' ORDER BY n.FECHA_PAGO DESC, e.NUMERO",
                'columnas' => array('FECHA_PAGO' => array('Nómina', 'fecha', 95), 'NUMERO' => array('Número', 'num', 75), 'EMPLEADO' => array('Empleado', 'texto', 260),
                    'FALTAS' => array('Faltas', 'num', 65), 'HORAS_EXT' => array('Horas extra', 'num', 85), 'DIAS_INCAP' => array('Días incap.', 'num', 80),
                    'DIAS_VAC' => array('Días vac.', 'num', 75), 'DIAS_A_COT' => array('Días a cotizar', 'num', 95))),
            'excepcionesGen' => array('grupo' => 'Nóminas', 'titulo' => 'Excepciones generales', 'icono' => 'fa-users', 'color' => '#8e44ad', 'periodo' => true,
                'sql' => "SELECT x.EXCEP_GRAL_ID AS ID, n.FECHA_PAGO AS FECHA_PAGO, TRIM(c.CLAVE) AS CLAVE, c.NOMBRE AS CONCEPTO, x.CUOTA AS CUOTA, x.TIPO AS TIPO, " .
                         "d.NOMBRE AS DEPTO, p.NOMBRE AS PUESTO FROM EXCEP_GENERALES x JOIN NOMINAS n ON n.NOMINA_ID = x.NOMINA_ID " .
                         "LEFT JOIN CONCEPTOS_NO c ON c.CONCEPTO_NO_ID = x.CONCEPTO_NO_ID LEFT JOIN DEPTOS_NO d ON d.DEPTO_NO_ID = x.DEPTO_NO_ID " .
                         "LEFT JOIN PUESTOS_NO p ON p.PUESTO_NO_ID = x.PUESTO_NO_ID WHERE n.FECHA_PAGO BETWEEN '{desde}' AND '{hasta}' ORDER BY n.FECHA_PAGO DESC",
                'columnas' => array('FECHA_PAGO' => array('Nómina', 'fecha', 95), 'CLAVE' => array('Clave', 'texto', 70), 'CONCEPTO' => array('Concepto', 'texto', 230),
                    'CUOTA' => array('Cuota', 'dinero', 90), 'DEPTO' => array('Departamento', 'texto', 150), 'PUESTO' => array('Puesto', 'texto', 150))),
            'pagos' => array('grupo' => 'Nóminas', 'titulo' => 'Pagos de nómina', 'icono' => 'fa-money', 'color' => '#27ae60', 'periodo' => true,
                'sql' => "SELECT p.PAGO_NOMINA_ID AS ID, p.FECHA AS FECHA, n.TIPO_NOM AS TIPO_NOM, $emp, d.NOMBRE AS DEPTO, p.DIAS_TRAB AS DIAS, " .
                         "p.TOTAL_PERCEP AS PERCEPCIONES, p.TOTAL_RETEN AS DEDUCCIONES, p.TOTAL_PERCEP - p.TOTAL_RETEN AS NETO, p.FORMA_PAGO AS FORMA_PAGO, " .
                         "p.CFDI_CERTIFICADO AS TIMBRADO FROM PAGOS_NOMINA p JOIN NOMINAS n ON n.NOMINA_ID = p.NOMINA_ID JOIN EMPLEADOS e ON e.EMPLEADO_ID = p.EMPLEADO_ID " .
                         "LEFT JOIN DEPTOS_NO d ON d.DEPTO_NO_ID = p.DEPTO_NO_ID WHERE p.FECHA BETWEEN '{desde}' AND '{hasta}' ORDER BY p.FECHA DESC, e.NUMERO",
                'columnas' => array('FECHA' => array('Fecha', 'fecha', 90), 'TIPO_NOM' => array('Tipo', 'tiponom', 100), 'NUMERO' => array('Número', 'num', 75),
                    'EMPLEADO' => array('Empleado', 'texto', 250), 'DEPTO' => array('Departamento', 'texto', 140), 'DIAS' => array('Días', 'num', 55),
                    'PERCEPCIONES' => array('Percepciones', 'dinero', 105), 'DEDUCCIONES' => array('Deducciones', 'dinero', 100), 'NETO' => array('Neto', 'dinero', 100),
                    'TIMBRADO' => array('Timbrado', 'sino', 75))),

            /* ---------------- Movimientos ---------------- */
            'vacaciones' => array('grupo' => 'Movimientos', 'titulo' => 'Vacaciones', 'icono' => 'fa-sun-o', 'color' => '#e67e22', 'periodo' => true,
                'sql' => "SELECT v.VACACIONES_ID AS ID, v.FECHA_INICIAL AS FECHA, $emp, v.DIAS AS DIAS, v.DESCRIPCION AS DESCRIPCION, v.ESTATUS AS ESTATUS " .
                         "FROM VACACIONES v JOIN EMPLEADOS e ON e.EMPLEADO_ID = v.EMPLEADO_ID WHERE v.FECHA_INICIAL BETWEEN '{desde}' AND '{hasta}' ORDER BY v.FECHA_INICIAL DESC",
                'columnas' => array('FECHA' => array('Fecha inicial', 'fecha', 95), 'NUMERO' => array('Número', 'num', 75), 'EMPLEADO' => array('Empleado', 'texto', 260),
                    'DIAS' => array('Días', 'num', 55), 'DESCRIPCION' => array('Descripción', 'texto', 220), 'ESTATUS' => array('Estatus', 'estvac', 85))),
            'prestamos' => array('grupo' => 'Movimientos', 'titulo' => 'Préstamos', 'icono' => 'fa-handshake-o', 'color' => '#16a085', 'periodo' => true,
                'sql' => "SELECT x.PRESTAMO_EMP_ID AS ID, x.FECHA AS FECHA, $emp, c.NOMBRE AS CONCEPTO, x.IMPORTE AS IMPORTE, x.CUOTA AS CUOTA, " .
                         "x.FECHA_INI_RET AS INICIO, x.DESCRIPCION AS DESCRIPCION, x.ESTATUS AS ESTATUS FROM PRESTAMOS_EMP x JOIN EMPLEADOS e ON e.EMPLEADO_ID = x.EMPLEADO_ID " .
                         "LEFT JOIN CONCEPTOS_NO c ON c.CONCEPTO_NO_ID = x.CONCEPTO_NO_ID WHERE x.FECHA BETWEEN '{desde}' AND '{hasta}' ORDER BY x.FECHA DESC",
                'columnas' => array('FECHA' => array('Fecha', 'fecha', 90), 'NUMERO' => array('Número', 'num', 75), 'EMPLEADO' => array('Empleado', 'texto', 240),
                    'CONCEPTO' => array('Concepto', 'texto', 150), 'IMPORTE' => array('Importe', 'dinero', 95), 'CUOTA' => array('Cuota', 'dinero', 85),
                    'INICIO' => array('Inicia retención', 'fecha', 105), 'ESTATUS' => array('Estatus', 'estpres', 90))),
            'ahorro' => array('grupo' => 'Movimientos', 'titulo' => 'Retiros de ahorro', 'icono' => 'fa-university', 'color' => '#2980b9', 'periodo' => true,
                'sql' => "SELECT m.MOVTO_AHORRO_EMP_ID AS ID, m.FECHA AS FECHA, $emp, c.NOMBRE AS CONCEPTO, m.TIPO_MOVTO AS TIPO, m.IMPORTE AS IMPORTE, m.DESCRIPCION AS DESCRIPCION " .
                         "FROM MOVTOS_AHORRO_EMP m JOIN EMPLEADOS e ON e.EMPLEADO_ID = m.EMPLEADO_ID LEFT JOIN CONCEPTOS_NO c ON c.CONCEPTO_NO_ID = m.CONCEPTO_NO_ID " .
                         "WHERE m.FECHA BETWEEN '{desde}' AND '{hasta}' ORDER BY m.FECHA DESC",
                'columnas' => array('FECHA' => array('Fecha', 'fecha', 90), 'NUMERO' => array('Número', 'num', 75), 'EMPLEADO' => array('Empleado', 'texto', 240),
                    'CONCEPTO' => array('Concepto', 'texto', 170), 'TIPO' => array('Tipo', 'codigo', 55), 'IMPORTE' => array('Importe', 'dinero', 95), 'DESCRIPCION' => array('Descripción', 'texto', 200))),
            'incidencias' => array('grupo' => 'Movimientos', 'titulo' => 'Incidencias', 'icono' => 'fa-exchange', 'color' => '#2c3e50', 'periodo' => true,
                'sql' => "SELECT i.INCIDENCIA_ID AS ID, i.FECHA AS FECHA, $emp, i.TIPO AS TIPO, i.SALARIO_DIARIO AS SD, i.SALARIO_INTEG AS SBC, i.CAUSA_BAJA AS CAUSA " .
                         "FROM INCIDENCIAS i JOIN EMPLEADOS e ON e.EMPLEADO_ID = i.EMPLEADO_ID WHERE i.FECHA BETWEEN '{desde}' AND '{hasta}' ORDER BY i.FECHA DESC",
                'columnas' => array('FECHA' => array('Fecha', 'fecha', 90), 'NUMERO' => array('Número', 'num', 75), 'EMPLEADO' => array('Empleado', 'texto', 250),
                    'TIPO' => array('Tipo', 'tipoinc', 130), 'SD' => array('Salario diario', 'dinero', 100), 'SBC' => array('Salario integrado', 'dinero', 110), 'CAUSA' => array('Causa de baja', 'codigo', 100))),
            'asistencias' => array('grupo' => 'Movimientos', 'titulo' => 'Asistencias', 'icono' => 'fa-clock-o', 'color' => '#7f8c8d', 'periodo' => true,
                'sql' => "SELECT r.REGISTRO_ASISTENCIA_ID AS ID, r.FECHA_HORA_REGISTRO AS FECHA, $emp, r.TIPO AS TIPO, r.HORA_TURNO AS HORA_TURNO " .
                         "FROM REGISTROS_ASISTENCIA r JOIN EMPLEADOS e ON e.EMPLEADO_ID = r.EMPLEADO_ID WHERE r.FECHA_HORA_REGISTRO BETWEEN '{desde}' AND '{hasta} 23:59:59' ORDER BY r.FECHA_HORA_REGISTRO DESC",
                'columnas' => array('FECHA' => array('Fecha y hora', 'fechahora', 140), 'NUMERO' => array('Número', 'num', 75), 'EMPLEADO' => array('Empleado', 'texto', 260), 'TIPO' => array('Tipo', 'codigo', 60))),
            'viaticos' => array('grupo' => 'Movimientos', 'titulo' => 'Viáticos', 'icono' => 'fa-plane', 'color' => '#3498db', 'periodo' => true,
                'sql' => "SELECT v.VIATICO_NO_ID AS ID, v.FECHA AS FECHA, $emp, v.DESCRIPCION AS DESCRIPCION, v.ESTATUS AS ESTATUS " .
                         "FROM VIATICOS_NO v JOIN EMPLEADOS e ON e.EMPLEADO_ID = v.EMPLEADO_ID WHERE v.FECHA BETWEEN '{desde}' AND '{hasta}' ORDER BY v.FECHA DESC",
                'columnas' => array('FECHA' => array('Fecha', 'fecha', 90), 'NUMERO' => array('Número', 'num', 75), 'EMPLEADO' => array('Empleado', 'texto', 250),
                    'DESCRIPCION' => array('Descripción', 'texto', 260), 'ESTATUS' => array('Estatus', 'codigo', 70))),
            'incapacidades' => array('grupo' => 'Movimientos', 'titulo' => 'Incapacidades', 'icono' => 'fa-medkit', 'color' => '#e74c3c', 'periodo' => true,
                'sql' => "SELECT i.INCAPACIDAD_ID AS ID, i.FECHA AS FECHA, $emp, i.FOLIO AS FOLIO, i.RAMO AS RAMO, i.DIAS AS DIAS, i.PORCENTAJE AS PCT, i.DESCRIPCION AS DESCRIPCION " .
                         "FROM INCAPACIDADES i JOIN EMPLEADOS e ON e.EMPLEADO_ID = i.EMPLEADO_ID WHERE i.FECHA BETWEEN '{desde}' AND '{hasta}' ORDER BY i.FECHA DESC",
                'columnas' => array('FECHA' => array('Fecha', 'fecha', 90), 'NUMERO' => array('Número', 'num', 75), 'EMPLEADO' => array('Empleado', 'texto', 240),
                    'FOLIO' => array('Folio', 'texto', 90), 'RAMO' => array('Ramo', 'ramo', 140), 'DIAS' => array('Días', 'num', 55), 'DESCRIPCION' => array('Descripción', 'texto', 200))),
            'avisosInfonavit' => array('grupo' => 'Movimientos', 'titulo' => 'Avisos de Infonavit', 'icono' => 'fa-home', 'color' => '#c0392b', 'periodo' => false,
                'sql' => "SELECT a.AVISO_INFONAVIT_ID AS ID, a.FECHA_ULT_AVISO AS FECHA, a.NSS AS NSS, (SELECT FIRST 1 e.NOMBRE_COMPLETO FROM EMPLEADOS e WHERE e.REG_IMSS = a.NSS) AS EMPLEADO, " .
                         "a.NUM_CREDITO AS CREDITO, a.TIPO_AVISO AS TIPO_AVISO, a.TIPO_DESCUENTO AS TIPO_DESC, a.MONTO_DESCUENTO AS MONTO, a.FACTOR_DESCUENTO AS FACTOR " .
                         "FROM AVISOS_INFONAVIT a ORDER BY a.FECHA_ULT_AVISO DESC",
                'columnas' => array('FECHA' => array('Último aviso', 'fecha', 95), 'NSS' => array('NSS', 'texto', 110), 'EMPLEADO' => array('Empleado', 'texto', 240),
                    'CREDITO' => array('Crédito', 'texto', 110), 'TIPO_AVISO' => array('Aviso', 'codigo', 60), 'TIPO_DESC' => array('Descuento', 'codigo', 75), 'MONTO' => array('Monto', 'dinero', 90))),

            /* ---------------- Catálogos ---------------- */
            'empleados' => array('grupo' => 'Catálogos', 'titulo' => 'Empleados', 'icono' => 'fa-user', 'color' => '#c0392b', 'periodo' => false, 'filtroEstatus' => true,
                'sql' => "SELECT e.EMPLEADO_ID AS ID, TRIM(e.NUMERO) AS NUMERO, e.NOMBRE_COMPLETO AS NOMBRE, d.NOMBRE AS DEPTO, p.NOMBRE AS PUESTO, f.NOMBRE AS FRECUENCIA, " .
                         "e.SALARIO_DIARIO AS SD, e.SALARIO_INTEG AS SBC, e.FECHA_INGRESO AS INGRESO, e.RFC AS RFC, e.CURP AS CURP, e.REG_IMSS AS NSS, e.ESTATUS AS ESTATUS " .
                         "FROM EMPLEADOS e LEFT JOIN DEPTOS_NO d ON d.DEPTO_NO_ID = e.DEPTO_NO_ID LEFT JOIN PUESTOS_NO p ON p.PUESTO_NO_ID = e.PUESTO_NO_ID " .
                         "LEFT JOIN FRECUENCIAS_PAGO f ON f.FREPAG_ID = e.FREPAG_ID {estatus} ORDER BY e.NUMERO",
                'columnas' => array('NUMERO' => array('Número', 'num', 75), 'NOMBRE' => array('Nombre', 'texto', 260), 'DEPTO' => array('Departamento', 'texto', 140),
                    'PUESTO' => array('Puesto', 'texto', 140), 'SD' => array('Salario diario', 'dinero', 95), 'SBC' => array('Salario integrado', 'dinero', 105),
                    'INGRESO' => array('Ingreso', 'fecha', 90), 'RFC' => array('RFC', 'texto', 115), 'NSS' => array('NSS', 'texto', 105), 'ESTATUS' => array('Estatus', 'estemp', 70))),
            'conceptos' => array('grupo' => 'Catálogos', 'titulo' => 'Conceptos', 'icono' => 'fa-list-alt', 'color' => '#8e44ad', 'periodo' => false,
                'sql' => "SELECT c.CONCEPTO_NO_ID AS ID, TRIM(c.CLAVE) AS CLAVE, c.NOMBRE AS NOMBRE, c.NATURALEZA AS NATURALEZA, c.TIPO AS TIPO, c.TIPO_SAT AS TIPO_SAT, " .
                         "c.TIPO_CALC AS TIPO_CALC, c.OCULTO AS OCULTO FROM CONCEPTOS_NO c ORDER BY c.NATURALEZA DESC, c.CLAVE",
                'columnas' => array('CLAVE' => array('Clave', 'texto', 70), 'NOMBRE' => array('Nombre', 'texto', 320), 'NATURALEZA' => array('Naturaleza', 'naturaleza', 100),
                    'TIPO_SAT' => array('Tipo SAT', 'num', 70), 'OCULTO' => array('Oculto', 'sino', 65))),
            'frecuencias' => array('grupo' => 'Catálogos', 'titulo' => 'Frecuencias de pago', 'icono' => 'fa-calendar', 'color' => '#2980b9', 'periodo' => false,
                'sql' => "SELECT f.FREPAG_ID AS ID, f.NOMBRE AS NOMBRE, f.DIAS_PERIODO AS DIAS, f.DIAS_A_COT AS DIAS_COT, f.PERIODICIDAD_SAT AS SAT, f.HACER_AJUSTE AS AJUSTE, " .
                         "f.HACER_DEVOL AS DEVOL, f.CALC_ISR AS ISR, f.CALC_IMSS AS IMSS FROM FRECUENCIAS_PAGO f ORDER BY f.NOMBRE",
                'columnas' => array('NOMBRE' => array('Nombre', 'texto', 200), 'DIAS' => array('Días del período', 'num', 110), 'DIAS_COT' => array('Días a cotizar', 'num', 100),
                    'SAT' => array('Periodicidad SAT', 'texto', 110), 'AJUSTE' => array('Ajustar ISR', 'sino', 85), 'DEVOL' => array('Devolver ISR', 'sino', 90))),
            'puestos' => array('grupo' => 'Catálogos', 'titulo' => 'Puestos', 'icono' => 'fa-id-badge', 'color' => '#d35400', 'periodo' => false,
                'sql' => "SELECT p.PUESTO_NO_ID AS ID, p.NOMBRE AS NOMBRE, p.SUELDO_DIARIO AS SD_MIN, p.SUELDO_DIARIO_MAX AS SD_MAX FROM PUESTOS_NO p ORDER BY p.NOMBRE",
                'columnas' => array('NOMBRE' => array('Nombre', 'texto', 300), 'SD_MIN' => array('Sueldo diario', 'dinero', 105), 'SD_MAX' => array('Sueldo diario máximo', 'dinero', 140))),
            'departamentos' => array('grupo' => 'Catálogos', 'titulo' => 'Departamentos', 'icono' => 'fa-sitemap', 'color' => '#16a085', 'periodo' => false,
                'sql' => "SELECT d.DEPTO_NO_ID AS ID, d.NOMBRE AS NOMBRE, (SELECT COUNT(*) FROM EMPLEADOS e WHERE e.DEPTO_NO_ID = d.DEPTO_NO_ID AND e.ESTATUS = 'A') AS ACTIVOS FROM DEPTOS_NO d ORDER BY d.NOMBRE",
                'columnas' => array('NOMBRE' => array('Nombre', 'texto', 320), 'ACTIVOS' => array('Empleados activos', 'num', 120))),
            'turnos' => array('grupo' => 'Catálogos', 'titulo' => 'Turnos', 'icono' => 'fa-hourglass-half', 'color' => '#7f8c8d', 'periodo' => false,
                'sql' => "SELECT t.TURNO_ID AS ID, t.NOMBRE AS NOMBRE, t.TOLERANCIA_ENTRADA AS TOL_ENT, t.TOLERANCIA_RETARDO AS TOL_RET, t.TOLERANCIA_SALIDA AS TOL_SAL FROM TURNOS t ORDER BY t.NOMBRE",
                'columnas' => array('NOMBRE' => array('Nombre', 'texto', 260), 'TOL_ENT' => array('Tolerancia entrada', 'num', 120), 'TOL_RET' => array('Tolerancia retardo', 'num', 120), 'TOL_SAL' => array('Tolerancia salida', 'num', 115))),
            'tablas' => array('grupo' => 'Catálogos', 'titulo' => 'Tablas', 'icono' => 'fa-table', 'color' => '#27ae60', 'periodo' => false,
                'sql' => "SELECT t.TABLA_NO_ID AS ID, t.NOMBRE AS NOMBRE, t.ANO AS ANIO, tt.NOMBRE AS TIPO FROM TABLAS_NO t LEFT JOIN TIPOS_TABLAS_NO tt ON tt.TIPO_TABLA_NO_ID = t.TIPO_TABLA_NO_ID ORDER BY t.ANO DESC, t.NOMBRE",
                'columnas' => array('NOMBRE' => array('Nombre', 'texto', 280), 'TIPO' => array('Tipo de tabla', 'texto', 220), 'ANIO' => array('Año', 'num', 60))),
            'registros' => array('grupo' => 'Catálogos', 'titulo' => 'Registros patronales', 'icono' => 'fa-building', 'color' => '#34495e', 'periodo' => false,
                'sql' => "SELECT r.REG_PATRONAL_ID AS ID, r.NUM_REG_PATRONAL AS REGISTRO, r.DESCRIPCION AS DESCRIPCION, r.PRIMA_RIESGO AS PRIMA, r.CLASE_RIESGO_SAT AS CLASE FROM REG_PATRONALES r ORDER BY r.NUM_REG_PATRONAL",
                'columnas' => array('REGISTRO' => array('Registro patronal', 'texto', 130), 'DESCRIPCION' => array('Descripción', 'texto', 240), 'PRIMA' => array('Prima de riesgo', 'num', 110), 'CLASE' => array('Clase', 'texto', 60))),
        );
    }

    /** Filas de una carpeta. */
    public function carpeta($empresaId, $clave, $desde, $hasta, $estatus)
    {
        $c = self::carpetas();
        if (!isset($c[$clave])) throw new Exception('Carpeta desconocida.');
        $sql = str_replace(array('{desde}', '{hasta}'), array($desde, $hasta), $c[$clave]['sql']);
        $sql = str_replace('{estatus}', $estatus === 'A' ? "WHERE e.ESTATUS = 'A'" : ($estatus === 'B' ? "WHERE e.ESTATUS <> 'A'" : ''), $sql);
        $sql = preg_replace('/^SELECT /', 'SELECT FIRST ' . (self::MAX_FILAS + 1) . ' ', $sql);
        $this->load->model('NominaModel');
        $filas = $this->NominaModel->openquery($empresaId, $sql);
        foreach ($filas as &$f) foreach ($f as $k => $v) {
            if ($v instanceof DateTime) $f[$k] = $v->format('Y-m-d H:i:s');
            elseif (is_string($v)) $f[$k] = rtrim($v);
        }
        $mas = count($filas) > self::MAX_FILAS;
        if ($mas) array_pop($filas);
        return array('filas' => $filas, 'mas' => $mas);
    }
}
