-- =============================================================================
-- TORREÓN UNIFICADO (2026-12-31)
-- En Microsip todo Torreón quedó en un solo Firebird (MLATT1 = servidor vinculado
-- TERMINADO) y las plantas son departamentos. En el sistema la empresa TERMINADO
-- (10) pasa a llamarse TORREON y tiene a todos; ACABADOS_ESPECIALES,
-- ADMINISTRATIVO_MMS, CORTE, DESARROLLO, LAVANDERIA, PLANCHAS, PROCESOS_SECOS
-- y las vacías SEGUNDAS, IBAMENSUAL, TBG, DTLNOM2 se ocultan de todos los combos
-- (empresas.estatus = 0 y MicrosipEmpresa.activo = 0). Su historial queda
-- guardado con su id. Aplica desde la semana 1 de 2027 (2026-12-28).
-- Reemplaza la separación por departamento de mlatt1_torreon.sql.
-- =============================================================================
SET NOCOUNT ON;
DECLARE @desde DATE = '2026-12-28';
DECLARE @ocultas TABLE (id INT PRIMARY KEY);
INSERT INTO @ocultas VALUES (1),(2),(3),(4),(5),(6),(7),(8),(9),(18),(41);
DECLARE @plantas TABLE (id INT PRIMARY KEY);     -- las que tenían empleados que pasaron a MLATT1
INSERT INTO @plantas VALUES (1),(2),(3),(4),(6),(7),(8);

-- 1) MLATT1 completo es TORREON: sin departamentos asignados a otras empresas
DELETE FROM dbo.MicrosipDepto;

-- 2) Nombre y empresas ocultas
UPDATE dbo.empresas SET nombre = 'TORREON' WHERE id = 10 AND nombre <> 'TORREON';
UPDATE e SET estatus = 0 FROM dbo.empresas e JOIN @ocultas o ON o.id = e.id WHERE e.estatus <> 0;
UPDATE m SET activo = 0 FROM dbo.MicrosipEmpresa m JOIN @ocultas o ON o.id = m.empresa_id WHERE m.activo <> 0;
SELECT 'empresas ocultas' paso, @@ROWCOUNT n;

-- 3) Empleados: la sincronización da de alta en TORREON a todos los de MLATT1
EXEC dbo.ActualizaEmpleadosMicrosip;

-- Número de reloj (NO_BYTE) del renglón de su planta si en MLATT1 no lo trae
UPDATE t SET NO_BYTE = p.NO_BYTE
FROM dbo.empleados t
JOIN dbo.empleados p ON p.empleado_id = t.empleado_id AND p.ESTATUS = 'A'
JOIN @plantas pl ON pl.id = p.empresa_id
WHERE t.empresa_id = 10 AND t.ESTATUS = 'A' AND t.NO_BYTE IS NULL AND p.NO_BYTE IS NOT NULL;

-- Los empleados movidos: tabla de trabajo (renglón viejo en su planta + nuevo en TORREON)
SELECT p.id AS idViejo, p.empresa_id AS empresaVieja, p.empleado_id, t.id AS idNuevo
INTO #mov
FROM dbo.empleados p
JOIN @plantas pl ON pl.id = p.empresa_id
JOIN dbo.empleados t ON t.empresa_id = 10 AND t.ESTATUS = 'A' AND t.empleado_id = p.empleado_id
WHERE p.ESTATUS = 'A';
SELECT 'empleados movidos' paso, COUNT(*) n FROM #mov;

-- 4) Horarios: copia del horario vigente de su planta a TORREON
INSERT INTO dbo.horarios_empleado (empleado_id, empresa_id, descripcion, idhorario_lunes, idhorario_martes,
       idhorario_miercoles, idhorario_jueves, idhorario_viernes, idhorario_sabado, idhorario_domingo,
       fechaAsignacion, idEstatus, rotativo, cantidad, create_dtm)
SELECT h.empleado_id, 10, h.descripcion, h.idhorario_lunes, h.idhorario_martes,
       h.idhorario_miercoles, h.idhorario_jueves, h.idhorario_viernes, h.idhorario_sabado, h.idhorario_domingo,
       h.fechaAsignacion, 1, h.rotativo, h.cantidad, GETDATE()
FROM dbo.horarios_empleado h
JOIN #mov m ON m.empresaVieja = h.empresa_id AND m.empleado_id = h.empleado_id
WHERE h.idEstatus = 1
  AND NOT EXISTS (SELECT 1 FROM dbo.horarios_empleado x WHERE x.empresa_id = 10 AND x.empleado_id = h.empleado_id AND x.idEstatus = 1);
SELECT 'horarios copiados' paso, @@ROWCOUNT n;

-- 5) Incidencias vigentes desde la semana 1 pasan a TORREON
UPDATE i SET empresa_id = 10
FROM dbo.incidencias i
JOIN #mov m ON m.empresaVieja = i.empresa_id AND CAST(m.empleado_id AS VARCHAR(20)) = CAST(i.empleado_id AS VARCHAR(20))
WHERE i.fechaFin >= @desde;
SELECT 'incidencias movidas' paso, @@ROWCOUNT n;

-- 6) Checadas de la semana 1 en adelante pasan a TORREON
UPDATE c SET idPlanta = 10
FROM dbo.checadas c
JOIN #mov m ON m.empresaVieja = c.idPlanta AND CAST(m.empleado_id AS VARCHAR(20)) = LTRIM(RTRIM(CAST(c.usuarioid AS VARCHAR(20))))
WHERE c.fecha >= @desde;
SELECT 'checadas movidas' paso, @@ROWCOUNT n;

-- Asistencia ya calculada de la semana 1 en las plantas viejas (se recalcula en TORREON al Procesar)
DELETE a FROM dbo.asistenciaBioStar a JOIN @plantas pl ON pl.id = a.empresa_id WHERE a.anio = 2027 AND a.NoSemana = 1;
SELECT 'asistencia s1 borrada' paso, @@ROWCOUNT n;

-- 7) El renglón viejo queda de baja (ya no se sincroniza: su vista ya no regresa a nadie)
UPDATE p SET ESTATUS = 'B' FROM dbo.empleados p JOIN #mov m ON m.idViejo = p.id;
SELECT 'bajas en plantas viejas' paso, @@ROWCOUNT n;
DROP TABLE #mov;

-- 8) Usuarios y relojes
INSERT INTO dbo.UsuarioEmpresa (idUsuario, idEmpresa)
SELECT DISTINCT ue.idUsuario, 10 FROM dbo.UsuarioEmpresa ue JOIN @ocultas o ON o.id = ue.idEmpresa
WHERE NOT EXISTS (SELECT 1 FROM dbo.UsuarioEmpresa x WHERE x.idUsuario = ue.idUsuario AND x.idEmpresa = 10);
UPDATE u SET idPlanta = 10 FROM dbo.usuarios u JOIN @ocultas o ON o.id = u.idPlanta;
SELECT 'usuarios a TORREON' paso, @@ROWCOUNT n;
UPDATE r SET idPlanta = 10 FROM dbo.RelojDispositivo r JOIN @ocultas o ON o.id = r.idPlanta;
SELECT 'relojes a TORREON' paso, @@ROWCOUNT n;
GO
