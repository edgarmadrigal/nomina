-- =============================================
-- Relojes que solo se alcanzan desde una máquina (RelojSync Sincronizador.Dispositivos / RelojAnviz.Origenes):
--   equipo   = nombre de la máquina que lo baja (las demás se lo saltan al bajar todos)
--   ipOrigen = IP local desde la que se sale (p. ej. la de la VPN, para no irse por Tailscale a otra red 192.168.1.x)
-- Reloj Anviz de IBF en la oficina a la que se entra por OpenVPN (oficina-tct): lo baja EDGAR por la VPN.
-- =============================================
USE [Nominas];
GO
IF COL_LENGTH('dbo.RelojDispositivo', 'equipo') IS NULL
    ALTER TABLE dbo.RelojDispositivo ADD equipo VARCHAR(50) NULL;
GO
IF COL_LENGTH('dbo.RelojDispositivo', 'ipOrigen') IS NULL
    ALTER TABLE dbo.RelojDispositivo ADD ipOrigen VARCHAR(45) NULL;
GO
DECLARE @ibf INT = (SELECT id FROM dbo.empresas WHERE nombre = 'IBF' AND restringidaGrupo = 44);
IF NOT EXISTS (SELECT 1 FROM dbo.RelojDispositivo WHERE deviceId = 4)
    INSERT INTO dbo.RelojDispositivo (deviceId, descripcion, ip, puerto, idPlanta, grupoPlantas, zonaHoraria, fechaInicio, ultimoEventoId,
                                      activo, sdk, insertarDesconocidos, eventoIdBase, equipo, ipOrigen)
    VALUES (4, 'IBF oficina VPN (dispositivo 4)', '192.168.1.231', 5010, @ibf, CAST(@ibf AS VARCHAR(20)), 'Central Standard Time (Mexico)',
            '2026-11-23', 0, 0, 'AN', 1, 0, 'EDGAR', '192.168.1.69');   -- activo = 0 hasta instalar el RelojSync nuevo en la VM
GO
