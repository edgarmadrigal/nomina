-- =============================================
-- Empresa WEARTEX y sincronización de empleados de IBF (47) y WEARTEX desde su Microsip
-- (DESKTOP-9I0E5U7 por Tailscale, servidores vinculados IBF_NOMINA_2018 / WEARTEX_NOMINA_2018,
-- ver microsip_ibf_weartex.sql).
--   * WEARTEX es restringida igual que IBF (restringidaGrupo 44 = el permiso de IBF).
--   * Checa en los mismos relojes Anviz que IBF (deviceId 3, 4, 6, 9): grupoPlantas = 'IBF,WEARTEX'
--     y ProcesaChecadasReloj le da cada checada a la empresa donde ese número es empleado activo.
--   * Número en el reloj: IBF = NUMERO de Microsip; WEARTEX = '100' + NUMERO (1001448 = #1448).
--   * dbo.EmpleadoMicrosipVinculo liga cada empleado del reloj con su empleado de Microsip (hay
--     relojes con números distintos al de Microsip); solo los ligados se actualizan.
--   * dbo.ActualizaEmpleadosIBFWeartex: actualiza a los ligados y da de alta a los activos nuevos
--     de Microsip (con el número de la regla). Job "Nominas - Empleados IBF Weartex" cada hora (:07).
-- =============================================
IF NOT EXISTS (SELECT 1 FROM Nominas.dbo.empresas WHERE nombre = 'WEARTEX')
    INSERT INTO Nominas.dbo.empresas (nombre, code, estatus, esTorreon, restringida, restringidaGrupo)
    VALUES ('WEARTEX', 'WEARTEX', 1, 0, 1, 44);
GO
-- Quien tiene IBF LAVANDERIA en su lista fija de empresas también recibe WEARTEX
INSERT INTO Nominas.dbo.UsuarioEmpresa (idUsuario, idEmpresa)
SELECT ue.idUsuario, n.id FROM Nominas.dbo.UsuarioEmpresa ue CROSS JOIN (SELECT id FROM Nominas.dbo.empresas WHERE nombre = 'WEARTEX') n
WHERE ue.idEmpresa = 44 AND NOT EXISTS (SELECT 1 FROM Nominas.dbo.UsuarioEmpresa x WHERE x.idUsuario = ue.idUsuario AND x.idEmpresa = n.id);
GO
DECLARE @ibf INT = (SELECT id FROM Nominas.dbo.empresas WHERE nombre = 'IBF');
DECLARE @wtx INT = (SELECT id FROM Nominas.dbo.empresas WHERE nombre = 'WEARTEX');
UPDATE Nominas.dbo.RelojDispositivo
SET grupoPlantas = CAST(@ibf AS VARCHAR(10)) + ',' + CAST(@wtx AS VARCHAR(10))
WHERE idPlanta = @ibf AND deviceId IN ('3', '4', '6', '9')
  AND ',' + REPLACE(ISNULL(grupoPlantas, ''), ' ', '') + ',' NOT LIKE '%,' + CAST(@wtx AS VARCHAR(10)) + ',%';
GO
IF OBJECT_ID('Nominas.dbo.EmpleadoMicrosipVinculo') IS NULL
BEGIN
    CREATE TABLE Nominas.dbo.EmpleadoMicrosipVinculo (
        empresa_id  INT          NOT NULL,
        empleado_id VARCHAR(20)  COLLATE SQL_Latin1_General_CP1_CI_AS NOT NULL,   -- número en dbo.empleados (el del reloj, misma collation)
        servidor    VARCHAR(50)  NOT NULL,   -- servidor vinculado de Microsip
        msNumero    INT          NOT NULL,   -- EMPLEADOS.NUMERO en Microsip
        alta        DATETIME     NOT NULL CONSTRAINT DF_EmpleadoMicrosipVinculo_alta DEFAULT (GETDATE()),
        CONSTRAINT PK_EmpleadoMicrosipVinculo PRIMARY KEY (empresa_id, empleado_id),
        CONSTRAINT UQ_EmpleadoMicrosipVinculo_ms UNIQUE (servidor, msNumero)
    );
END
GO
USE [Nominas];
GO
IF OBJECT_ID('dbo.ActualizaEmpleadosIBFWeartex') IS NOT NULL DROP PROCEDURE dbo.ActualizaEmpleadosIBFWeartex;
GO
CREATE PROCEDURE dbo.ActualizaEmpleadosIBFWeartex
AS
BEGIN
    SET NOCOUNT ON;
    DECLARE @ibf INT = (SELECT id FROM dbo.empresas WHERE nombre = 'IBF');
    DECLARE @wtx INT = (SELECT id FROM dbo.empresas WHERE nombre = 'WEARTEX');
    DECLARE @err NVARCHAR(2000) = N'';

    CREATE TABLE #ms (
        servidor VARCHAR(50) COLLATE DATABASE_DEFAULT, empresa_id INT, prefijo VARCHAR(5) COLLATE SQL_Latin1_General_CP1_CI_AS,
        NUMERO INT, NOMBRE_COMPLETO VARCHAR(150) COLLATE DATABASE_DEFAULT, APELLIDO_PATERNO VARCHAR(150) COLLATE DATABASE_DEFAULT,
        APELLIDO_MATERNO VARCHAR(150) COLLATE DATABASE_DEFAULT, NOMBRES VARCHAR(150) COLLATE DATABASE_DEFAULT,
        ESTATUS VARCHAR(5) COLLATE DATABASE_DEFAULT, PUESTO_NO_ID INT, NOMBRE_PUESTO VARCHAR(150) COLLATE DATABASE_DEFAULT,
        DEPTO_NO_ID INT, NOMBRE_DEPARTAMENTO VARCHAR(150) COLLATE DATABASE_DEFAULT, RFC VARCHAR(30) COLLATE DATABASE_DEFAULT,
        REG_IMSS VARCHAR(30) COLLATE DATABASE_DEFAULT, FECHA_INGRESO DATE, SALARIO_DIARIO DECIMAL(18, 2),
        num AS (prefijo + CAST(NUMERO AS VARCHAR(20)))
    );

    BEGIN TRY
        INSERT INTO #ms (servidor, empresa_id, prefijo, NUMERO, NOMBRE_COMPLETO, APELLIDO_PATERNO, APELLIDO_MATERNO, NOMBRES, ESTATUS,
                         PUESTO_NO_ID, NOMBRE_PUESTO, DEPTO_NO_ID, NOMBRE_DEPARTAMENTO, RFC, REG_IMSS, FECHA_INGRESO, SALARIO_DIARIO)
        SELECT 'IBF_NOMINA_2018', @ibf, '', NUMERO, NOMBRE_COMPLETO, APELLIDO_PATERNO, APELLIDO_MATERNO, NOMBRES, ESTATUS,
               PUESTO_NO_ID, NOMBRE_PUESTO, DEPTO_NO_ID, NOMBRE_DEPARTAMENTO, RFC, REG_IMSS, FECHA_INGRESO, SALARIO_DIARIO
        FROM OPENQUERY(IBF_NOMINA_2018, 'SELECT e.NUMERO, e.NOMBRE_COMPLETO, e.APELLIDO_PATERNO, e.APELLIDO_MATERNO, e.NOMBRES, e.ESTATUS,
                e.PUESTO_NO_ID, p.NOMBRE AS NOMBRE_PUESTO, e.DEPTO_NO_ID, d.NOMBRE AS NOMBRE_DEPARTAMENTO, e.RFC, e.REG_IMSS,
                e.FECHA_INGRESO, e.SALARIO_DIARIO
            FROM EMPLEADOS e LEFT JOIN PUESTOS_NO p ON p.PUESTO_NO_ID = e.PUESTO_NO_ID LEFT JOIN DEPTOS_NO d ON d.DEPTO_NO_ID = e.DEPTO_NO_ID');
    END TRY
    BEGIN CATCH SET @err = @err + N'IBF: ' + ERROR_MESSAGE() + N' '; END CATCH;

    BEGIN TRY
        INSERT INTO #ms (servidor, empresa_id, prefijo, NUMERO, NOMBRE_COMPLETO, APELLIDO_PATERNO, APELLIDO_MATERNO, NOMBRES, ESTATUS,
                         PUESTO_NO_ID, NOMBRE_PUESTO, DEPTO_NO_ID, NOMBRE_DEPARTAMENTO, RFC, REG_IMSS, FECHA_INGRESO, SALARIO_DIARIO)
        SELECT 'WEARTEX_NOMINA_2018', @wtx, '100', NUMERO, NOMBRE_COMPLETO, APELLIDO_PATERNO, APELLIDO_MATERNO, NOMBRES, ESTATUS,
               PUESTO_NO_ID, NOMBRE_PUESTO, DEPTO_NO_ID, NOMBRE_DEPARTAMENTO, RFC, REG_IMSS, FECHA_INGRESO, SALARIO_DIARIO
        FROM OPENQUERY(WEARTEX_NOMINA_2018, 'SELECT e.NUMERO, e.NOMBRE_COMPLETO, e.APELLIDO_PATERNO, e.APELLIDO_MATERNO, e.NOMBRES, e.ESTATUS,
                e.PUESTO_NO_ID, p.NOMBRE AS NOMBRE_PUESTO, e.DEPTO_NO_ID, d.NOMBRE AS NOMBRE_DEPARTAMENTO, e.RFC, e.REG_IMSS,
                e.FECHA_INGRESO, e.SALARIO_DIARIO
            FROM EMPLEADOS e LEFT JOIN PUESTOS_NO p ON p.PUESTO_NO_ID = e.PUESTO_NO_ID LEFT JOIN DEPTOS_NO d ON d.DEPTO_NO_ID = e.DEPTO_NO_ID');
    END TRY
    BEGIN CATCH SET @err = @err + N'WEARTEX: ' + ERROR_MESSAGE() + N' '; END CATCH;

    -- Valores nuevos de los ligados. Baja en Microsip pero sigue checando (últimos 3 días): se queda como está.
    SELECT e.id, RTRIM(m.NOMBRE_COMPLETO) AS NOMBRE_COMPLETO, RTRIM(m.APELLIDO_PATERNO) AS APELLIDO_PATERNO,
           RTRIM(m.APELLIDO_MATERNO) AS APELLIDO_MATERNO, RTRIM(m.NOMBRES) AS NOMBRES,
           CAST(m.PUESTO_NO_ID AS VARCHAR(20)) AS PUESTO_NO_ID, RTRIM(m.NOMBRE_PUESTO) AS NOMBRE_PUESTO,
           CAST(m.DEPTO_NO_ID AS VARCHAR(20)) AS DEPTO_NO_ID, RTRIM(m.NOMBRE_DEPARTAMENTO) AS NOMBRE_DEPARTAMENTO,
           RTRIM(m.RFC) AS RFC, RTRIM(m.REG_IMSS) AS REG_IMSS, CONVERT(VARCHAR(10), m.FECHA_INGRESO, 23) AS FECHA_INGRESO,
           CASE WHEN m.ESTATUS = 'A' THEN 'A'
                WHEN EXISTS (SELECT 1 FROM dbo.checadas c WHERE c.usuarioid_norm = e.empleado_id_norm AND c.idPlanta = e.empresa_id
                                AND c.fecha >= DATEADD(DAY, -3, CAST(GETDATE() AS DATE))) THEN e.ESTATUS
                ELSE m.ESTATUS END AS ESTATUS,
           CAST(m.SALARIO_DIARIO AS VARCHAR(20)) AS salarioDiario
    INTO #nuevo
    FROM dbo.empleados e
    INNER JOIN dbo.EmpleadoMicrosipVinculo v ON v.empresa_id = e.empresa_id AND v.empleado_id = e.empleado_id
    INNER JOIN #ms m ON m.servidor = v.servidor AND m.NUMERO = v.msNumero;

    -- Solo los que cambiaron (la bitácora guarda cada UPDATE)
    UPDATE e
    SET NOMBRE_COMPLETO = n.NOMBRE_COMPLETO, APELLIDO_PATERNO = n.APELLIDO_PATERNO, APELLIDO_MATERNO = n.APELLIDO_MATERNO,
        NOMBRES = n.NOMBRES, PUESTO_NO_ID = n.PUESTO_NO_ID, NOMBRE_PUESTO = n.NOMBRE_PUESTO, DEPTO_NO_ID = n.DEPTO_NO_ID,
        NOMBRE_DEPARTAMENTO = n.NOMBRE_DEPARTAMENTO, RFC = n.RFC, REG_IMSS = n.REG_IMSS, FECHA_INGRESO = n.FECHA_INGRESO,
        ESTATUS = n.ESTATUS, salarioDiario = n.salarioDiario
    FROM dbo.empleados e INNER JOIN #nuevo n ON n.id = e.id
    WHERE EXISTS (SELECT n.NOMBRE_COMPLETO, n.APELLIDO_PATERNO, n.APELLIDO_MATERNO, n.NOMBRES, n.PUESTO_NO_ID, n.NOMBRE_PUESTO,
                         n.DEPTO_NO_ID, n.NOMBRE_DEPARTAMENTO, n.RFC, n.REG_IMSS, n.FECHA_INGRESO, n.ESTATUS, n.salarioDiario
                  EXCEPT
                  SELECT e.NOMBRE_COMPLETO COLLATE DATABASE_DEFAULT, e.APELLIDO_PATERNO COLLATE DATABASE_DEFAULT,
                         e.APELLIDO_MATERNO COLLATE DATABASE_DEFAULT, e.NOMBRES COLLATE DATABASE_DEFAULT,
                         e.PUESTO_NO_ID COLLATE DATABASE_DEFAULT, e.NOMBRE_PUESTO COLLATE DATABASE_DEFAULT,
                         e.DEPTO_NO_ID COLLATE DATABASE_DEFAULT, e.NOMBRE_DEPARTAMENTO COLLATE DATABASE_DEFAULT,
                         e.RFC COLLATE DATABASE_DEFAULT, e.REG_IMSS COLLATE DATABASE_DEFAULT, e.FECHA_INGRESO COLLATE DATABASE_DEFAULT,
                         e.ESTATUS COLLATE DATABASE_DEFAULT, e.salarioDiario COLLATE DATABASE_DEFAULT);
    DECLARE @actualizados INT = @@ROWCOUNT;

    -- Altas: activos de Microsip sin liga y cuyo número de reloj no existe en IBF ni en WEARTEX
    DECLARE @altas TABLE (empresa_id INT, empleado_id VARCHAR(20) COLLATE SQL_Latin1_General_CP1_CI_AS);
    INSERT INTO dbo.empleados (empresa_id, empleado_id, NUMERO, NO_BYTE, NOMBRE_COMPLETO, APELLIDO_PATERNO, APELLIDO_MATERNO, NOMBRES,
                               PUESTO_NO_ID, NOMBRE_PUESTO, DEPTO_NO_ID, NOMBRE_DEPARTAMENTO, RFC, REG_IMSS, FECHA_INGRESO, ESTATUS, salarioDiario)
    OUTPUT inserted.empresa_id, inserted.empleado_id INTO @altas
    SELECT m.empresa_id, m.num, m.num, 0, RTRIM(m.NOMBRE_COMPLETO), RTRIM(m.APELLIDO_PATERNO), RTRIM(m.APELLIDO_MATERNO), RTRIM(m.NOMBRES),
           CAST(m.PUESTO_NO_ID AS VARCHAR(20)), RTRIM(m.NOMBRE_PUESTO), CAST(m.DEPTO_NO_ID AS VARCHAR(20)), RTRIM(m.NOMBRE_DEPARTAMENTO),
           RTRIM(m.RFC), RTRIM(m.REG_IMSS), CONVERT(VARCHAR(10), m.FECHA_INGRESO, 23), 'A', CAST(m.SALARIO_DIARIO AS VARCHAR(20))
    FROM #ms m
    WHERE m.ESTATUS = 'A' AND m.empresa_id IS NOT NULL
      AND NOT EXISTS (SELECT 1 FROM dbo.EmpleadoMicrosipVinculo v WHERE v.servidor = m.servidor AND v.msNumero = m.NUMERO)
      -- ni en IBF / WEARTEX / IBF LAVANDERIA, ni activo en otra empresa (el personal de teñido de IBF
      -- está en Microsip IBF pero vive en IBF LAVANDERIA y checa en Torreón)
      AND NOT EXISTS (SELECT 1 FROM dbo.empleados x WHERE x.empleado_id = m.num
                         AND (x.empresa_id IN (@ibf, @wtx, 44) OR x.ESTATUS = 'A'));
    INSERT INTO dbo.EmpleadoMicrosipVinculo (empresa_id, empleado_id, servidor, msNumero)
    SELECT a.empresa_id, a.empleado_id, m.servidor, m.NUMERO
    FROM @altas a INNER JOIN #ms m ON m.empresa_id = a.empresa_id AND m.num = a.empleado_id AND m.ESTATUS = 'A';

    SELECT (SELECT COUNT(*) FROM #ms) AS leidosMicrosip, @actualizados AS actualizados, (SELECT COUNT(*) FROM @altas) AS altas,
           NULLIF(@err, N'') AS errores;
END
GO
USE [msdb];
GO
IF EXISTS (SELECT 1 FROM msdb.dbo.sysjobs WHERE name = N'Nominas - Empleados IBF Weartex')
    EXEC msdb.dbo.sp_delete_job @job_name = N'Nominas - Empleados IBF Weartex';
GO
EXEC msdb.dbo.sp_add_job
    @job_name = N'Nominas - Empleados IBF Weartex',
    @enabled = 1,
    @description = N'Empleados de IBF y WEARTEX desde su Microsip (DESKTOP-9I0E5U7 por Tailscale): actualiza a los ligados en EmpleadoMicrosipVinculo y da de alta a los activos nuevos.',
    @owner_login_name = N'sa';
EXEC msdb.dbo.sp_add_jobstep
    @job_name = N'Nominas - Empleados IBF Weartex',
    @step_name = N'Actualizar empleados IBF y WEARTEX',
    @subsystem = N'TSQL',
    @database_name = N'Nominas',
    @command = N'EXECUTE AS LOGIN = ''sa'';
EXEC dbo.ActualizaEmpleadosIBFWeartex;
REVERT;';
EXEC msdb.dbo.sp_add_jobschedule
    @job_name = N'Nominas - Empleados IBF Weartex',
    @name = N'Cada hora',
    @freq_type = 4,
    @freq_interval = 1,
    @freq_subday_type = 8,
    @freq_subday_interval = 1,
    @active_start_time = 700;    -- a los :07
EXEC msdb.dbo.sp_add_jobserver @job_name = N'Nominas - Empleados IBF Weartex', @server_name = N'(local)';
GO
