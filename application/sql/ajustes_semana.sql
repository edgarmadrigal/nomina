-- =============================================================================
-- AJUSTES DE LA SEMANA (2026-12-31)
-- Lo que nóminas cambiaba a mano en Microsip después de importar el TXT de
-- excepciones (quitar/autorizar horas extra, justificar faltas, devolver premios,
-- capturar importes como el 063 de producción) se captura en el sistema ANTES de
-- descargar el TXT. Los ajustes NO tocan asistenciaExportar (lo que calcula el
-- sistema): se aplican al leerla, en la descarga del TXT y en el cálculo de
-- nómina (application/models/AjusteSemanaModel.php). Reprocesar la semana no
-- los borra.
-- NULL en un campo = sin ajuste (vale lo del sistema).
-- =============================================================================
IF OBJECT_ID('dbo.AjusteSemana') IS NULL
CREATE TABLE dbo.AjusteSemana (
    id                INT IDENTITY(1,1) PRIMARY KEY,
    empresa_id        INT          NOT NULL,
    anio              INT          NOT NULL,
    NoSemana          INT          NOT NULL,
    empleado_id       VARCHAR(20)  NOT NULL,
    teHoras           DECIMAL(6,2) NULL,      -- horas extra a pagar (0 = quitarlas)
    diasJustificados  VARCHAR(7)   NULL,      -- L M Mi J V S D: 1 = falta justificada ese día
    premioPuntualidad TINYINT      NULL,      -- 1 = sí, 0 = no
    premioAsistencia  TINYINT      NULL,
    descansoTrabajado TINYINT      NULL,
    primaDominical    TINYINT      NULL,
    diaFestivo        TINYINT      NULL,
    nota              VARCHAR(300) NULL,
    usuario_id        INT          NULL,
    fecha             DATETIME     NOT NULL DEFAULT GETDATE(),
    CONSTRAINT UX_AjusteSemana UNIQUE (empresa_id, anio, NoSemana, empleado_id)
);
GO
IF OBJECT_ID('dbo.AjusteSemanaConcepto') IS NULL
CREATE TABLE dbo.AjusteSemanaConcepto (
    id          INT IDENTITY(1,1) PRIMARY KEY,
    empresa_id  INT           NOT NULL,
    anio        INT           NOT NULL,
    NoSemana    INT           NOT NULL,
    empleado_id VARCHAR(20)   NOT NULL,
    clave       VARCHAR(10)   NOT NULL,       -- clave del concepto en Microsip (p. ej. 063)
    importe     DECIMAL(12,2) NOT NULL,
    usuario_id  INT           NULL,
    fecha       DATETIME      NOT NULL DEFAULT GETDATE(),
    CONSTRAINT UX_AjusteSemanaConcepto UNIQUE (empresa_id, anio, NoSemana, empleado_id, clave)
);
GO
-- Opción del menú, junto al Reporte Asistencia Txt
IF NOT EXISTS (SELECT 1 FROM dbo.MenuOpcion WHERE url = 'ajustesSemana')
    INSERT INTO dbo.MenuOpcion (seccion, nombre, url, icono, orden, activo)
    VALUES ('Reportes', 'Ajustes de la semana (TXT)', 'ajustesSemana', '<i class="fa fa-sliders"></i>', 385, 1);
GO
-- Permiso a quien ya puede descargar el TXT
INSERT INTO dbo.UsuarioPermiso (idUsuario, idOpcion)
SELECT p.idUsuario, n.id
FROM dbo.UsuarioPermiso p
JOIN dbo.MenuOpcion o ON o.id = p.idOpcion AND o.url = 'controllerReporteAsistenciatxt'
CROSS JOIN (SELECT id FROM dbo.MenuOpcion WHERE url = 'ajustesSemana') n
WHERE NOT EXISTS (SELECT 1 FROM dbo.UsuarioPermiso x WHERE x.idUsuario = p.idUsuario AND x.idOpcion = n.id);
GO
