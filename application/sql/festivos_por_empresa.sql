USE [Nominas];
GO
-- =====================================================================
-- Días festivos POR EMPRESA (2026-12-23)
-- dbo.DiasFestivos.empresa_id: NULL = festivo de todas las empresas (los oficiales);
-- con valor = solo esa empresa. Origen: joseluis (NAZARENO) agregó el 24-dic y
-- quedó como festivo para todas las plantas.
-- Después de este script aplicar también ActualizaChecadasBiostarDias.sql y
-- ConsultaAsistenciaExportarTablaTemporal.sql (ya filtran por @planta).
-- =====================================================================
IF COL_LENGTH('dbo.DiasFestivos', 'empresa_id') IS NULL
    ALTER TABLE dbo.DiasFestivos ADD empresa_id INT NULL;
GO
-- La fecha ya no es única: es única por fecha + empresa (un solo festivo "de todas" por fecha)
IF EXISTS (SELECT 1 FROM sys.key_constraints WHERE name = 'UQ_DiasFestivos_Fecha' AND parent_object_id = OBJECT_ID('dbo.DiasFestivos'))
    ALTER TABLE dbo.DiasFestivos DROP CONSTRAINT UQ_DiasFestivos_Fecha;
GO
IF EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_DiasFestivos_fecha_empresa' AND object_id = OBJECT_ID('dbo.DiasFestivos'))
    DROP INDEX IX_DiasFestivos_fecha_empresa ON dbo.DiasFestivos;
GO
IF NOT EXISTS (SELECT 1 FROM sys.key_constraints WHERE name = 'UQ_DiasFestivos_Fecha_Empresa' AND parent_object_id = OBJECT_ID('dbo.DiasFestivos'))
    ALTER TABLE dbo.DiasFestivos ADD CONSTRAINT UQ_DiasFestivos_Fecha_Empresa UNIQUE (fecha, empresa_id);
GO
-- La bitácora arma su JSON con las columnas de la tabla: regenerar el trigger
-- (avisa "Bitácora activa en dbo.DiasFestivos" con un PRINT; no es error)
EXEC dbo.BitacoraCrearTrigger 'DiasFestivos';
GO
-- 24-dic-2026 (id 52, "NAVIDAD"): solo NAZARENO1, NAZARENO2, NAZARENO3 y DELTA3 (decisión del usuario)
UPDATE dbo.DiasFestivos SET empresa_id = 11 WHERE id = 52 AND fecha = '2026-12-24' AND empresa_id IS NULL;
GO
INSERT INTO dbo.DiasFestivos (anio, fecha, descripcion, empresa_id)
SELECT 2026, '2026-12-24', 'NAVIDAD', e.id
FROM dbo.empresas e
WHERE e.id IN (12, 13, 34)
  AND NOT EXISTS (SELECT 1 FROM dbo.DiasFestivos d WHERE d.fecha = '2026-12-24' AND d.empresa_id = e.id);
GO
-- Los oficiales se generan para todas las empresas; uno de una sola empresa no impide generar el oficial
CREATE OR ALTER PROCEDURE dbo.GeneraDiasFestivos
    @anio INT
