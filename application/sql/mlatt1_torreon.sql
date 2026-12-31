-- =============================================================================
-- MLATT1 (2026-12-30): en Microsip todo Torreón quedó en un solo Firebird, el
-- MLATT1, que es el del servidor vinculado TERMINADO. Cada planta es un
-- departamento. El sistema conserva las empresas separadas: cada una lee de
-- MLATT1 solo a los empleados de su departamento (dbo.MicrosipDepto). Lo que no
-- esté asignado a otra empresa (TERMINADO, ADMON PRODUCCION...) sigue en
-- TERMINADO (10). desde = primer día de la semana 1 de 2027; las semanas
-- anteriores siguen en los Firebird de cada planta.
-- Solo cambian las vistas empleadosByte_* que usa ActualizaEmpleadosMicrosip.
-- =============================================================================
IF OBJECT_ID('dbo.MicrosipDepto') IS NULL
CREATE TABLE dbo.MicrosipDepto (
    empresa_id   INT          NOT NULL,
    departamento VARCHAR(100) NOT NULL,
    servidor     VARCHAR(50)  NOT NULL DEFAULT 'TERMINADO',
    desde        DATE         NOT NULL DEFAULT '2026-12-28',
    CONSTRAINT PK_MicrosipDepto PRIMARY KEY (empresa_id, departamento)
);
GO
MERGE dbo.MicrosipDepto AS t
USING (VALUES (1,'ACABADOS'),(2,'ADMINISTRACION'),(3,'CORTE'),(4,'DESARROLLO'),
              (6,'LAVANDERIA'),(7,'PLANCHAS'),(8,'PROCESOS')) AS s(empresa_id, departamento)
   ON t.empresa_id = s.empresa_id AND t.departamento = s.departamento
WHEN NOT MATCHED THEN INSERT (empresa_id, departamento) VALUES (s.empresa_id, s.departamento);
GO
IF OBJECT_ID('dbo.empleadosByte_MLATT1') IS NOT NULL DROP VIEW dbo.empleadosByte_MLATT1;
GO
-- Todos los empleados de MLATT1 (antes era la vista empleadosByte_TERMINADO)
CREATE VIEW [dbo].[empleadosByte_MLATT1] AS
SELECT e.EMPLEADO_ID
	  ,e.NO_BYTE
      ,e.NUMERO
      ,e.NOMBRE_COMPLETO
	  ,e.APELLIDO_PATERNO
      ,e.APELLIDO_MATERNO
      ,e.NOMBRES
	  ,e.ESTATUS
	  ,e.PUESTO_NO_ID
	  ,pa.NOMBRE AS NOMBRE_PUESTO
	  ,e.DEPTO_NO_ID
	  ,RTRIM(da.NOMBRE) AS NOMBRE_DEPARTAMENTO
	  ,e.RFC
	  ,e.REG_IMSS
	  ,e.FECHA_INGRESO
