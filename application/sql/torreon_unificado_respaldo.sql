-- =============================================================================
-- RESPALDO de torreon_unificado.sql (aplicado 2026-12-31 10:52, hora del servidor)
-- Guarda en dbo.RespaldoTorreon20261231 el valor ANTERIOR de cada registro que
-- cambió, para poder regresar con torreon_unificado_revertir.sql.
-- Los valores salen de la bitácora (ids 271435..272600 = la corrida del script)
-- y de lo que hizo el script (checadas, que no pasan por la bitácora).
-- Se puede correr varias veces: borra y vuelve a llenar el respaldo.
-- =============================================================================
SET NOCOUNT ON;
IF OBJECT_ID('dbo.RespaldoTorreon20261231') IS NULL
CREATE TABLE dbo.RespaldoTorreon20261231 (
    tabla      VARCHAR(40)  NOT NULL,
    id         BIGINT       NOT NULL,
    campo      VARCHAR(40)  NOT NULL,
    valorAntes VARCHAR(100) NULL,        -- NULL en accion BORRAR
    accion     VARCHAR(10)  NOT NULL,    -- PONER = regresar campo a valorAntes; BORRAR = el registro no existía
    CONSTRAINT PK_RespaldoTorreon20261231 PRIMARY KEY (tabla, id, campo)
);
DELETE FROM dbo.RespaldoTorreon20261231;

DECLARE @b1 INT = 271435, @b2 INT = 272600;
DECLARE @hora DATETIME = '20261231 10:52:00';

-- Empleados tocados por la corrida
SELECT DISTINCT CAST(b.llave AS INT) AS id INTO #emp
FROM dbo.Bitacora b WHERE b.tabla = 'empleados' AND b.id BETWEEN @b1 AND @b2;

-- a) altas nuevas en TORREON (no existían)
INSERT INTO dbo.RespaldoTorreon20261231 (tabla, id, campo, valorAntes, accion)
SELECT 'empleados', e.id, 'registro', NULL, 'BORRAR'
FROM dbo.empleados e JOIN #emp x ON x.id = e.id WHERE e.empresa_id = 10 AND e.id > 658820;
-- b) renglones viejos de TERMINADO que se reactivaron (estaban de baja)
INSERT INTO dbo.RespaldoTorreon20261231 (tabla, id, campo, valorAntes, accion)
SELECT 'empleados', e.id, 'ESTATUS', 'B', 'PONER'
FROM dbo.empleados e JOIN #emp x ON x.id = e.id WHERE e.empresa_id = 10 AND e.id <= 658820 AND e.ESTATUS = 'A';
-- c) renglones de su planta que quedaron de baja (estaban activos)
INSERT INTO dbo.RespaldoTorreon20261231 (tabla, id, campo, valorAntes, accion)
SELECT 'empleados', e.id, 'ESTATUS', 'A', 'PONER'
FROM dbo.empleados e JOIN #emp x ON x.id = e.id WHERE e.empresa_id IN (1,2,3,4,6,7,8) AND e.ESTATUS = 'B';

-- Checadas que pasaron a TORREON: estaban en la planta del empleado
INSERT INTO dbo.RespaldoTorreon20261231 (tabla, id, campo, valorAntes, accion)
SELECT 'checadas', c.id, 'idPlanta', CAST(MIN(p.empresa_id) AS VARCHAR(10)), 'PONER'
FROM dbo.checadas c
JOIN dbo.empleados p ON p.empresa_id IN (1,2,3,4,6,7,8) AND p.ESTATUS = 'B'
 AND p.empleado_id = LTRIM(RTRIM(CAST(c.usuarioid AS VARCHAR(20)))) COLLATE DATABASE_DEFAULT
JOIN #emp x ON x.id = p.id
WHERE c.idPlanta = 10 AND c.fecha >= '2026-12-28' AND c.fechaSubida < @hora
GROUP BY c.id;

-- Horarios copiados (no existían)
INSERT INTO dbo.RespaldoTorreon20261231 (tabla, id, campo, valorAntes, accion)
SELECT DISTINCT 'horarios_empleado', CAST(b.llave AS BIGINT), 'registro', NULL, 'BORRAR'
FROM dbo.Bitacora b WHERE b.tabla = 'horarios_empleado' AND b.accion = 'ALTA' AND b.id BETWEEN @b1 AND @b2;

-- Valor numérico de "campo":N en el JSON "antes" de la bitácora
-- (compat 110: sin JSON_VALUE)
;WITH b AS (
    SELECT b.tabla, CAST(b.llave AS BIGINT) AS id, b.antes,
           CASE b.tabla WHEN 'incidencias' THEN 'empresa_id' ELSE 'idPlanta' END AS campo
    FROM dbo.Bitacora b
    WHERE b.id BETWEEN @b1 AND @b2 AND b.accion = 'MODIFICACION'
      AND b.tabla IN ('incidencias', 'usuarios', 'RelojDispositivo')
), v AS (
    SELECT tabla, id, campo,
           SUBSTRING(antes, CHARINDEX('"' + campo + '":', antes) + LEN(campo) + 3, 12) AS resto
    FROM b WHERE CHARINDEX('"' + campo + '":', antes) > 0
)
INSERT INTO dbo.RespaldoTorreon20261231 (tabla, id, campo, valorAntes, accion)
SELECT tabla, id, campo, MIN(LEFT(resto, PATINDEX('%[^0-9]%', resto + 'x') - 1)), 'PONER'
FROM v
WHERE LEFT(resto, PATINDEX('%[^0-9]%', resto + 'x') - 1) <> '10'
GROUP BY tabla, id, campo;

-- Empresas, conexiones a Microsip y departamentos (todas estaban activas)
INSERT INTO dbo.RespaldoTorreon20261231 (tabla, id, campo, valorAntes, accion)
SELECT 'empresas', id, 'estatus', '1', 'PONER' FROM dbo.empresas WHERE id IN (1,2,3,4,5,6,7,8,9,18,41)
UNION ALL SELECT 'empresas', 10, 'nombre', 'TERMINADO', 'PONER'
UNION ALL SELECT 'MicrosipEmpresa', empresa_id, 'activo', '1', 'PONER' FROM dbo.MicrosipEmpresa WHERE empresa_id IN (1,2,3,4,5,6,7,8,9,18,41);

DROP TABLE #emp;
SELECT tabla, campo, accion, valorAntes, COUNT(*) n FROM dbo.RespaldoTorreon20261231 GROUP BY tabla, campo, accion, valorAntes ORDER BY tabla, campo, valorAntes;
GO
