-- =============================================================================
-- REVERTIR torreon_unificado.sql con dbo.RespaldoTorreon20261231
-- (lo llena torreon_unificado_respaldo.sql). Deja todo como quedó con
-- mlatt1_torreon.sql: cada planta es su propia empresa y lee de MLATT1 solo a
-- los de su departamento; TERMINADO (10) vuelve a llamarse así.
-- Lo que se capturó DESPUÉS de unificar en TORREON (horarios, incidencias,
-- checadas nuevas) se queda en TORREON: revisarlo a mano.
-- La asistencia de la semana 1 de cada planta se regenera con Procesar.
-- Todo en una transacción: si algo falla no cambia nada.
-- =============================================================================
SET NOCOUNT ON;
SET XACT_ABORT ON;
IF OBJECT_ID('dbo.RespaldoTorreon20261231') IS NULL
BEGIN RAISERROR('No existe dbo.RespaldoTorreon20261231', 16, 1); RETURN; END

BEGIN TRAN;
DECLARE @r TABLE (tabla VARCHAR(40), id BIGINT, campo VARCHAR(40), valorAntes VARCHAR(100), accion VARCHAR(10));
INSERT INTO @r SELECT tabla, id, campo, valorAntes, accion FROM dbo.RespaldoTorreon20261231;

-- Empresas y conexiones
UPDATE e SET estatus = CAST(r.valorAntes AS INT) FROM dbo.empresas e JOIN @r r ON r.tabla = 'empresas' AND r.campo = 'estatus' AND r.id = e.id;
UPDATE e SET nombre = r.valorAntes FROM dbo.empresas e JOIN @r r ON r.tabla = 'empresas' AND r.campo = 'nombre' AND r.id = e.id;
UPDATE m SET activo = CAST(r.valorAntes AS INT) FROM dbo.MicrosipEmpresa m JOIN @r r ON r.tabla = 'MicrosipEmpresa' AND r.id = m.empresa_id;

-- Departamentos de MLATT1 por empresa
MERGE dbo.MicrosipDepto AS t
USING (VALUES (1,'ACABADOS'),(2,'ADMINISTRACION'),(3,'CORTE'),(4,'DESARROLLO'),
              (6,'LAVANDERIA'),(7,'PLANCHAS'),(8,'PROCESOS')) AS s(empresa_id, departamento)
   ON t.empresa_id = s.empresa_id AND t.departamento = s.departamento
WHEN NOT MATCHED THEN INSERT (empresa_id, departamento) VALUES (s.empresa_id, s.departamento);

-- Horarios copiados y altas nuevas en TORREON
DELETE h FROM dbo.horarios_empleado h JOIN @r r ON r.tabla = 'horarios_empleado' AND r.accion = 'BORRAR' AND r.id = h.id;
SELECT 'horarios borrados' paso, @@ROWCOUNT n;
DELETE e FROM dbo.empleados e JOIN @r r ON r.tabla = 'empleados' AND r.accion = 'BORRAR' AND r.id = e.id;
SELECT 'empleados borrados de TORREON' paso, @@ROWCOUNT n;
UPDATE e SET ESTATUS = r.valorAntes FROM dbo.empleados e JOIN @r r ON r.tabla = 'empleados' AND r.campo = 'ESTATUS' AND r.id = e.id;
SELECT 'empleados con estatus anterior' paso, @@ROWCOUNT n;

-- Checadas, incidencias, usuarios y relojes
UPDATE c SET idPlanta = CAST(r.valorAntes AS INT) FROM dbo.checadas c JOIN @r r ON r.tabla = 'checadas' AND r.id = c.id;
SELECT 'checadas regresadas' paso, @@ROWCOUNT n;
UPDATE i SET empresa_id = CAST(r.valorAntes AS INT) FROM dbo.incidencias i JOIN @r r ON r.tabla = 'incidencias' AND r.id = i.id;
UPDATE u SET idPlanta = CAST(r.valorAntes AS INT) FROM dbo.usuarios u JOIN @r r ON r.tabla = 'usuarios' AND r.id = u.id;
UPDATE d SET idPlanta = CAST(r.valorAntes AS INT) FROM dbo.RelojDispositivo d JOIN @r r ON r.tabla = 'RelojDispositivo' AND r.id = d.id;

-- Asistencia de la semana 1 calculada en TORREON para los que regresan a su planta
DELETE a FROM dbo.asistenciaBioStar a
WHERE a.empresa_id = 10 AND a.anio = 2027 AND a.NoSemana = 1
  AND EXISTS (SELECT 1 FROM dbo.empleados p JOIN @r r ON r.tabla = 'empleados' AND r.valorAntes = 'A' AND r.id = p.id
              WHERE CAST(p.empleado_id AS VARCHAR(20)) = CAST(a.Numero AS VARCHAR(20)) COLLATE DATABASE_DEFAULT);
-- Prenómina (prenomina_torreon.sql): de regreso a PROCESOS_SECOS
DELETE FROM dbo.PrenominaConceptoMicrosip WHERE empresa_id = 10;
DELETE FROM dbo.PrenominaConfig WHERE empresa_id = 10;
UPDATE dbo.PrenominaConfig SET activo = 1 WHERE empresa_id = 8;
COMMIT;

SELECT empresa_id, COUNT(*) activos FROM dbo.empleados WHERE empresa_id IN (1,2,3,4,6,7,8,10) AND ESTATUS = 'A' GROUP BY empresa_id ORDER BY empresa_id;
GO