,e.SALARIO_DIARIO	 as salarioDiario
FROM  OPENQUERY(TERMINADO,'SELECT e.EMPLEADO_ID
	  ,le.NO_BYTE
      ,e.NUMERO
      ,e.NOMBRE_COMPLETO
	  ,e.APELLIDO_PATERNO
      ,e.APELLIDO_MATERNO
      ,e.NOMBRES
	  ,e.ESTATUS
	  ,e.PUESTO_NO_ID
	  ,e.DEPTO_NO_ID
	  ,e.RFC
	  ,e.REG_IMSS
	  ,e.FECHA_INGRESO
	  ,e.SALARIO_DIARIO
  FROM EMPLEADOS as e
  LEFT JOIN LIBRES_EMPLEADOS le ON(e.EMPLEADO_ID=le.EMPLEADO_ID)
  ') as e  INNER JOIN departamentos_TERMINADO as da ON(da.DEPTO_NO_ID=e.DEPTO_NO_ID)
  INNER JOIN puestos_TERMINADO as pa ON(pa.PUESTO_NO_ID=e.PUESTO_NO_ID)
 --WHERE e.ESTATUS IN('I','A')
GO
ALTER VIEW [dbo].[empleadosByte_TERMINADO] AS
-- MLATT1 menos los departamentos que son de otra empresa (dbo.MicrosipDepto)
SELECT e.* FROM dbo.empleadosByte_MLATT1 e
WHERE NOT EXISTS (SELECT 1 FROM dbo.MicrosipDepto md
                  WHERE md.servidor = 'TERMINADO' AND md.empresa_id <> 10
                    AND md.departamento = e.NOMBRE_DEPARTAMENTO COLLATE DATABASE_DEFAULT)
GO
ALTER VIEW [dbo].[empleadosByte_ACABADOS_ESPECIALES] AS
-- Desde MLATT1: solo su departamento (dbo.MicrosipDepto, empresa 1)
SELECT e.* FROM dbo.empleadosByte_MLATT1 e
JOIN dbo.MicrosipDepto md ON md.empresa_id = 1 AND md.servidor = 'TERMINADO'
 AND md.departamento = e.NOMBRE_DEPARTAMENTO COLLATE DATABASE_DEFAULT
GO
ALTER VIEW [dbo].[empleadosByte_ADMINISTRATIVO] AS
-- Desde MLATT1: solo su departamento (dbo.MicrosipDepto, empresa 2)
SELECT e.* FROM dbo.empleadosByte_MLATT1 e
JOIN dbo.MicrosipDepto md ON md.empresa_id = 2 AND md.servidor = 'TERMINADO'
 AND md.departamento = e.NOMBRE_DEPARTAMENTO COLLATE DATABASE_DEFAULT
GO
ALTER VIEW [dbo].[empleadosByte_CORTE] AS
-- Desde MLATT1: solo su departamento (dbo.MicrosipDepto, empresa 3)
SELECT e.* FROM dbo.empleadosByte_MLATT1 e
JOIN dbo.MicrosipDepto md ON md.empresa_id = 3 AND md.servidor = 'TERMINADO'
 AND md.departamento = e.NOMBRE_DEPARTAMENTO COLLATE DATABASE_DEFAULT
GO
ALTER VIEW [dbo].[empleadosByte_DESARROLLO] AS
-- Desde MLATT1: solo su departamento (dbo.MicrosipDepto, empresa 4)
SELECT e.* FROM dbo.empleadosByte_MLATT1 e
JOIN dbo.MicrosipDepto md ON md.empresa_id = 4 AND md.servidor = 'TERMINADO'
 AND md.departamento = e.NOMBRE_DEPARTAMENTO COLLATE DATABASE_DEFAULT
GO
ALTER VIEW [dbo].[empleadosByte_LAVANDERIA] AS
-- Desde MLATT1: solo su departamento (dbo.MicrosipDepto, empresa 6)
SELECT e.* FROM dbo.empleadosByte_MLATT1 e
JOIN dbo.MicrosipDepto md ON md.empresa_id = 6 AND md.servidor = 'TERMINADO'
 AND md.departamento = e.NOMBRE_DEPARTAMENTO COLLATE DATABASE_DEFAULT
GO
ALTER VIEW [dbo].[empleadosByte_PLANCHAS] AS
-- Desde MLATT1: solo su departamento (dbo.MicrosipDepto, empresa 7)
SELECT e.* FROM dbo.empleadosByte_MLATT1 e
JOIN dbo.MicrosipDepto md ON md.empresa_id = 7 AND md.servidor = 'TERMINADO'
 AND md.departamento = e.NOMBRE_DEPARTAMENTO COLLATE DATABASE_DEFAULT
GO
ALTER VIEW [dbo].[empleadosByte_PROCESOS_SECOS] AS
-- Desde MLATT1: solo su departamento (dbo.MicrosipDepto, empresa 8)
SELECT e.* FROM dbo.empleadosByte_MLATT1 e
JOIN dbo.MicrosipDepto md ON md.empresa_id = 8 AND md.servidor = 'TERMINADO'
 AND md.departamento = e.NOMBRE_DEPARTAMENTO COLLATE DATABASE_DEFAULT
GO
-- Limpieza única (2026-12-31): la sincronización del 30-dic, con la vista vieja,
-- metió en TERMINADO (10) a los empleados de las otras plantas que ya estaban en
-- MLATT1. Los que creó esa corrida (id > 658446) se borran; los que ya existían
-- como empleados viejos de TERMINADO y se reactivaron regresan a baja.
-- Ninguno tenía horarios, incidencias ni checadas en empresa 10.
;WITH m AS (
    SELECT CAST(e.NUMERO AS VARCHAR(20)) COLLATE DATABASE_DEFAULT AS num
    FROM dbo.empleadosByte_MLATT1 e
    JOIN dbo.MicrosipDepto md ON md.servidor = 'TERMINADO' AND md.empresa_id <> 10
     AND md.departamento = e.NOMBRE_DEPARTAMENTO COLLATE DATABASE_DEFAULT
)
SELECT x.id, x.ESTATUS INTO #dupTerm
FROM dbo.empleados x JOIN m ON m.num = x.empleado_id COLLATE DATABASE_DEFAULT
WHERE x.empresa_id = 10
  AND NOT EXISTS (SELECT 1 FROM dbo.horarios_empleado h WHERE h.empresa_id = 10 AND CAST(h.empleado_id AS VARCHAR(20)) = x.empleado_id COLLATE DATABASE_DEFAULT)
  AND NOT EXISTS (SELECT 1 FROM dbo.incidencias i WHERE i.empresa_id = 10 AND CAST(i.empleado_id AS VARCHAR(20)) = x.empleado_id COLLATE DATABASE_DEFAULT)
  AND NOT EXISTS (SELECT 1 FROM dbo.asistenciaBioStar a WHERE a.empresa_id = 10 AND a.anio >= 2027 AND CAST(a.Numero AS VARCHAR(20)) = x.empleado_id COLLATE DATABASE_DEFAULT);
DELETE e FROM dbo.empleados e JOIN #dupTerm d ON d.id = e.id WHERE e.id > 658446;
SELECT 'borrados' accion, @@ROWCOUNT n;
UPDATE e SET ESTATUS = 'B' FROM dbo.empleados e JOIN #dupTerm d ON d.id = e.id WHERE e.id <= 658446 AND e.ESTATUS <> 'B';
SELECT 'a baja' accion, @@ROWCOUNT n;
DROP TABLE #dupTerm;
GO
