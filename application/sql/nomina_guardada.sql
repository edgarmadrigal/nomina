-- =============================================
-- Nómina completa - Etapa 3: nómina guardada en el sistema (solo administrador).
--   NomNomina   una nómina calculada por el sistema (empresa + nómina de Microsip de referencia)
--               estatus A = abierta (se puede recalcular y volver a guardar), C = cerrada (ya no cambia)
--   NomPago     un pago por empleado: días, totales, datos del ISR y lo que dio Microsip (para cuadrar)
--   NomPagoDet  renglones del pago (percepciones y retenciones) con gravable/exento
-- No modifica ninguna tabla existente. Los acumulados (ISR del mes, aguinaldo, anual) saldrán de estas
-- tablas cuando ya no se dependa de PAGOS_NOMINA de Microsip.
-- =============================================
USE [Nominas];
GO

IF OBJECT_ID('dbo.NomNomina') IS NULL
CREATE TABLE dbo.NomNomina (
    id                INT IDENTITY(1,1) PRIMARY KEY,
    empresa_id        INT           NOT NULL,
    nominaMicrosipId  INT           NOT NULL,
    tipo              CHAR(1)       NOT NULL DEFAULT 'N',
    fechaInicial      DATE          NOT NULL,
    fechaFinal        DATE          NOT NULL,
    fechaPago         DATE          NOT NULL,
    fuente            VARCHAR(10)   NOT NULL,          -- microsip / sistema (de dónde salieron las entradas)
    estatus           CHAR(1)       NOT NULL DEFAULT 'A',
    empleados         INT           NOT NULL DEFAULT 0,
    totalPercep       DECIMAL(14,2) NOT NULL DEFAULT 0,
    totalReten        DECIMAL(14,2) NOT NULL DEFAULT 0,
    totalNeto         DECIMAL(14,2) NOT NULL DEFAULT 0,
    netoMicrosip      DECIMAL(14,2) NOT NULL DEFAULT 0,
    identicos         INT           NOT NULL DEFAULT 0,  -- empleados que dieron igual que Microsip al guardar
    anioTarifa        INT           NULL,
    usuario_id        INT           NULL,
    fecha             DATETIME      NOT NULL DEFAULT GETDATE(),
    usuarioCierre     INT           NULL,
    fechaCierre       DATETIME      NULL
);
GO
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'UX_NomNomina')
CREATE UNIQUE INDEX UX_NomNomina ON dbo.NomNomina (empresa_id, nominaMicrosipId);
GO

IF OBJECT_ID('dbo.NomPago') IS NULL
CREATE TABLE dbo.NomPago (
    id            INT IDENTITY(1,1) PRIMARY KEY,
    nomina_id     INT           NOT NULL REFERENCES dbo.NomNomina (id),
    empleadoMs    INT           NOT NULL,             -- EMPLEADO_ID de Microsip
    numero        VARCHAR(20)   NOT NULL,
    nombre        VARCHAR(120)  NULL,
    sd            DECIMAL(14,2) NOT NULL DEFAULT 0,
    sbc           DECIMAL(14,2) NOT NULL DEFAULT 0,
    diasTrab      DECIMAL(9,2)  NOT NULL DEFAULT 0,
    diasVac       DECIMAL(9,2)  NOT NULL DEFAULT 0,
    faltas        DECIMAL(9,2)  NOT NULL DEFAULT 0,
    horasExt      DECIMAL(9,2)  NOT NULL DEFAULT 0,
    percep        DECIMAL(14,2) NOT NULL DEFAULT 0,
    reten         DECIMAL(14,2) NOT NULL DEFAULT 0,
    neto          DECIMAL(14,2) NOT NULL DEFAULT 0,
    gravable      DECIMAL(14,2) NOT NULL DEFAULT 0,
    irregular     DECIMAL(14,2) NOT NULL DEFAULT 0,
    isrTarifa     DECIMAL(14,2) NOT NULL DEFAULT 0,
    subsidio      DECIMAL(14,2) NOT NULL DEFAULT 0,
    isr           DECIMAL(14,2) NOT NULL DEFAULT 0,
    imss          DECIMAL(14,2) NOT NULL DEFAULT 0,
    imssPatron    DECIMAL(14,2) NOT NULL DEFAULT 0,
    acumGravable  DECIMAL(14,2) NOT NULL DEFAULT 0,   -- gravable ordinario del mes de nómina hasta este pago
    acumDias      DECIMAL(9,2)  NOT NULL DEFAULT 0,
    netoMicrosip  DECIMAL(14,2) NOT NULL DEFAULT 0,
    difs          INT           NOT NULL DEFAULT 0    -- renglones distintos a Microsip al guardar
);
GO
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'UX_NomPago')
CREATE UNIQUE INDEX UX_NomPago ON dbo.NomPago (nomina_id, empleadoMs);
GO
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_NomPago_numero')
CREATE INDEX IX_NomPago_numero ON dbo.NomPago (numero);
GO

IF OBJECT_ID('dbo.NomPagoDet') IS NULL
CREATE TABLE dbo.NomPagoDet (
    id          INT IDENTITY(1,1) PRIMARY KEY,
    pago_id     INT           NOT NULL REFERENCES dbo.NomPago (id) ON DELETE CASCADE,
    conceptoMs  INT           NULL,                  -- CONCEPTO_NO_ID de Microsip
    clave       VARCHAR(20)   NOT NULL,
    nombre      VARCHAR(100)  NULL,
    naturaleza  CHAR(1)       NOT NULL,              -- P percepción / R retención
    importe     DECIMAL(14,2) NOT NULL DEFAULT 0,
    gravable    DECIMAL(14,2) NOT NULL DEFAULT 0,
    exento      DECIMAL(14,2) NOT NULL DEFAULT 0,
    unidades    DECIMAL(14,4) NOT NULL DEFAULT 0,
    origen      VARCHAR(20)   NULL,                  -- calculado / capturado / microsip
    importeMs   DECIMAL(14,2) NOT NULL DEFAULT 0     -- lo que dio Microsip en ese renglón
);
GO
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_NomPagoDet_pago')
CREATE INDEX IX_NomPagoDet_pago ON dbo.NomPagoDet (pago_id);
GO

-- 2026-12-31: para que el acumulado del mes (ajuste del ISR) salga de las nóminas guardadas
IF COL_LENGTH('dbo.NomPago', 'mens') IS NULL
ALTER TABLE dbo.NomPago ADD mens DECIMAL(14,2) NOT NULL CONSTRAINT DF_NomPago_mens DEFAULT 0;   -- gravable tipo mensual (VPA)
GO
IF COL_LENGTH('dbo.NomPago', 'hex') IS NULL
ALTER TABLE dbo.NomPago ADD hex DECIMAL(14,2) NOT NULL CONSTRAINT DF_NomPago_hex DEFAULT 0;    -- exentos que no son fondo de ahorro ni horas extra
GO
