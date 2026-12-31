-- =============================================
-- Author:		Edgar Madrigal
-- Create date: 2021-09-22
-- Description:	ConsultaReporteRetenciones
-- EXEC [dbo].[ConsultaReporteRetenciones]  '2023/03/20','2023/03/26'
-- =============================================
CREATE PROCEDURE [dbo].[ConsultaReporteRetenciones]
@FechaInicio     varchar(max), @FechaFin     varchar(max)
AS
BEGIN

		DECLARE @OPENQUERY nvarchar(4000),  @LinkedServer nvarchar(4000)	
		DECLARE @consulta	varchar(max), @where    varchar(max), @columna    varchar(max)

	DECLARE @EMPRESA TABLE(NOMBRECONCEPTO VARCHAR(MAX),IMPORTE decimal(18,2))
	DECLARE @RETENCIONES TABLE(NOMBRECONCEPTO VARCHAR(MAX),IMPORTE decimal(18,2))
	DECLARE @RETENCIONES_TOTAL TABLE(NOMBRECONCEPTO VARCHAR(MAX),IMPORTE decimal(18,2),fechaInicio VARCHAR(MAX),fechaFin varchar(max))
DECLARE @id_empresa INT
SET @id_empresa = 1


WHILE (@id_empresa <16)
BEGIN
	if @id_empresa=5 or @id_empresa=11 or @id_empresa=13 
	begin
		SET @id_empresa = @id_empresa + 1
	end
	else begin

		SET @LinkedServer =  CONVERT(VARCHAR,(SELECT nombre FROM [Nominas].[dbo].empresas where id =ISNULL(CONVERT(INT,@id_empresa),1)))
		SET @OPENQUERY = 'SELECT * FROM OPENQUERY('+ @LinkedServer + ','''
		SET @where	  ='  n.tipo_nom=''N'' and NATURALEZA=''R''  AND c.NOMBRE NOT IN(''ISR'',''PENSION ALIMENTICIA M'',''Ajuste al Subsidio Causado'',''PENSION ALIMENTICIA'',''Seguro social'')
		and n.FECHA between '''+@FechaInicio+''' and '''+@FechaFin  +''' GROUP BY NOMBRECONCEPTO ORDER BY c.NOMBRE_ABREV'

		SET @consulta = N'SELECT	
							c.NOMBRE_ABREV AS NOMBRECONCEPTO,	
							SUM(pd.IMPORTE)	
				FROM PAGOS_NOMINA pn
						INNER JOIN EMPLEADOS e								ON		(e.EMPLEADO_ID =pn.EMPLEADO_ID)
						LEFT OUTER JOIN DEPTOS_NO d							ON      (d.DEPTO_NO_ID = e.DEPTO_NO_ID)
						LEFT OUTER JOIN PUESTOS_NO p							ON      (p.PUESTO_NO_ID = e.PUESTO_NO_ID)
						INNER JOIN FRECUENCIAS_PAGO f							ON      (f.FREPAG_ID = e.FREPAG_ID)
						INNER JOIN NOMINAS n									ON      (n.NOMINA_ID = pn.NOMINA_ID)
						INNER JOIN PAGOS_NOMINA_DET  pd						ON      (pn.PAGO_NOMINA_ID = pd.PAGO_NOMINA_ID)
						INNER JOIN CONCEPTOS_NO c								ON		(c.CONCEPTO_NO_ID = pd.CONCEPTO_NO_ID)
						LEFT JOIN REG_PATRONALES REG							ON      (REG.REG_PATRONAL_ID=e.REG_PATRONAL_ID)
					WHERE '+ REPLACE(@where, '''', '''''') + ''')'

			DELETE FROM @EMPRESA 
			SET NOCOUNT ON;
			INSERT INTO @EMPRESA 
			EXEC (@OPENQUERY+@consulta)
		
		SET @LinkedServer =  CONVERT(VARCHAR,(SELECT nombre FROM [Nominas].[dbo].empresas where id =ISNULL(CONVERT(INT,@id_empresa),1)))
		SET @OPENQUERY = 'SELECT * FROM OPENQUERY('+ @LinkedServer + ','''
		SET @where	  ='  c.CLAVE =''204''
		and n.FECHA between '''+@FechaInicio+''' and '''+@FechaFin  +'''  group by NOMBRECONCEPTO ORDER BY NOMBRECONCEPTO'

		SET @columna='''Subem entregado no corresponde'' AS NOMBRECONCEPTO'

		SET @consulta = N'SELECT	
							'+ REPLACE(@columna, '''', '''''') + '
							,SUM(pd.IMPORTE)	
				FROM PAGOS_NOMINA pn
						INNER JOIN EMPLEADOS e								ON		(e.EMPLEADO_ID =pn.EMPLEADO_ID)
						LEFT OUTER JOIN DEPTOS_NO d							ON      (d.DEPTO_NO_ID = e.DEPTO_NO_ID)
						LEFT OUTER JOIN PUESTOS_NO p							ON      (p.PUESTO_NO_ID = e.PUESTO_NO_ID)
						INNER JOIN FRECUENCIAS_PAGO f							ON      (f.FREPAG_ID = e.FREPAG_ID)
						INNER JOIN NOMINAS n									ON      (n.NOMINA_ID = pn.NOMINA_ID)
						INNER JOIN PAGOS_NOMINA_DET  pd						ON      (pn.PAGO_NOMINA_ID = pd.PAGO_NOMINA_ID)
						INNER JOIN CONCEPTOS_NO c								ON		(c.CONCEPTO_NO_ID = pd.CONCEPTO_NO_ID)
						LEFT JOIN REG_PATRONALES REG							ON      (REG.REG_PATRONAL_ID=e.REG_PATRONAL_ID)
					WHERE '+ REPLACE(@where, '''', '''''') + ''')'

			--DELETE FROM @EMPRESA 
			SET NOCOUNT ON;
			INSERT INTO @EMPRESA 
			EXEC (@OPENQUERY+@consulta)
		



		
		SET @id_empresa = @id_empresa + 1

		INSERT INTO @RETENCIONES
		SELECT NOMBRECONCEPTO,SUM(IMPORTE) FROM @EMPRESA GROUP BY NOMBRECONCEPTO
			
	end
