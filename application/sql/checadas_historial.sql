-- =============================================
-- Historial de checadas (a prueba de cambios)
--   dbo.ChecadaHistorial      copia de cada checada desde que entra a dbo.checadas (bajada del reloj,
--                             importada o capturada) y de cada cambio o borrado posterior, con quién,
--                             cuándo y desde qué programa. NO se puede modificar ni borrar.
--   trg_checadas_historial    lo llena en TODOS los casos (web, procesos de SQL, RelojSync, directo en SQL)
--   dbo.ChecadaHistorialConsulta / dbo.ChecadaRestaurar   para la pantalla Reportes > Historial de checadas
-- Acciones: A = alta, C = cambio, B = borrada, R = restaurada desde el historial.
-- =============================================
USE [Nominas];
GO

IF OBJECT_ID('dbo.ChecadaHistorial') IS NULL
CREATE TABLE dbo.ChecadaHistorial (
    id               BIGINT IDENTITY(1,1) PRIMARY KEY,
    checadaId        INT            NOT NULL,
    accion           CHAR(1)        NOT NULL,
    cuando           DATETIME2(0)   NOT NULL DEFAULT SYSDATETIME(),
    quien            NVARCHAR(150)  NULL,
    programa         NVARCHAR(128)  NULL,
    equipo           NVARCHAR(128)  NULL,
    origen           VARCHAR(20)    NULL,        -- CARGA INICIAL para lo que ya existía al crear el historial
    -- La checada (en un cambio: como quedó)
    usuarioid        VARCHAR(150)   NULL,
    dia_id           VARCHAR(50)    NULL,
    fechahora        SMALLDATETIME  NULL,
    fecha            DATE           NULL,
    hora             TIME(0)        NULL,
    reloj            VARCHAR(150)   NULL,
    usuario_id       INT            NULL,
    fechaSubida      DATETIME       NULL,
    idPlanta         INT            NULL,
    usuarioid_norm   VARCHAR(50)    NULL,
    NoSemana         INT            NULL,
    anio             INT            NULL,
    -- En un cambio: cómo estaba antes
    antesUsuarioid   VARCHAR(150)   NULL,
    antesFechahora   SMALLDATETIME  NULL,
    antesReloj       VARCHAR(150)   NULL,
    antesIdPlanta    INT            NULL
);
GO
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_ChecadaHistorial_planta_fecha')
    CREATE INDEX IX_ChecadaHistorial_planta_fecha ON dbo.ChecadaHistorial (idPlanta, fechahora) INCLUDE (accion, usuarioid);
GO
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_ChecadaHistorial_checada')
    CREATE INDEX IX_ChecadaHistorial_checada ON dbo.ChecadaHistorial (checadaId);
GO
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_ChecadaHistorial_cuando')
    CREATE INDEX IX_ChecadaHistorial_cuando ON dbo.ChecadaHistorial (cuando) INCLUDE (accion, idPlanta);
GO

-- Nadie puede cambiar ni borrar el historial
CREATE OR ALTER TRIGGER dbo.trg_ChecadaHistorial_soloLectura ON dbo.ChecadaHistorial
INSTEAD OF UPDATE, DELETE
AS
BEGIN
    SET NOCOUNT ON;
    IF NOT EXISTS (SELECT 1 FROM deleted) RETURN;
    RAISERROR(N'El historial de checadas no se puede modificar ni borrar.', 16, 1);
    ROLLBACK TRANSACTION;
END
GO

