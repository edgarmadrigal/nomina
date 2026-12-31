-- =============================================================================
-- SERVIDOR VINCULADO DE MICROSIP POR EMPRESA (2026-12-31)
-- Varios SPs armaban el nombre del servidor vinculado con empresas.nombre. Al
-- renombrar la empresa 10 de TERMINADO a TORREON (torreon_unificado.sql) dejaron
-- de funcionar ("Could not find server 'TORREON'"). Ahora usan esta función:
-- si existe un servidor vinculado con el nombre de la empresa se usa (como antes),
-- si no, el de dbo.MicrosipEmpresa.servidor.
-- SPs cambiados (originales en application/sql/respaldo_sp_servidor_20261231/):
--   ConsultaConceptosAcumulado_MICROSIP_Nuevo2024, ConsultaContrato, ConsultaEmpleadosRH,
--   ConsultaReporte137, ConsultaReporteCosto_CUADRADO, ConsultaReporteDISPERSARCROM,
--   ConsultaReporteRelacionSolicitudes, ConsultaReporteRetenciones
-- En cada uno: (SELECT nombre FROM [Nominas].[dbo].[empresas] where id = X)
--          →   (SELECT [Nominas].dbo.fnServidorMicrosip(X))
-- =============================================================================
IF OBJECT_ID('dbo.fnServidorMicrosip') IS NOT NULL DROP FUNCTION dbo.fnServidorMicrosip;
GO
CREATE FUNCTION dbo.fnServidorMicrosip(@empresa_id INT)
RETURNS VARCHAR(128)
AS
BEGIN
    DECLARE @nombre VARCHAR(128) = (SELECT nombre FROM dbo.empresas WHERE id = @empresa_id);
    IF EXISTS (SELECT 1 FROM sys.servers WHERE name = @nombre COLLATE DATABASE_DEFAULT) RETURN @nombre;
    RETURN ISNULL((SELECT TOP 1 servidor FROM dbo.MicrosipEmpresa WHERE empresa_id = @empresa_id), @nombre);
END
GO