AS
BEGIN
    SET NOCOUNT ON;

    -- 1 de enero -- Año Nuevo
    IF NOT EXISTS (SELECT 1 FROM dbo.DiasFestivos WHERE empresa_id IS NULL AND fecha = DATEFROMPARTS(@anio,1,1))
        INSERT INTO dbo.DiasFestivos (anio, fecha, descripcion)
        VALUES (@anio, DATEFROMPARTS(@anio,1,1), 'Año Nuevo');

    -- Primer lunes de febrero -- Día de la Constitución (conmemora el 5 feb)
    DECLARE @primerDiaFeb DATE = DATEFROMPARTS(@anio,2,1);
    DECLARE @isoFeb INT = (DATEPART(WEEKDAY, @primerDiaFeb) + @@DATEFIRST - 2) % 7 + 1;
    DECLARE @primerLunesFeb DATE = DATEADD(DAY, (1 - @isoFeb + 7) % 7, @primerDiaFeb);
    IF NOT EXISTS (SELECT 1 FROM dbo.DiasFestivos WHERE empresa_id IS NULL AND fecha = @primerLunesFeb)
        INSERT INTO dbo.DiasFestivos (anio, fecha, descripcion)
        VALUES (@anio, @primerLunesFeb, 'Día de la Constitución (1er lunes de febrero)');

    -- Tercer lunes de marzo -- Natalicio de Benito Juárez (conmemora el 21 mar)
    DECLARE @primerDiaMar DATE = DATEFROMPARTS(@anio,3,1);
    DECLARE @isoMar INT = (DATEPART(WEEKDAY, @primerDiaMar) + @@DATEFIRST - 2) % 7 + 1;
    DECLARE @primerLunesMar DATE = DATEADD(DAY, (1 - @isoMar + 7) % 7, @primerDiaMar);
    DECLARE @tercerLunesMar DATE = DATEADD(DAY, 14, @primerLunesMar);
    IF NOT EXISTS (SELECT 1 FROM dbo.DiasFestivos WHERE empresa_id IS NULL AND fecha = @tercerLunesMar)
        INSERT INTO dbo.DiasFestivos (anio, fecha, descripcion)
        VALUES (@anio, @tercerLunesMar, 'Natalicio de Benito Juárez (3er lunes de marzo)');

    -- 1 de mayo -- Día del Trabajo
    IF NOT EXISTS (SELECT 1 FROM dbo.DiasFestivos WHERE empresa_id IS NULL AND fecha = DATEFROMPARTS(@anio,5,1))
        INSERT INTO dbo.DiasFestivos (anio, fecha, descripcion)
        VALUES (@anio, DATEFROMPARTS(@anio,5,1), 'Día del Trabajo');

    -- 16 de septiembre -- Día de la Independencia
    IF NOT EXISTS (SELECT 1 FROM dbo.DiasFestivos WHERE empresa_id IS NULL AND fecha = DATEFROMPARTS(@anio,9,16))
        INSERT INTO dbo.DiasFestivos (anio, fecha, descripcion)
        VALUES (@anio, DATEFROMPARTS(@anio,9,16), 'Día de la Independencia');

    -- Tercer lunes de noviembre -- Día de la Revolución (conmemora el 20 nov)
    DECLARE @primerDiaNov DATE = DATEFROMPARTS(@anio,11,1);
    DECLARE @isoNov INT = (DATEPART(WEEKDAY, @primerDiaNov) + @@DATEFIRST - 2) % 7 + 1;
    DECLARE @primerLunesNov DATE = DATEADD(DAY, (1 - @isoNov + 7) % 7, @primerDiaNov);
    DECLARE @tercerLunesNov DATE = DATEADD(DAY, 14, @primerLunesNov);
    IF NOT EXISTS (SELECT 1 FROM dbo.DiasFestivos WHERE empresa_id IS NULL AND fecha = @tercerLunesNov)
        INSERT INTO dbo.DiasFestivos (anio, fecha, descripcion)
        VALUES (@anio, @tercerLunesNov, 'Día de la Revolución (3er lunes de noviembre)');

    -- 25 de diciembre -- Navidad
    IF NOT EXISTS (SELECT 1 FROM dbo.DiasFestivos WHERE empresa_id IS NULL AND fecha = DATEFROMPARTS(@anio,12,25))
        INSERT INTO dbo.DiasFestivos (anio, fecha, descripcion)
        VALUES (@anio, DATEFROMPARTS(@anio,12,25), 'Navidad');

    SELECT * FROM dbo.DiasFestivos WHERE anio = @anio AND empresa_id IS NULL ORDER BY fecha;
END

