ALTER FUNCTION dbo.fnBitacoraQuien()
RETURNS NVARCHAR(150)
AS
BEGIN
    DECLARE @u NVARCHAR(150) = CAST(SESSION_CONTEXT(N'usuario') AS NVARCHAR(150));
    IF @u IS NOT NULL RETURN @u;
    DECLARE @app NVARCHAR(128) = APP_NAME();
    IF @app LIKE N'SQLAgent - TSQL JobStep (Job 0x%'
    BEGIN
        DECLARE @job NVARCHAR(128) = (SELECT TOP 1 j.name FROM msdb.dbo.sysjobs j
                                      WHERE j.job_id = TRY_CONVERT(UNIQUEIDENTIFIER, TRY_CONVERT(BINARY(16), SUBSTRING(@app, 30, 34), 1)));
        RETURN N'Proceso automático: ' + ISNULL(@job, N'SQL Agent');
    END
    IF @app LIKE N'SQLAgent%' RETURN N'Proceso automático: SQL Agent';
    -- Descarga automática de relojes (tools/RelojSync se conecta con Application Name=RelojSync)
    IF @app = N'RelojSync' RETURN N'RelojSync';
    RETURN N'Directo en SQL: ' + ORIGINAL_LOGIN();
END
GO
