-- =============================================================================
-- PRENÓMINA EN TORREON (2026-12-31): con Torreón unificado (torreon_unificado.sql)
-- la prenómina deja de ser de PROCESOS_SECOS (8, oculta) y pasa a TORREON (10)
-- con las mismas constantes y las mismas claves de Microsip (existen igual en
-- MLATT1). Las capturas viejas de la empresa 8 se quedan como historial.
-- Para regresar: torreon_unificado_revertir.sql.
-- =============================================================================
SET NOCOUNT ON;
IF NOT EXISTS (SELECT 1 FROM dbo.PrenominaConfig WHERE empresa_id = 10)
    INSERT INTO dbo.PrenominaConfig (empresa_id, premio, factorFalta, tarifaTE_LV, tarifaTE_Sab, tarifaTE_Dom,
                                     diasSemana, topeTEDoble, activo, pagoSistemaNeto)
    SELECT 10, premio, factorFalta, tarifaTE_LV, tarifaTE_Sab, tarifaTE_Dom, diasSemana, topeTEDoble, 1, pagoSistemaNeto
    FROM dbo.PrenominaConfig WHERE empresa_id = 8;
UPDATE dbo.PrenominaConfig SET activo = 0 WHERE empresa_id = 8;

INSERT INTO dbo.PrenominaConceptoMicrosip (empresa_id, campo, claveMicrosip)
SELECT 10, p.campo, p.claveMicrosip FROM dbo.PrenominaConceptoMicrosip p
WHERE p.empresa_id = 8
  AND NOT EXISTS (SELECT 1 FROM dbo.PrenominaConceptoMicrosip x WHERE x.empresa_id = 10 AND x.campo = p.campo AND x.claveMicrosip = p.claveMicrosip);

SELECT 'config' k, empresa_id, activo FROM dbo.PrenominaConfig;
SELECT 'claves' k, empresa_id, COUNT(*) n FROM dbo.PrenominaConceptoMicrosip GROUP BY empresa_id;
GO
