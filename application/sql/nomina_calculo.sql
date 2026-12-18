-- =============================================
-- Nómina completa - Etapa 1 (cálculo). Solo la ve el administrador.
--   NomTarifa        tarifas por año (ISR mensual, subsidio, cesantía y vejez, ISR anual)
--   NomParametro     UMA, salario mínimo, % de subsidio, etc. con fecha de vigencia
--   NomCuotaIMSS     porcentajes obrero/patrón por ramo del IMSS
--   NomRegPatronal   registros patronales y prima de riesgo por empresa
--   NomConcepto      conceptos de nómina por empresa (percepciones / retenciones)
--   NomEmpleado      datos fiscales del empleado (RFC, CURP, NSS, SD, SBC)
--   dbo.NomImportaMicrosip @empresa_id   trae todo lo anterior de Microsip (no borra lo capturado)
-- No modifica ninguna tabla existente (solo agrega opciones a dbo.MenuOpcion).
-- =============================================
USE [Nominas];
GO

IF OBJECT_ID('dbo.NomTarifa') IS NULL
CREATE TABLE dbo.NomTarifa (
    id              INT IDENTITY(1,1) PRIMARY KEY,
    anio            INT           NOT NULL,
    tipo            VARCHAR(20)   NOT NULL,   -- ISR_MENSUAL / SUBSIDIO / CESANTIA / ISR_ANUAL
    limiteInferior  DECIMAL(14,2) NOT NULL,
    cuotaFija       DECIMAL(14,2) NOT NULL DEFAULT 0,
    porcentaje      DECIMAL(9,6)  NOT NULL DEFAULT 0
);
GO
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_NomTarifa')
CREATE UNIQUE INDEX IX_NomTarifa ON dbo.NomTarifa (anio, tipo, limiteInferior);
GO

IF OBJECT_ID('dbo.NomParametro') IS NULL
CREATE TABLE dbo.NomParametro (
    clave        VARCHAR(30)   NOT NULL,   -- UMA / SALARIO_MINIMO / UMI / SUBSIDIO_PCT / SUBSIDIO_TOPE_MENSUAL / PERIODO_MENSUAL
    vigenteDesde DATE          NOT NULL,
    valor        DECIMAL(14,6) NOT NULL,
    descripcion  VARCHAR(200)  NULL,
    CONSTRAINT PK_NomParametro PRIMARY KEY (clave, vigenteDesde)
);
GO

IF OBJECT_ID('dbo.NomCuotaIMSS') IS NULL
CREATE TABLE dbo.NomCuotaIMSS (
    clave        VARCHAR(30)   NOT NULL,
    vigenteDesde DATE          NOT NULL,
    nombre       VARCHAR(100)  NOT NULL,
    base         VARCHAR(20)   NOT NULL,   -- SBC / EXCEDENTE_3UMA / UMA
    obrero       DECIMAL(9,6)  NOT NULL DEFAULT 0,   -- en %
    patron       DECIMAL(9,6)  NOT NULL DEFAULT 0,   -- en % (CESANTIA patrón sale de NomTarifa)
    CONSTRAINT PK_NomCuotaIMSS PRIMARY KEY (clave, vigenteDesde)
);
GO

IF OBJECT_ID('dbo.NomRegPatronal') IS NULL
CREATE TABLE dbo.NomRegPatronal (
    empresa_id   INT           NOT NULL,
    registro     VARCHAR(20)   NOT NULL,
    primaRiesgo  DECIMAL(9,6)  NOT NULL,   -- en %
    claseRiesgo  VARCHAR(10)   NULL,
    microsipId   INT           NULL,
    CONSTRAINT PK_NomRegPatronal PRIMARY KEY (empresa_id, registro)
);
GO

IF OBJECT_ID('dbo.NomConcepto') IS NULL
CREATE TABLE dbo.NomConcepto (
    empresa_id    INT           NOT NULL,
    clave         VARCHAR(20)   NOT NULL,
    nombre        VARCHAR(150)  NOT NULL,
    naturaleza    CHAR(1)       NOT NULL,   -- P percepción / R retención (deducción)
    tipo          CHAR(1)       NULL,       -- tipo de Microsip (G general, O otro pago, P préstamo, A ahorro)
    tipoSAT       INT           NULL,       -- catálogo c_TipoPercepcion / c_TipoDeduccion / c_TipoOtroPago
    idInterno     VARCHAR(10)   NULL,       -- concepto especial de Microsip (1 sueldo, 2 séptimo, 8 ISR, 9 IMSS...)
    exencionISR   CHAR(1)       NULL,       -- G gravado / E exento horas extra / A exento por días UMA / T total
    diasExentos   DECIMAL(9,2)  NOT NULL DEFAULT 0,  -- días de UMA exentos (prima dominical 1/sem, vacacional 15, aguinaldo 30)
    expresion     VARCHAR(1000) NULL,
    microsipId    INT           NULL,
    activo        BIT           NOT NULL DEFAULT 1,
    CONSTRAINT PK_NomConcepto PRIMARY KEY (empresa_id, clave)
);
GO

