-- =============================================
-- IBF separada (2026-12-21):
--   * La IBF original (id 44, Teñido, checa en los relojes de Torreón) pasa a llamarse IBF LAVANDERIA.
--   * Nueva empresa IBF con sus propios relojes Anviz (servidor DESKTOP-9I0E5U7, red 192.168.1.x por Tailscale).
--     Todo lo que se checa en esos relojes va a la nueva IBF (grupoPlantas = solo ella), separado de lo demás.
--   * empresas.restringidaGrupo: el permiso de IBF LAVANDERIA (MenuOpcion.empresaRestringida = 44) también
--     otorga la nueva IBF (PermisoModel::empresasOcultas).
-- Los empleados de la nueva IBF se cargan aparte (lista tomada de los relojes).
-- =============================================
USE [Nominas];
GO
IF COL_LENGTH('dbo.empresas', 'restringidaGrupo') IS NULL
    ALTER TABLE dbo.empresas ADD restringidaGrupo INT NULL;
GO
UPDATE dbo.empresas SET nombre = 'IBF LAVANDERIA', code = 'IBF_LAVANDERIA' WHERE id = 44 AND nombre = 'IBF';
GO
IF NOT EXISTS (SELECT 1 FROM dbo.empresas WHERE nombre = 'IBF')
    INSERT INTO dbo.empresas (nombre, code, estatus, esTorreon, restringida, restringidaGrupo)
    VALUES ('IBF', 'IBF', 1, 0, 1, 44);
GO
DECLARE @ibf INT = (SELECT id FROM dbo.empresas WHERE nombre = 'IBF');
DECLARE @g VARCHAR(20) = CAST(@ibf AS VARCHAR(20));
MERGE dbo.RelojDispositivo AS t
USING (VALUES
    ('3', 'IBF W2PRO 1 (dispositivo 3)', '192.168.1.236'),
    ('9', 'IBF W2PRO 2 (dispositivo 9)', '192.168.1.235'),
    ('6', 'IBF W2 3 (dispositivo 6)',    '192.168.1.232')
) AS s (deviceId, descripcion, ip)
ON t.deviceId = s.deviceId
WHEN NOT MATCHED THEN
    INSERT (deviceId, descripcion, ip, puerto, idPlanta, grupoPlantas, zonaHoraria, fechaInicio, ultimoEventoId, activo, sdk, insertarDesconocidos, eventoIdBase)
    VALUES (s.deviceId, s.descripcion, s.ip, 5010, @ibf, @g, 'Central Standard Time (Mexico)', '2026-11-23', 0, 1, 'AN', 1, 0);
GO
-- Quien tiene IBF LAVANDERIA en su lista fija de empresas también recibe la nueva IBF
INSERT INTO dbo.UsuarioEmpresa (idUsuario, idEmpresa)
SELECT ue.idUsuario, n.id FROM dbo.UsuarioEmpresa ue CROSS JOIN (SELECT id FROM dbo.empresas WHERE nombre = 'IBF' AND restringidaGrupo = 44) n
WHERE ue.idEmpresa = 44 AND NOT EXISTS (SELECT 1 FROM dbo.UsuarioEmpresa x WHERE x.idUsuario = ue.idUsuario AND x.idEmpresa = n.id);
GO