end

		delete FROM [Nominas].[dbo].[reporteRetenciones]  WHERE FechaInicio = @FechaInicio and FechaFin = @FechaFin
		SET NOCOUNT ON;
		INSERT INTO @RETENCIONES_TOTAL
		select NOMBRECONCEPTO AS PROVEEDOR, sum(IMPORTE) importe,@FechaInicio,@FechaFin from @RETENCIONES GROUP BY NOMBRECONCEPTO ORDER BY NOMBRECONCEPTO

		INSERT INTO [Nominas].[dbo].[reporteRetenciones]
		select NOMBRECONCEPTO AS PROVEEDOR, CONVERT(VARCHAR, CONVERT(VARCHAR, CAST(IMPORTE  AS MONEY), 1)) importe,@FechaInicio,@FechaFin from @RETENCIONES_TOTAL  

		SET NOCOUNT ON;
		INSERT INTO @RETENCIONES_TOTAL
		select 'TOTAL',(SELECT sum(importe) FROM @RETENCIONES_TOTAL),@FechaInicio,@FechaFin

		INSERT INTO [Nominas].[dbo].[reporteRetenciones]
		select NOMBRECONCEPTO AS PROVEEDOR, CONVERT(VARCHAR, CONVERT(VARCHAR, CAST(IMPORTE  AS MONEY), 1)) importe,@FechaInicio,@FechaFin from @RETENCIONES_TOTAL  WHERE NOMBRECONCEPTO='TOTAL'
		--SELECT * FROM [Nominas].[dbo].[reporteRetenciones]  WHERE FechaInicio = @FechaInicio and FechaFin = @FechaFin order by importe





END