IF OBJECT_ID('dbo.NomEmpleado') IS NULL
CREATE TABLE dbo.NomEmpleado (
    empresa_id       INT           NOT NULL,
    empleado_id      VARCHAR(20)   NOT NULL,
    nombre           VARCHAR(150)  NULL,
    rfc              VARCHAR(20)   NULL,
    curp             VARCHAR(20)   NULL,
    nss              VARCHAR(20)   NULL,
    fechaIngreso     DATE          NULL,
    salarioDiario    DECIMAL(14,2) NOT NULL DEFAULT 0,
    sbc              DECIMAL(14,2) NOT NULL DEFAULT 0,   -- salario base de cotización (integrado)
    registroPatronal VARCHAR(20)   NULL,
    estatus          CHAR(1)       NULL,                  -- A activo / B baja
    microsipId       INT           NULL,
    actualizado      DATETIME      NOT NULL DEFAULT GETDATE(),
    CONSTRAINT PK_NomEmpleado PRIMARY KEY (empresa_id, empleado_id)
);
GO

-- ---------- Valores 2026 ----------
MERGE dbo.NomParametro AS t
USING (VALUES
    ('UMA',                   '2025-02-01', 113.140000, 'UMA diaria 2025'),
    ('UMA',                   '2026-02-01', 117.310000, 'UMA diaria 2026'),
    ('SALARIO_MINIMO',        '2026-01-01', 315.040000, 'Salario mínimo general 2026'),
    ('UMI',                   '2026-02-01', 100.810000, 'Unidad mixta INFONAVIT 2026'),
    ('SUBSIDIO_PCT',          '2026-01-01',  15.590000, 'Subsidio para el empleo: % de la UMA mensual (decreto 2026)'),
    ('SUBSIDIO_TOPE_MENSUAL', '2026-01-01', 11492.660000, 'Ingreso mensual máximo con subsidio'),
    ('PERIODO_MENSUAL',       '2000-01-01',  30.400000, 'Días del mes para proporcionar la tarifa mensual')
) AS s (clave, vigenteDesde, valor, descripcion)
ON t.clave = s.clave AND t.vigenteDesde = s.vigenteDesde
WHEN NOT MATCHED THEN INSERT (clave, vigenteDesde, valor, descripcion) VALUES (s.clave, s.vigenteDesde, s.valor, s.descripcion);
GO

-- Cuotas IMSS (Ley del Seguro Social). Cesantía y vejez patronal 2026 va por tabla (NomTarifa CESANTIA).
MERGE dbo.NomCuotaIMSS AS t
USING (VALUES
    ('EM_CUOTA_FIJA',  '2026-01-01', 'Enf. y mat. cuota fija',            'UMA',            0.000, 20.400),
    ('EM_EXCEDENTE',   '2026-01-01', 'Enf. y mat. excedente de 3 UMA',    'EXCEDENTE_3UMA', 0.400,  1.100),
    ('EM_DINERO',      '2026-01-01', 'Enf. y mat. prestaciones en dinero','SBC',            0.250,  0.700),
    ('EM_PENSIONADOS', '2026-01-01', 'Enf. y mat. gastos médicos pens.',  'SBC',            0.375,  1.050),
    ('INVALIDEZ_VIDA', '2026-01-01', 'Invalidez y vida',                  'SBC',            0.625,  1.750),
    ('RETIRO',         '2026-01-01', 'Retiro',                            'SBC',            0.000,  2.000),
    ('CESANTIA_VEJEZ', '2026-01-01', 'Cesantía y vejez',                  'SBC',            1.125,  0.000),
    ('GUARDERIAS',     '2026-01-01', 'Guarderías y prest. sociales',      'SBC',            0.000,  1.000),
    ('INFONAVIT',      '2026-01-01', 'INFONAVIT',                         'SBC',            0.000,  5.000)
) AS s (clave, vigenteDesde, nombre, base, obrero, patron)
ON t.clave = s.clave AND t.vigenteDesde = s.vigenteDesde
WHEN NOT MATCHED THEN INSERT (clave, vigenteDesde, nombre, base, obrero, patron) VALUES (s.clave, s.vigenteDesde, s.nombre, s.base, s.obrero, s.patron);
GO

