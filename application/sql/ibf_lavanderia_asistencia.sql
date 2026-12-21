-- =============================================
-- 2026-12-21 Regresa a IBF LAVANDERIA (44) la asistencia procesada que se pasó a IBF (47).
-- Causa: ActualizaChecadasBiostar terminaba con "empresa_id = empresa con el mismo nombreEmpresa"
-- en TODA la tabla; los renglones viejos de la 44 decían "IBF" (su nombre antes de renombrarla),
-- así que al crear la nueva IBF (47) cada proceso los movía a la 47 (semanas 43 a 51).
-- Se reconocen porque el nombre es el de Microsip del empleado de la 44 (los de la 47 traen el
-- nombre corto del reloj Anviz). Si la 44 ya tiene ese renglón (semana 50), la copia de la 47 se borra.
-- El procedimiento ya se corrigió (ActualizaChecadasBiostar.sql).
-- =============================================
SET XACT_ABORT ON;
BEGIN TRAN;

DELETE a
FROM Nominas.dbo.asistenciaBioStar a
JOIN Nominas.dbo.empleados e ON e.empresa_id = 44 AND e.empleado_id_norm = LTRIM(RTRIM(a.Numero)) COLLATE DATABASE_DEFAULT
WHERE a.empresa_id = 47 AND a.Nombre = e.NOMBRE_COMPLETO
  AND EXISTS (SELECT 1 FROM Nominas.dbo.asistenciaBioStar x
              WHERE x.empresa_id = 44 AND x.NoSemana = a.NoSemana AND x.anio = a.anio AND x.Numero = a.Numero);
SELECT @@ROWCOUNT AS borradosRepetidos;

UPDATE a SET a.empresa_id = 44, a.nombreEmpresa = 'IBF LAVANDERIA'
FROM Nominas.dbo.asistenciaBioStar a
JOIN Nominas.dbo.empleados e ON e.empresa_id = 44 AND e.empleado_id_norm = LTRIM(RTRIM(a.Numero)) COLLATE DATABASE_DEFAULT
WHERE a.empresa_id = 47 AND a.Nombre = e.NOMBRE_COMPLETO;
SELECT @@ROWCOUNT AS regresadosALavanderia;

-- Nombre de empresa al día en toda la tabla (empresa_id manda)
UPDATE a SET a.nombreEmpresa = e.nombre
FROM Nominas.dbo.asistenciaBioStar a JOIN Nominas.dbo.empresas e ON e.id = a.empresa_id
WHERE a.nombreEmpresa <> e.nombre OR a.nombreEmpresa IS NULL;
SELECT @@ROWCOUNT AS nombresCorregidos;

COMMIT;
GO