GO
-- ActualizaChecadas: checada automática del 10056; festivo = de todas o de la empresa de ese empleado
-- =============================================
-- Author:		Edgar Madrigal
-- Create date: 2018-11-30
-- Description:	Consulta Asistencia
-- EXEC [dbo].[ActualizaChecadas]
-- =============================================
CREATE OR ALTER PROCEDURE [dbo].[ActualizaChecadas]
AS
BEGIN
    SET NOCOUNT ON;

    DECLARE @DiaSemana INT;
    DECLARE @HoraRandom VARCHAR(8);
    DECLARE @NumeroEmpleado VARCHAR(10) = '10056';

    DECLARE @SemanaActual INT;
    DECLARE @FechaHora DATETIME;

    -----------------------------------------------------
    -- Semana inicia en lunes
    -----------------------------------------------------
    SET DATEFIRST 1;

    SET @DiaSemana = DATEPART(WEEKDAY, GETDATE());

    -----------------------------------------------------
    -- NO GENERAR EN SÁBADOS O DOMINGOS
    -----------------------------------------------------
    IF @DiaSemana IN (6,7)
    BEGIN
        PRINT 'Fin de semana';
        RETURN;
    END;

    -----------------------------------------------------
    -- NO GENERAR EN DÍAS FESTIVOS
    -----------------------------------------------------
    IF EXISTS
    (
        SELECT 1
        FROM dbo.DiasFestivos
        WHERE fecha = CAST(GETDATE() AS DATE)
          AND (empresa_id IS NULL OR empresa_id IN (SELECT e.empresa_id FROM dbo.empleados e WHERE e.empleado_id = @NumeroEmpleado))
    )
    BEGIN
        PRINT 'Día festivo';
        RETURN;
    END;

    -----------------------------------------------------
    -- NO DUPLICAR CHECADA DEL DÍA
    -----------------------------------------------------
    IF EXISTS
    (
        SELECT 1
        FROM Checadas
        WHERE usuarioid = @NumeroEmpleado
          AND CAST(fechahora AS DATE) = CAST(GETDATE() AS DATE)
    )
    BEGIN
        PRINT 'Ya existe checada para hoy';
        RETURN;
    END;

    -----------------------------------------------------
    -- HORA ALEATORIA ENTRE 07:35 Y 08:00
    -----------------------------------------------------
    SET @HoraRandom =
    CONVERT
    (
        VARCHAR(8),
        DATEADD
        (
            SECOND,
            ABS(CHECKSUM(NEWID())) % 1501,
            CAST('07:35:00' AS TIME)
        ),
        108
    );

    -----------------------------------------------------
    -- SEMANA ACTUAL
    -----------------------------------------------------
    SET @SemanaActual = DATEPART(WEEK, GETDATE());

    -----------------------------------------------------
    -- FECHA Y HORA COMPLETA
    -----------------------------------------------------
    SET @FechaHora =
    CAST
    (
        CONVERT(VARCHAR(10), GETDATE(), 120)
        + ' ' +
        @HoraRandom
    AS DATETIME);

    -----------------------------------------------------
    -- INSERTAR ENTRADA
    -----------------------------------------------------
    INSERT INTO Checadas
    (
        usuarioid,
        dia_id,
        fechahora,
        fecha,
        hora,
        reloj,
        usuario_id,
        fechaSubida,
        idPlanta,
        NoSemana,
        anio
    )
    SELECT TOP 1
        usuarioid,
        @DiaSemana,
        @FechaHora,
        CAST(@FechaHora AS DATE),
        @HoraRandom,
        reloj,
        usuario_id,
        GETDATE(),
        44,
        @SemanaActual,
        YEAR(@FechaHora)
    FROM Checadas
    WHERE usuarioid = @NumeroEmpleado
    ORDER BY fechahora DESC;


--    SET NOCOUNT ON;

--    DECLARE @DiaSemana INT;
--    DECLARE @HoraRandom VARCHAR(8);
--    DECLARE @NumeroEmpleado VARCHAR(10) = '10056';

--    DECLARE @SemanaActual INT;
--    DECLARE @SemanaAnterior INT;
--    DECLARE @FechaInicial DATE;
--    DECLARE @FechaFinal DATE;

--    -----------------------------------------------------
--    -- Semana inicia en lunes
--    -----------------------------------------------------
--    SET DATEFIRST 1;

--    SET @DiaSemana = DATEPART(WEEKDAY, GETDATE());

--    SET @HoraRandom =
--    CONVERT(
--        VARCHAR(8),
--        DATEADD(
--            SECOND,
--            ABS(CHECKSUM(NEWID())) % 1501,
--            CAST('07:35:00' AS TIME)
--        ),
--        108
--    );

--    -----------------------------------------------------
--    -- Semana actual y anterior
--    -----------------------------------------------------
--    SET @SemanaActual = DATEPART(WEEK, GETDATE());
--    SET @SemanaAnterior = @SemanaActual - 1;

--    -----------------------------------------------------
--    -- Lunes actual
--    -----------------------------------------------------
--    SET @FechaInicial = DATEADD(DAY, 1 - DATEPART(WEEKDAY, GETDATE()), CAST(GETDATE() AS DATE));

--    -----------------------------------------------------
--    -- Domingo actual
--    -----------------------------------------------------
--    SET @FechaFinal = DATEADD(DAY, 6, @FechaInicial);

--    DECLARE @FechaHora DATETIME;

--SET @FechaHora =
--    CAST(
--        CONVERT(varchar(10),GETDATE(),120) + ' ' + @HoraRandom
--    AS DATETIME);
--    -----------------------------------------------------
--    -- CREAR REGISTRO SI NO EXISTE
--    -----------------------------------------------------

--    SET NOCOUNT ON;
--INSERT INTO Checadas
--(
--    usuarioid,
--    dia_id,
--    fechahora,
--    fecha,
--    hora,
--    reloj,
--    usuario_id,
--    fechaSubida,
--    idPlanta,
--    NoSemana,
--    anio
--)
--SELECT TOP 1
--    usuarioid,
--    @DiaSemana,
--    @FechaHora,
--    CAST(@FechaHora AS DATE),
--    @HoraRandom,
--    reloj,
--    usuario_id,
--    GETDATE(),
--    44,
--    @SemanaActual,
--    YEAR(@FechaHora)
--FROM Checadas
--WHERE usuarioid = @NumeroEmpleado;