-- ---------- Menú: sección Nómina (solo administradores, ver PermisoModel::menuUsuario) ----------
MERGE dbo.MenuOpcion AS t
USING (VALUES
    ('Nomina', 'Cálculo de nómina',    'NominaCalculo',   '<i class="fa fa-calculator"></i>', 900),
    ('Nomina', 'Catálogos de nómina',  'NominaCatalogos', '<i class="fa fa-book"></i>',       910)
) AS s (seccion, nombre, url, icono, orden)
ON t.url = s.url
WHEN NOT MATCHED THEN INSERT (seccion, nombre, url, icono, orden) VALUES (s.seccion, s.nombre, s.url, s.icono, s.orden);
GO

-- ---------- Importar de Microsip ----------
CREATE OR ALTER PROCEDURE dbo.NomImportaMicrosip
    @empresa_id INT
AS
BEGIN
    SET NOCOUNT ON;
    DECLARE @srv NVARCHAR(128) = (SELECT servidor FROM dbo.MicrosipEmpresa WHERE empresa_id = @empresa_id AND activo = 1);
    IF @srv IS NULL BEGIN SELECT 0 AS exito, 'La empresa no tiene Microsip.' AS mensaje; RETURN; END;

    DECLARE @q NVARCHAR(MAX), @sql NVARCHAR(MAX);

    -- Tarifas (las de Microsip son iguales en todas las empresas; se toman del año más reciente de cada tipo)
    CREATE TABLE #T (anio INT, tipo VARCHAR(60), li DECIMAL(14,2), c1 DECIMAL(14,2), p DECIMAL(9,6));
    SET @q = N'SELECT t.ANO AS A1, TRIM(tt.NOMBRE) AS A2, d.LIMITE_INFERIOR AS A3, d.CUOTA1 AS A4, d.PCTJE1 AS A5 FROM TABLAS_NO t JOIN TIPOS_TABLAS_NO tt ON tt.TIPO_TABLA_NO_ID = t.TIPO_TABLA_NO_ID JOIN TABLAS_NO_DET d ON d.TABLA_NO_ID = t.TABLA_NO_ID WHERE t.ANO >= 2025';
    SET @sql = N'INSERT INTO #T SELECT * FROM OPENQUERY(' + QUOTENAME(@srv) + N', ''' + REPLACE(@q, '''', '''''') + N''')';
    EXEC (@sql);
    INSERT INTO dbo.NomTarifa (anio, tipo, limiteInferior, cuotaFija, porcentaje)
    SELECT DISTINCT x.anio, x.tipo, x.li, x.c1, x.p
    FROM (SELECT anio, li, c1, p,
                 CASE WHEN tipo LIKE 'ISR mensual%' THEN 'ISR_MENSUAL' WHEN tipo LIKE 'ISR anual%' THEN 'ISR_ANUAL'
                      WHEN tipo LIKE 'SUBEM mensual%' THEN 'SUBSIDIO' WHEN tipo LIKE 'Cesant%' THEN 'CESANTIA' END AS tipo
          FROM #T) x
    WHERE x.tipo IS NOT NULL
      AND NOT EXISTS (SELECT 1 FROM dbo.NomTarifa n WHERE n.anio = x.anio AND n.tipo = x.tipo AND n.limiteInferior = x.li);

    -- Registro patronal
    CREATE TABLE #R (id INT, reg VARCHAR(20), prima DECIMAL(9,6), clase VARCHAR(10));
    SET @q = N'SELECT REG_PATRONAL_ID AS A1, TRIM(NUM_REG_PATRONAL) AS A2, PRIMA_RIESGO AS A3, CLASE_RIESGO_SAT AS A4 FROM REG_PATRONALES';
    SET @sql = N'INSERT INTO #R SELECT * FROM OPENQUERY(' + QUOTENAME(@srv) + N', ''' + REPLACE(@q, '''', '''''') + N''')';
    EXEC (@sql);
    MERGE dbo.NomRegPatronal AS t
    USING (SELECT * FROM #R WHERE reg IS NOT NULL) AS s ON t.empresa_id = @empresa_id AND t.registro = s.reg
    WHEN MATCHED THEN UPDATE SET primaRiesgo = s.prima, claseRiesgo = s.clase, microsipId = s.id
    WHEN NOT MATCHED THEN INSERT (empresa_id, registro, primaRiesgo, claseRiesgo, microsipId) VALUES (@empresa_id, s.reg, s.prima, s.clase, s.id);

    -- Conceptos
    CREATE TABLE #C (id INT, clave VARCHAR(20), nombre VARCHAR(150), nat CHAR(1), tipo CHAR(1), sat INT, ii VARCHAR(10),
                     ex CHAR(1), dias DECIMAL(9,2), expr VARCHAR(1000), oculto CHAR(1));
    SET @q = N'SELECT CONCEPTO_NO_ID AS A1, TRIM(CLAVE) AS A2, TRIM(NOMBRE) AS A3, NATURALEZA AS A4, TIPO AS A5, TIPO_SAT AS A6, TRIM(ID_INTERNO) AS A7, EXENCION_ISR AS A8, SALMIN_EXEN AS A9, CAST(SUBSTRING(EXPRESION FROM 1 FOR 1000) AS VARCHAR(1000)) AS A10, OCULTO AS A11 FROM CONCEPTOS_NO';
    SET @sql = N'INSERT INTO #C SELECT * FROM OPENQUERY(' + QUOTENAME(@srv) + N', ''' + REPLACE(@q, '''', '''''') + N''')';
    EXEC (@sql);
    MERGE dbo.NomConcepto AS t
    USING (SELECT * FROM #C WHERE clave IS NOT NULL) AS s ON t.empresa_id = @empresa_id AND t.clave = s.clave
    WHEN MATCHED THEN UPDATE SET nombre = s.nombre, naturaleza = s.nat, tipo = s.tipo, tipoSAT = s.sat, idInterno = s.ii,
                                 exencionISR = s.ex, diasExentos = ISNULL(s.dias, 0), expresion = s.expr, microsipId = s.id
    WHEN NOT MATCHED THEN INSERT (empresa_id, clave, nombre, naturaleza, tipo, tipoSAT, idInterno, exencionISR, diasExentos, expresion, microsipId, activo)
                          VALUES (@empresa_id, s.clave, s.nombre, s.nat, s.tipo, s.sat, s.ii, s.ex, ISNULL(s.dias, 0), s.expr, s.id,
                                  CASE WHEN s.oculto = 'S' THEN 0 ELSE 1 END);

    -- Empleados (datos fiscales)
    CREATE TABLE #E (id INT, num VARCHAR(20), nombre VARCHAR(150), rfc VARCHAR(20), curp VARCHAR(20), nss VARCHAR(20),
                     ingreso DATE, sd DECIMAL(14,2), sbc DECIMAL(14,2), regId INT, estatus CHAR(1));
    SET @q = N'SELECT EMPLEADO_ID AS A1, TRIM(NUMERO) AS A2, TRIM(NOMBRE_COMPLETO) AS A3, TRIM(RFC) AS A4, TRIM(CURP) AS A5, TRIM(REG_IMSS) AS A6, FECHA_INGRESO AS A7, SALARIO_DIARIO AS A8, SALARIO_INTEG AS A9, REG_PATRONAL_ID AS A10, ESTATUS AS A11 FROM EMPLEADOS';
    SET @sql = N'INSERT INTO #E SELECT * FROM OPENQUERY(' + QUOTENAME(@srv) + N', ''' + REPLACE(@q, '''', '''''') + N''')';
    EXEC (@sql);
    MERGE dbo.NomEmpleado AS t
    USING (SELECT e.*, r.reg FROM #E e LEFT JOIN #R r ON r.id = e.regId WHERE e.num IS NOT NULL) AS s
       ON t.empresa_id = @empresa_id AND t.empleado_id = s.num
    WHEN MATCHED THEN UPDATE SET nombre = s.nombre, rfc = s.rfc, curp = s.curp, nss = s.nss, fechaIngreso = s.ingreso,
                                 salarioDiario = ISNULL(s.sd, 0), sbc = ISNULL(s.sbc, 0), registroPatronal = s.reg,
                                 estatus = s.estatus, microsipId = s.id, actualizado = GETDATE()
    WHEN NOT MATCHED THEN INSERT (empresa_id, empleado_id, nombre, rfc, curp, nss, fechaIngreso, salarioDiario, sbc, registroPatronal, estatus, microsipId)
                          VALUES (@empresa_id, s.num, s.nombre, s.rfc, s.curp, s.nss, s.ingreso, ISNULL(s.sd, 0), ISNULL(s.sbc, 0), s.reg, s.estatus, s.id);

    SELECT 1 AS exito,
           (SELECT COUNT(*) FROM #E) AS empleados, (SELECT COUNT(*) FROM #C) AS conceptos,
           (SELECT COUNT(*) FROM #R) AS registros, (SELECT COUNT(*) FROM #T) AS tarifas,
           'Importado de Microsip (' + @srv + ').' AS mensaje;
END
GO
