-- Relojes de las gasolineras (Anviz / CrossChex, puerto 5010), descargados por RelojSync (sdk 'AN').
-- Se llega a ellos por Tailscale: la laptop de las gasolineras (DESKTOP-H4GHDI6) anuncia
-- 192.168.0.20/32 y 192.168.1.20/32; solo contesta el reloj de la gasolinera donde está la laptop.
-- Aplicado 2026-12-09.

IF NOT EXISTS (SELECT 1 FROM dbo.RelojDispositivo WHERE deviceId IN (1, 2))
INSERT INTO dbo.RelojDispositivo (deviceId, descripcion, ip, puerto, idPlanta, grupoPlantas, zonaHoraria, fechaInicio, activo, sdk, insertarDesconocidos)
VALUES (1, 'GASOLINERA SAN FRANCISCO (Segura Flores)', '192.168.0.20', 5010, 46, '45,46', 'Central Standard Time (Mexico)', '2026-11-23', 1, 'AN', 0),
       (2, 'GASOLINERA LA GOMA',                       '192.168.1.20', 5010, 45, '45,46', 'Central Standard Time (Mexico)', '2026-11-23', 1, 'AN', 0);
GO

IF NOT EXISTS (SELECT 1 FROM dbo.MenuOpcion WHERE url = 'RelojesGasolineras')
    INSERT INTO dbo.MenuOpcion (seccion, nombre, url, icono, orden, activo)
    VALUES ('Catalogos', N'Relojes Gasolineras', 'RelojesGasolineras', '<i class="fa fa-clock-o"></i>', 291, 1);
GO

-- Ely Armenta (earmenta)
INSERT INTO dbo.UsuarioPermiso (idUsuario, idOpcion)
SELECT 1078, o.id FROM dbo.MenuOpcion o
WHERE o.url = 'RelojesGasolineras'
  AND NOT EXISTS (SELECT 1 FROM dbo.UsuarioPermiso p WHERE p.idUsuario = 1078 AND p.idOpcion = o.id);
GO
