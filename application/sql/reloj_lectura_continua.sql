-- =============================================
-- Relojes Anviz con mucho historial: lectura continua (RelojSync DescargarAN).
-- lecturaContinua = 1: cada vuelta pide "continuar" (solo lo nuevo); una lectura completa al día
-- (primera vuelta después de la 1:00), marcada en ultimaLecturaCompleta.
-- =============================================
USE [Nominas];
GO
IF COL_LENGTH('dbo.RelojDispositivo', 'lecturaContinua') IS NULL
    ALTER TABLE dbo.RelojDispositivo ADD lecturaContinua BIT NOT NULL CONSTRAINT DF_RelojDispositivo_lecturaContinua DEFAULT 0;
GO
IF COL_LENGTH('dbo.RelojDispositivo', 'ultimaLecturaCompleta') IS NULL
    ALTER TABLE dbo.RelojDispositivo ADD ultimaLecturaCompleta DATETIME NULL;
GO
-- IBF W2 (192.168.1.232): 26 mil registros, la lectura completa tarda ~6 min
UPDATE dbo.RelojDispositivo SET lecturaContinua = 1 WHERE deviceId = 6 AND sdk = 'AN' AND ip = '192.168.1.232';
GO