-- Registra todo lo que le pasa a dbo.checadas
CREATE OR ALTER TRIGGER dbo.trg_checadas_historial ON dbo.checadas
AFTER INSERT, UPDATE, DELETE
AS
BEGIN
    SET NOCOUNT ON;
    IF NOT EXISTS (SELECT 1 FROM inserted) AND NOT EXISTS (SELECT 1 FROM deleted) RETURN;
    DECLARE @quien NVARCHAR(150) = dbo.fnBitacoraQuien(), @prog NVARCHAR(128) = APP_NAME(), @equipo NVARCHAR(128) = HOST_NAME();
    DECLARE @alta CHAR(1) = CASE WHEN CAST(SESSION_CONTEXT(N'checadaRestaurando') AS INT) = 1 THEN 'R' ELSE 'A' END;

    INSERT INTO dbo.ChecadaHistorial (checadaId, accion, quien, programa, equipo, usuarioid, dia_id, fechahora, fecha, hora, reloj,
                                      usuario_id, fechaSubida, idPlanta, usuarioid_norm, NoSemana, anio,
                                      antesUsuarioid, antesFechahora, antesReloj, antesIdPlanta)
    SELECT COALESCE(i.id, d.id),
           CASE WHEN d.id IS NULL THEN @alta WHEN i.id IS NULL THEN 'B' ELSE 'C' END,
           @quien, @prog, @equipo,
           COALESCE(i.usuarioid, d.usuarioid), COALESCE(i.dia_id, d.dia_id), COALESCE(i.fechahora, d.fechahora),
           COALESCE(i.fecha, d.fecha), COALESCE(i.hora, d.hora), COALESCE(i.reloj, d.reloj), COALESCE(i.usuario_id, d.usuario_id),
           COALESCE(i.fechaSubida, d.fechaSubida), COALESCE(i.idPlanta, d.idPlanta), COALESCE(i.usuarioid_norm, d.usuarioid_norm),
           COALESCE(i.NoSemana, d.NoSemana), COALESCE(i.anio, d.anio),
           CASE WHEN i.id IS NOT NULL THEN d.usuarioid END, CASE WHEN i.id IS NOT NULL THEN d.fechahora END,
           CASE WHEN i.id IS NOT NULL THEN d.reloj END, CASE WHEN i.id IS NOT NULL THEN d.idPlanta END
    FROM inserted i
    FULL OUTER JOIN deleted d ON d.id = i.id
    -- En un cambio solo se registra si cambió algo de la checada
    WHERE i.id IS NULL OR d.id IS NULL
       OR ISNULL(i.usuarioid, '') <> ISNULL(d.usuarioid, '') OR ISNULL(i.fechahora, '19000101') <> ISNULL(d.fechahora, '19000101')
       OR ISNULL(i.reloj, '') <> ISNULL(d.reloj, '') OR ISNULL(i.idPlanta, -1) <> ISNULL(d.idPlanta, -1)
       OR ISNULL(i.usuario_id, -1) <> ISNULL(d.usuario_id, -1);
END
GO

-- Carga inicial: lo que ya está en checadas entra como alta con su fecha de subida
IF NOT EXISTS (SELECT 1 FROM dbo.ChecadaHistorial)
    INSERT INTO dbo.ChecadaHistorial (checadaId, accion, cuando, quien, programa, origen, usuarioid, dia_id, fechahora, fecha, hora, reloj,
                                      usuario_id, fechaSubida, idPlanta, usuarioid_norm, NoSemana, anio)
    SELECT c.id, 'A', ISNULL(c.fechaSubida, c.fechahora), N'(ya existía al crear el historial)', NULL, 'CARGA INICIAL',
           c.usuarioid, c.dia_id, c.fechahora, c.fecha, c.hora, c.reloj, c.usuario_id, c.fechaSubida, c.idPlanta, c.usuarioid_norm, c.NoSemana, c.anio
    FROM dbo.checadas c;
GO

-- Consulta para la pantalla
CREATE OR ALTER PROCEDURE dbo.ChecadaHistorialConsulta
    @idPlanta INT,
    @desde    DATE,
    @hasta    DATE,
    @empleado VARCHAR(50) = NULL,
    @accion   CHAR(1) = NULL,      -- NULL = todas
    @porFecha CHAR(1) = 'C'        -- C = por fecha de la checada, M = por fecha del movimiento
AS
BEGIN
    SET NOCOUNT ON;
    DECLARE @hastaFin DATETIME2(0) = DATEADD(DAY, 1, CAST(@hasta AS DATETIME2(0)));
    SELECT TOP 5000 h.id, h.checadaId, h.accion, CONVERT(VARCHAR(19), h.cuando, 120) AS cuando, h.quien, h.programa, h.equipo, h.origen,
           h.usuarioid, CONVERT(VARCHAR(16), h.fechahora, 120) AS fechahora, h.reloj, h.idPlanta,
           h.antesUsuarioid, CONVERT(VARCHAR(16), h.antesFechahora, 120) AS antesFechahora, h.antesReloj, h.antesIdPlanta,
           CASE WHEN h.accion = 'B' AND NOT EXISTS (SELECT 1 FROM dbo.checadas c WHERE c.usuarioid = h.usuarioid COLLATE DATABASE_DEFAULT AND c.fechahora = h.fechahora
                                                     AND ISNULL(c.idPlanta, -1) = ISNULL(h.idPlanta, -1)) THEN 1 ELSE 0 END AS restaurable
    FROM dbo.ChecadaHistorial h
    WHERE (h.idPlanta = @idPlanta OR h.antesIdPlanta = @idPlanta)
      AND (@accion IS NULL OR h.accion = @accion)
      AND (@empleado IS NULL OR h.usuarioid = @empleado COLLATE DATABASE_DEFAULT OR h.usuarioid_norm = @empleado COLLATE DATABASE_DEFAULT OR h.antesUsuarioid = @empleado COLLATE DATABASE_DEFAULT)
      AND ((@porFecha = 'C' AND h.fechahora >= @desde AND h.fechahora < @hastaFin)
        OR (@porFecha = 'M' AND h.cuando >= @desde AND h.cuando < @hastaFin))
    ORDER BY h.fechahora, h.usuarioid, h.id;
