-- =============================================
-- Nómina con el entorno de Microsip (controllers/NominaEntorno.php).
-- Solo agrega la opción de menú; la pantalla es solo para administradores (PermisoModel::$controladoresSoloAdmin).
-- =============================================
USE [Nominas];
GO
MERGE dbo.MenuOpcion AS t
USING (VALUES
    ('Nomina', 'Nómina (entorno Microsip)', 'NominaEntorno', '<i class="fa fa-desktop"></i>', 890)
) AS s (seccion, nombre, url, icono, orden)
ON t.url = s.url
WHEN NOT MATCHED THEN INSERT (seccion, nombre, url, icono, orden) VALUES (s.seccion, s.nombre, s.url, s.icono, s.orden);
GO