END

GO
-- ActualizaChecadasSalida: checada automática del 10056; festivo = de todas o de la empresa de ese empleado
-- =============================================
-- Author:		Edgar Madrigal
-- Create date: 2018-11-30
-- Description:	Consulta Asistencia
-- EXEC [dbo].[ActualizaChecadasSalida]
-- =============================================
CREATE OR ALTER PROCEDURE [dbo].[ActualizaChecadasSalida]
AS
BEGIN
    SET NOCOUNT ON;

    DECLARE @DiaSemana INT;
    DECLARE @HoraRandom VARCHAR(8);
    DECLARE @NumeroEmpleado VARCHAR(10) = '10056';

    DECLARE @SemanaActual INT;
    DECLARE @FechaHora DATETIME;

    -----------------------------------------------------
    -- Semana inicia en lunes
    -----------------------------------------------------
    SET DATEFIRST 1;

    SET @DiaSemana = DATEPART(WEEKDAY, GETDATE());

    -----------------------------------------------------
    -- NO GENERAR EN SÁBADOS O DOMINGOS
    -----------------------------------------------------
    IF @DiaSemana IN (6,7)
    BEGIN
        PRINT 'Fin de semana';
        RETURN;
    END;

    -----------------------------------------------------
    -- NO GENERAR EN DÍAS FESTIVOS
    -----------------------------------------------------
    IF EXISTS
    (
        SELECT 1
        FROM dbo.DiasFestivos
        WHERE fecha = CAST(GETDATE() AS DATE)
          AND (empresa_id IS NULL OR empresa_id IN (SELECT e.empresa_id FROM dbo.empleados e WHERE e.empleado_id = @NumeroEmpleado))
    )
    BEGIN
        PRINT 'Día festivo';
        RETURN;
    END;

    -----------------------------------------------------
    -- VALIDAR QUE EXISTA UNA ENTRADA HOY
    -----------------------------------------------------
    IF NOT EXISTS
    (
        SELECT 1
        FROM Checadas
        WHERE usuarioid = @NumeroEmpleado
          AND CAST(fechahora AS DATE) = CAST(GETDATE() AS DATE)
    )
    BEGIN
        PRINT 'No existe entrada hoy';
        RETURN;
    END;

    -----------------------------------------------------
    -- VALIDAR QUE NO EXISTA YA UNA SALIDA
    -----------------------------------------------------
    IF EXISTS
    (
        SELECT 1
        FROM Checadas
        WHERE usuarioid = @NumeroEmpleado
          AND CAST(fechahora AS DATE) = CAST(GETDATE() AS DATE)
          AND CONVERT(TIME, fechahora) >= '17:00:00'
    )
    BEGIN
        PRINT 'Ya existe salida hoy';
        RETURN;
    END;

    -----------------------------------------------------
    -- HORA ALEATORIA ENTRE 17:36 Y 17:50
    -----------------------------------------------------
    SET @HoraRandom =
        CONVERT
        (
            VARCHAR(8),
            DATEADD
            (
                SECOND,
                ABS(CHECKSUM(NEWID())) % 841,
                CAST('17:36:00' AS TIME)
            ),
            108
        );

    -----------------------------------------------------
    -- SEMANA ACTUAL
    -----------------------------------------------------
    SET @SemanaActual = DATEPART(WEEK, GETDATE());

    -----------------------------------------------------
    -- FECHA Y HORA COMPLETA
    -----------------------------------------------------
    SET @FechaHora =
        CAST
        (
            CONVERT(VARCHAR(10), GETDATE(), 120)
            + ' ' +
            @HoraRandom
        AS DATETIME);

    -----------------------------------------------------
    -- INSERTAR SALIDA
    -----------------------------------------------------
    INSERT INTO Checadas
    (
        usuarioid,
        dia_id,
        fechahora,
        fecha,
        hora,
        reloj,
        usuario_id,
        fechaSubida,
        idPlanta,
        NoSemana,
        anio
    )
    SELECT TOP 1
        usuarioid,
        @DiaSemana,
        @FechaHora,
        CAST(@FechaHora AS DATE),
        @HoraRandom,
        reloj,
        usuario_id,
        GETDATE(),
        44,
        @SemanaActual,
        YEAR(@FechaHora)
    FROM Checadas
    WHERE usuarioid = @NumeroEmpleado
      AND CAST(fechahora AS DATE) = CAST(GETDATE() AS DATE)
    ORDER BY fechahora;

END;

GO
