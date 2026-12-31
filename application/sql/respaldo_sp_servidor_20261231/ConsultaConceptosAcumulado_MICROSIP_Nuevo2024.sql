-- =============================================
-- Author:		Edgar Madrigal
-- Create date: 2021-09-22
-- Description:	Se tarda aprox 5 minutos 40 segundos ,por que consulta todas las bd de MICROSIP
-- EXEC ConsultaConceptosAcumulado_MICROSIP_Nuevo2024  '2023-01-02','2023-12-31'
-- =============================================
CREATE PROCEDURE [dbo].[ConsultaConceptosAcumulado_MICROSIP_Nuevo2024]
 @FechaInicio     varchar(max)
,@FechaFin     varchar(max)
AS
BEGIN
--DECLARE @FechaInicio     varchar(max)
--			DECLARE @FechaFin     varchar(max)	,@EmpresaID int
--			SET @FechaInicio='2021-12-28'
--			SET	@FechaFin  ='2022-12-25' 
--IF EXISTS (SELECT * FROM #C99) 
--BEGIN 
--   DROP TABLE #C99
--END
--ELSE
--BEGIN
--    SELECT 2
--END
DECLARE @EMPRESAS INT, @cols99 NVARCHAR(MAX), @query99 NVARCHAR(MAX), @consulta varchar(max),@linked varchar(max),@nombreLinked	varchar(max)	
DECLARE @TODO TABLE(NUMERO VARCHAR(MAX),APELLIDO_PATERNO  VARCHAR(MAX),APELLIDO_MATERNO VARCHAR(MAX),NOMBRES VARCHAR(MAX),RFC VARCHAR(MAX),CURP VARCHAR(MAX),REG_IMSS VARCHAR(MAX)
							,FECHA_INGRESO VARCHAR(MAX),REG_PATRONAL VARCHAR(MAX),gpo VARCHAR(MAX),IMPORTE DECIMAL(18,2),FRECUENCIA_NOMBRE VARCHAR(MAX),NOMBRECONCEPTO VARCHAR(MAX))		  
				set     @consulta =
							'SELECT	e.NUMERO, 
							e.APELLIDO_PATERNO,
							e.APELLIDO_MATERNO,
							e.NOMBRES,		
							e.RFC, 		
							e.CURP, 
							e.REG_IMSS,
							COALESCE((SELECT MAX(INC24.FECHA) FROM INCIDENCIAS INC24 WHERE INC24.EMPLEADO_ID =  pn.EMPLEADO_ID AND INC24.TIPO = ''R''),e.FECHA_INGRESO) as FECHA_INGRESO, 			
							REG.NUM_REG_PATRONAL AS REG_PATRONAL,	
						   (SELECT OTRO_REG2 FROM DATOS_EMPRESA) as gpo,
							COALESCE(pd.IMPORTE,0) AS IMPORTE,	
							f.NOMBRE FRECUENCIA_NOMBRE, 
							c.NOMBRE AS NOMBRECONCEPTO			
				FROM PAGOS_NOMINA pn
					  INNER JOIN EMPLEADOS e								ON		(e.EMPLEADO_ID =pn.EMPLEADO_ID)
					  LEFT OUTER JOIN DEPTOS_NO d							ON      (d.DEPTO_NO_ID = e.DEPTO_NO_ID)
					  LEFT OUTER JOIN PUESTOS_NO p							ON      (p.PUESTO_NO_ID = e.PUESTO_NO_ID)
					  INNER JOIN FRECUENCIAS_PAGO f							ON      (f.FREPAG_ID = e.FREPAG_ID)
					  INNER JOIN NOMINAS n									ON      (n.NOMINA_ID = pn.NOMINA_ID)
					  INNER JOIN PAGOS_NOMINA_DET  pd						ON      (pn.PAGO_NOMINA_ID = pd.PAGO_NOMINA_ID)
					  INNER JOIN CONCEPTOS_NO c								ON		(c.CONCEPTO_NO_ID = pd.CONCEPTO_NO_ID)
					  LEFT JOIN REG_PATRONALES REG							ON      (REG.REG_PATRONAL_ID=e.REG_PATRONAL_ID)
					WHERE n.FECHA between  '''+@FechaInicio+''' and '''+@FechaFin+'''  AND NATURALEZA=''P'' 
					ORDER BY e.NOMBRE_COMPLETO,n.FECHA
				'
				set @EMPRESAS=1
				WHILE @EMPRESAS<16
				BEGIN
					IF @EMPRESAS=5
					BEGIN
						SET @EMPRESAS=@EMPRESAS+1
					END
					ELSE
					BEGIN
						SET @nombreLinked = (SELECT nombre FROM [Nominas].[dbo].[empresas] where id=@EMPRESAS)
						set @linked =N'select  * from openquery('+ @nombreLinked+',''' + REPLACE(@consulta, '''', '''''') + ''')'
						INSERT INTO @TODO EXEC (@linked)
						SET @EMPRESAS=@EMPRESAS+1
					END
				END
				SET @EMPRESAS=33
				WHILE @EMPRESAS<39
				BEGIN
						SET @nombreLinked = (SELECT nombre FROM [Nominas].[dbo].[empresas] where id=@EMPRESAS)
						set @linked =N'select  * from openquery('+ @nombreLinked+',''' + REPLACE(@consulta, '''', '''''') + ''')'
						INSERT INTO @TODO EXEC (@linked)
						SET @EMPRESAS=@EMPRESAS+1
				END
				SET @EMPRESAS=17 ---DTL
						SET @nombreLinked = (SELECT nombre FROM [Nominas].[dbo].[empresas] where id=@EMPRESAS)
						set @linked =N'select  * from openquery('+ @nombreLinked+',''' + REPLACE(@consulta, '''', '''''') + ''')'
						INSERT INTO @TODO EXEC (@linked)						
						SELECT * INTO #C99 from @TODO

SET @cols99 =  STUFF((SELECT  DISTINCT ',' + QUOTENAME(c.NOMBRECONCEPTO) FROM #C99 as c   FOR XML PATH(''), TYPE).value('(./text())[1]', 'NVARCHAR(MAX)'), 1,1, '');

SET @query99 = 'SELECT [Numero],APELLIDO_PATERNO,APELLIDO_MATERNO,NOMBRES,RFC,CURP,REG_IMSS,FECHA_INGRESO,REG_PATRONAL,gpo,'
+@cols99+'from (SELECT [Numero],APELLIDO_PATERNO,APELLIDO_MATERNO,NOMBRES,RFC,CURP,REG_IMSS,FECHA_INGRESO,REG_PATRONAL,gpo,IMPORTE,NOMBRECONCEPTO
FROM #C99 )x pivot (SUM(IMPORTE) for NOMBRECONCEPTO in ('+@cols99+')) p';

EXECUTE (@query99);

END