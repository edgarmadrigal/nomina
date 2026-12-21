-- 2026-12-21 Tolerancia de 10 minutos en la entrada de los horarios de IBF (sin retardo hasta las 07:10 / 08:10).
UPDATE Nominas.dbo.horarios SET entrada_Inicio = '07:10' WHERE id = 1070 AND nombre = 'IBF TURNO 1';
UPDATE Nominas.dbo.horarios SET entrada_Inicio = '08:10' WHERE id = 1071 AND nombre = 'IBF ADMINISTRATIVO';
SELECT id, nombre, CONVERT(char(5), entrada_Inicio, 108) entrada FROM Nominas.dbo.horarios WHERE id IN (1070, 1071);
GO