END
GO

-- Vuelve a poner una checada borrada, tal como estaba
CREATE OR ALTER PROCEDURE dbo.ChecadaRestaurar
    @historialId BIGINT
AS
BEGIN
    SET NOCOUNT ON;
    DECLARE @h TABLE (usuarioid VARCHAR(150), dia_id VARCHAR(50), fechahora SMALLDATETIME, fecha DATE, hora TIME(0), reloj VARCHAR(150),
                      usuario_id INT, fechaSubida DATETIME, idPlanta INT, usuarioid_norm VARCHAR(50), NoSemana INT, anio INT);
    INSERT INTO @h SELECT usuarioid, dia_id, fechahora, fecha, hora, reloj, usuario_id, fechaSubida, idPlanta, usuarioid_norm, NoSemana, anio
                   FROM dbo.ChecadaHistorial WHERE id = @historialId AND accion = 'B';
    IF NOT EXISTS (SELECT 1 FROM @h) BEGIN SELECT 0 AS exito, N'Ese movimiento no es una checada borrada.' AS mensaje; RETURN; END;
    IF EXISTS (SELECT 1 FROM dbo.checadas c JOIN @h h ON c.usuarioid = h.usuarioid COLLATE DATABASE_DEFAULT AND c.fechahora = h.fechahora AND ISNULL(c.idPlanta, -1) = ISNULL(h.idPlanta, -1))
    BEGIN SELECT 0 AS exito, N'Esa checada ya está en el sistema.' AS mensaje; RETURN; END;

    EXEC sys.sp_set_session_context @key = N'checadaRestaurando', @value = 1;
    BEGIN TRY
        INSERT INTO dbo.checadas (usuarioid, dia_id, fechahora, fecha, hora, reloj, usuario_id, fechaSubida, idPlanta, NoSemana, anio)
        SELECT usuarioid, dia_id, fechahora, fecha, hora, reloj, usuario_id, fechaSubida, idPlanta, NoSemana, anio FROM @h;   -- usuarioid_norm es calculada
    END TRY
    BEGIN CATCH
        EXEC sys.sp_set_session_context @key = N'checadaRestaurando', @value = 0;
        SELECT 0 AS exito, ERROR_MESSAGE() AS mensaje;
        RETURN;
    END CATCH;
    EXEC sys.sp_set_session_context @key = N'checadaRestaurando', @value = 0;
    SELECT 1 AS exito, N'Checada restaurada. Vuelve a procesar la semana para que se refleje en la asistencia.' AS mensaje;
END
GO

-- Menú: Reportes > Historial de checadas, para quien ya ve el Historial de cambios (bitácora) o Respaldos
MERGE dbo.MenuOpcion AS t
USING (VALUES ('Reportes', 'Historial de checadas', 'historialChecadas', '<i class="fa fa-history"></i>', 345)) AS s (seccion, nombre, url, icono, orden)
ON t.url = s.url
WHEN NOT MATCHED THEN INSERT (seccion, nombre, url, icono, orden) VALUES (s.seccion, s.nombre, s.url, s.icono, s.orden);
GO
INSERT INTO dbo.UsuarioPermiso (idUsuario, idOpcion)
SELECT DISTINCT p.idUsuario, n.id
FROM dbo.UsuarioPermiso p
JOIN dbo.MenuOpcion o ON o.id = p.idOpcion AND o.url IN ('bitacora', 'controllerRespaldos')
CROSS JOIN (SELECT id FROM dbo.MenuOpcion WHERE url = 'historialChecadas') n
WHERE NOT EXISTS (SELECT 1 FROM dbo.UsuarioPermiso x WHERE x.idUsuario = p.idUsuario AND x.idOpcion = n.id);
GO
