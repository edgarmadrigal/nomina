USE [Nominas];
GO
-- =============================================
-- 2026-12-08  Importar CrossCheck (Importar/Exportar > Importar CrossCheck).
-- El reloj de la Gasolinera La Goma se baja con el programa CrossCheck a un .xls;
-- esas personas no están en Microsip ni en ninguna empresa: se crea la empresa
-- GASOLINERA_LA_GOMA (como IBF: sin Microsip, empleados capturados aquí) y la tabla
-- de equivalencias "número en el reloj CrossCheck" -> empleado_id.
-- =============================================
SET NOCOUNT ON;
IF NOT EXISTS (SELECT 1 FROM dbo.empresas WHERE nombre = 'GASOLINERA_LA_GOMA')
    INSERT INTO dbo.empresas (nombre, estatus, code, esTorreon, restringida)
    VALUES ('GASOLINERA_LA_GOMA', 1, 'GASOLINERA_LA_GOMA', 0, 0);
-- Segura Flores es otra gasolinera (otra empresa); en el .xls viene como Departamento "Segura Flores"
IF NOT EXISTS (SELECT 1 FROM dbo.empresas WHERE nombre = 'SEGURA_FLORES')
    INSERT INTO dbo.empresas (nombre, estatus, code, esTorreon, restringida)
    VALUES ('SEGURA_FLORES', 1, 'SEGURA_FLORES', 0, 0);
SELECT id, nombre, estatus FROM dbo.empresas WHERE nombre IN ('GASOLINERA_LA_GOMA', 'SEGURA_FLORES');
GO

IF OBJECT_ID('dbo.CrossCheckEquivalencia') IS NULL
BEGIN
    CREATE TABLE dbo.CrossCheckEquivalencia (
        id            INT IDENTITY(1,1) NOT NULL CONSTRAINT PK_CrossCheckEquivalencia PRIMARY KEY,
        empresa_id    INT           NOT NULL,
        numReloj      VARCHAR(20)   NOT NULL,   -- "Nro. de usuario" en CrossCheck
        empleado_id   VARCHAR(20)   NOT NULL,   -- dbo.empleados.empleado_id en esa empresa
        nombreReloj   NVARCHAR(150) NULL,       -- nombre tal como viene en el archivo
        fechaModifico DATETIME      NOT NULL CONSTRAINT DF_CrossCheckEquivalencia_fecha DEFAULT GETDATE(),
        usuarioModifico VARCHAR(50) NULL,
        CONSTRAINT UQ_CrossCheckEquivalencia UNIQUE (empresa_id, numReloj)
    );
END;
GO

-- Menú Importar/Exportar > Importar CrossCheck (lo ven los administradores; a otros se les da en Usuarios > Permisos)
IF NOT EXISTS (SELECT 1 FROM dbo.MenuOpcion WHERE url = 'importarCrossCheck')
    INSERT INTO dbo.MenuOpcion (seccion, nombre, url, icono, orden, activo)
    VALUES ('Importar/Exportar', N'Importar CrossCheck', 'importarCrossCheck', '<i class="fa fa-upload"></i>', 515, 1);
INSERT INTO dbo.UsuarioPermiso (idUsuario, idOpcion)
SELECT u.id, o.id FROM dbo.usuarios u CROSS JOIN dbo.MenuOpcion o
WHERE o.url = 'importarCrossCheck' AND u.idPerfil = 1
  AND NOT EXISTS (SELECT 1 FROM dbo.UsuarioPermiso p WHERE p.idUsuario = u.id AND p.idOpcion = o.id);
GO

-- Catálogos > Empleados Gasolineras (La Goma y Segura Flores juntas o por separado)
IF NOT EXISTS (SELECT 1 FROM dbo.MenuOpcion WHERE url = 'EmpleadosGasolineras')
    INSERT INTO dbo.MenuOpcion (seccion, nombre, url, icono, orden, activo)
    VALUES ('Catalogos', N'Empleados Gasolineras', 'EmpleadosGasolineras', '<i class="fa fa-address-card"></i>', 126, 1);
INSERT INTO dbo.UsuarioPermiso (idUsuario, idOpcion)
SELECT u.id, o.id FROM dbo.usuarios u CROSS JOIN dbo.MenuOpcion o
WHERE o.url = 'EmpleadosGasolineras' AND u.idPerfil = 1
  AND NOT EXISTS (SELECT 1 FROM dbo.UsuarioPermiso p WHERE p.idUsuario = u.id AND p.idOpcion = o.id);
GO
