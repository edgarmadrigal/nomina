-- =============================================
-- Servidores vinculados al Microsip de IBF y Weartex (DESKTOP-9I0E5U7, alcanzado por Tailscale).
-- Requisitos en el servidor SQL (AIN-MSSRV2):
--   * Tailscale instalado y conectado a la cuenta (desactivar "key expiry" de la máquina).
--   * DSN de SISTEMA de 64 bits con el driver de Firebird, igual que las otras empresas:
--       IBF_NOMINA : Database = 100.71.124.102:<ruta de la base de IBF NOMINA en DESKTOP-9I0E5U7>
--       WEARTEX    : Database = 100.71.124.102:<ruta de la base de Weartex>
--     Usuario SYSDBA y su contraseña guardados en el DSN (como los demás: el login se mapea sin contraseña).
-- Después: probar con  SELECT * FROM OPENQUERY(IBF_NOMINA, 'SELECT COUNT(*) FROM EMPLEADOS')
-- =============================================
USE [master];
GO
IF NOT EXISTS (SELECT 1 FROM sys.servers WHERE name = 'IBF_NOMINA')
BEGIN
    EXEC sp_addlinkedserver @server = 'IBF_NOMINA', @srvproduct = '', @provider = 'MSDASQL', @datasrc = 'IBF_NOMINA';
    EXEC sp_addlinkedsrvlogin @rmtsrvname = 'IBF_NOMINA', @useself = 'False', @locallogin = NULL, @rmtuser = NULL, @rmtpassword = NULL;
    EXEC sp_serveroption 'IBF_NOMINA', 'rpc out', 'true';
END
GO
IF NOT EXISTS (SELECT 1 FROM sys.servers WHERE name = 'WEARTEX')
BEGIN
    EXEC sp_addlinkedserver @server = 'WEARTEX', @srvproduct = '', @provider = 'MSDASQL', @datasrc = 'WEARTEX';
    EXEC sp_addlinkedsrvlogin @rmtsrvname = 'WEARTEX', @useself = 'False', @locallogin = NULL, @rmtuser = NULL, @rmtpassword = NULL;
    EXEC sp_serveroption 'WEARTEX', 'rpc out', 'true';
END
GO
-- Bases vigentes (las de arriba son las viejas: última alta 2017 / 2012). DSN creados con espacios:
--   "IBF NOMINA 2018"     -> 100.71.124.102:C:\Microsip datos\IBF NOMINA 2018.fdb
--   "WEARTEX NOMINA 2018" -> 100.71.124.102:C:\Microsip datos\WEARTEX NOMINA 2018.fdb
IF NOT EXISTS (SELECT 1 FROM sys.servers WHERE name = 'IBF_NOMINA_2018')
BEGIN
    EXEC sp_addlinkedserver @server = 'IBF_NOMINA_2018', @srvproduct = '', @provider = 'MSDASQL', @datasrc = 'IBF NOMINA 2018';
    EXEC sp_addlinkedsrvlogin @rmtsrvname = 'IBF_NOMINA_2018', @useself = 'False', @locallogin = NULL, @rmtuser = NULL, @rmtpassword = NULL;
    EXEC sp_serveroption 'IBF_NOMINA_2018', 'rpc out', 'true';
END
GO
IF NOT EXISTS (SELECT 1 FROM sys.servers WHERE name = 'WEARTEX_NOMINA_2018')
BEGIN
    EXEC sp_addlinkedserver @server = 'WEARTEX_NOMINA_2018', @srvproduct = '', @provider = 'MSDASQL', @datasrc = 'WEARTEX NOMINA 2018';
    EXEC sp_addlinkedsrvlogin @rmtsrvname = 'WEARTEX_NOMINA_2018', @useself = 'False', @locallogin = NULL, @rmtuser = NULL, @rmtpassword = NULL;
    EXEC sp_serveroption 'WEARTEX_NOMINA_2018', 'rpc out', 'true';
END
GO
