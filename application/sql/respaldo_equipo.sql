-- =============================================
-- Respaldo mensual de la preparación de los equipos y las conexiones (RespaldoModel::respaldoEquipo).
-- Un ZIP con lo que no está en el código ni en la base y costaría volver a armar:
--   EDGAR : C:\herramientas (scripts, RelojSyncVPN, VMNomina, FotosCamaras; sin binarios ni fotos),
--           tareas programadas (XML), perfiles de OpenVPN Connect, Tailscale, ipconfig/route,
--           configuración de Apache/PHP de XAMPP, hosts, máquina virtual (.vbox) y configs del sistema.
--   VM    : (por VBoxManage guestcontrol, con la cuenta de publicar.php) tareas programadas, Apache/PHP,
--           configs del sistema, RelojSync (.bat y relojsync.json), C:\ReplicaNominas (scripts), red.
--   SQL   : tablas de configuración en JSON (RelojDispositivo, ConfigSistema, empresas, ...),
--           servidores vinculados y pasos de los jobs del Agent.
-- Lleva contraseñas y llaves (VPN, certificados): solo se descarga como administrador.
-- Se guarda en NominasRespaldos.dbo.ArchivoEquipo (RespaldoLog tipo EQUIPO).
-- Lo lanza la tarea de Windows "Nominas - Respaldo equipo" en EDGAR (cada 15 min revisa si toca:
-- el día 1 del mes a la hora configurada, o después si se perdió, o si se pidió desde la web).
-- =============================================
USE [NominasRespaldos];
GO
IF OBJECT_ID('NominasRespaldos.dbo.ArchivoEquipo') IS NULL
CREATE TABLE NominasRespaldos.dbo.ArchivoEquipo (
    idRespaldo  INT            NOT NULL PRIMARY KEY,   -- Nominas.dbo.RespaldoLog.id
    nombre      NVARCHAR(200)  NOT NULL,
    datos       VARBINARY(MAX) NOT NULL,
    fecha       DATETIME       NOT NULL DEFAULT GETDATE()
);
GO

USE [Nominas];
GO
IF NOT EXISTS (SELECT 1 FROM Nominas.dbo.RespaldoConfig WHERE tipo = 'EQUIPO')
    INSERT INTO Nominas.dbo.RespaldoConfig (tipo, descripcion, activo, hora, cadaMinutos, retencionDias, diasExportar)
    VALUES ('EQUIPO', 'Equipos y conexiones (mensual)', 1, '03:00', NULL, 400, NULL);
GO
