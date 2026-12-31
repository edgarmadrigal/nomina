-- =============================================
-- Author:		Edgar Madrigal
-- Create date: 2019-12-11
-- Description:	ConsultaReporteRelacionSolicitudes
-- EXEC ConsultaReporteRelacionSolicitudes  '2023/03/13','2023/03/19'
-- =============================================
CREATE PROCEDURE [dbo].[ConsultaReporteRelacionSolicitudes]
@FechaInicio     varchar(max), @FechaFin     varchar(max)
AS
BEGIN
		DECLARE @RETENCIONES TABLE(gpo VARCHAR(MAX),IMPORTE decimal(18,2))
		DECLARE @PERCEPCIONES TABLE(gpo VARCHAR(MAX),IMPORTE decimal(18,2))
		DECLARE @OPENQUERY nvarchar(4000),  @LinkedServer nvarchar(4000)	
			DECLARE @consulta	varchar(max), @where    varchar(max)
			DECLARE @CROM_RETENCIONES TABLE(gpo VARCHAR(MAX),IMPORTE decimal(18,2))
			DECLARE @CROM_PERCEPCIONES TABLE(gpo VARCHAR(MAX),IMPORTE decimal(18,2))
			DECLARE @TOTAL decimal(18, 2)
			DECLARE @TOTAL_CROM decimal(18, 2)
			DECLARE @RelacionSolicitudes TABLE 
			(
				[razonSocial] [varchar](max) NULL,
				[code] [varchar](50) NULL,	
				[total]  decimal(18, 2),
				[descripcion] [varchar](max) NULL,
				[fechaInicio] [varchar](max) NULL,
				[fechaFin] [varchar](max) NULL
			) 


DECLARE @id_empresa INT
SET @id_empresa = 1

WHILE (@id_empresa <16)
BEGIN
		if @id_empresa=5 or @id_empresa=11 or @id_empresa=13 
		begin
			SET @id_empresa = @id_empresa + 1
		end
		else 
		begin
		--print @id_empresa
		
				/*INICIO RETENCIONES*/
			SET @LinkedServer =  CONVERT(VARCHAR,(SELECT nombre FROM [Nominas].[dbo].empresas where id =ISNULL(CONVERT(INT,@id_empresa),1)))
						SET @OPENQUERY = 'SELECT  * FROM OPENQUERY('+ @LinkedServer + ','''
						SET @where	  =' NATURALEZA=''R'' and n.tipo_nom=''N'' and n.FECHA between '''+@FechaInicio+''' and '''+@FechaFin  +''''
						SET @consulta = N'SELECT (SELECT OTRO_REG2 FROM DATOS_EMPRESA) as gpo,
													pd.IMPORTE	
										FROM PAGOS_NOMINA pn
												INNER JOIN EMPLEADOS e								ON		(e.EMPLEADO_ID =pn.EMPLEADO_ID)
												INNER JOIN NOMINAS n								ON      (n.NOMINA_ID = pn.NOMINA_ID)
												INNER JOIN PAGOS_NOMINA_DET  pd						ON      (pn.PAGO_NOMINA_ID = pd.PAGO_NOMINA_ID)
												INNER JOIN CONCEPTOS_NO c							ON		(c.CONCEPTO_NO_ID = pd.CONCEPTO_NO_ID)
											WHERE '+ REPLACE(@where, '''', '''''') + ''')'
				DELETE FROM @RETENCIONES 
				SET NOCOUNT ON;
				INSERT INTO @RETENCIONES 
				EXEC (@OPENQUERY+@consulta)	
				/*FIN RETENCIONES*/
				/*INICIO PERCEPCIONES*/
				SET @LinkedServer =  CONVERT(VARCHAR,(SELECT nombre FROM [Nominas].[dbo].empresas where id =ISNULL(CONVERT(INT,@id_empresa),1)))
						SET @OPENQUERY = 'SELECT  * FROM OPENQUERY('+ @LinkedServer + ','''
						SET @where	  =' NATURALEZA=''P'' and n.tipo_nom=''N'' and n.FECHA between '''+@FechaInicio+''' and '''+@FechaFin  +''''

						SET @consulta = N'SELECT (SELECT OTRO_REG2 FROM DATOS_EMPRESA) as gpo,
													pd.IMPORTE	
										FROM PAGOS_NOMINA pn
												INNER JOIN EMPLEADOS e								ON		(e.EMPLEADO_ID =pn.EMPLEADO_ID)
												INNER JOIN NOMINAS n								ON      (n.NOMINA_ID = pn.NOMINA_ID)
												INNER JOIN PAGOS_NOMINA_DET  pd						ON      (pn.PAGO_NOMINA_ID = pd.PAGO_NOMINA_ID)
												INNER JOIN CONCEPTOS_NO c							ON		(c.CONCEPTO_NO_ID = pd.CONCEPTO_NO_ID)
											WHERE '+ REPLACE(@where, '''', '''''') + ''')'
				DELETE FROM @PERCEPCIONES 
				SET NOCOUNT ON;
				INSERT INTO @PERCEPCIONES 
				EXEC (@OPENQUERY+@consulta)	
				/*FIN PERCEPCIONES*/
				SET @TOTAL= ISNULL((select sum(IMPORTE) FROM @PERCEPCIONES),0)-ISNULL((select sum(IMPORTE)  FROM @RETENCIONES),0);

				SET NOCOUNT ON;
				INSERT INTO @RelacionSolicitudes
				SELECT 'MANUFACTURAS LAJAT S.R.L.' , CONVERT(VARCHAR,(SELECT code FROM [Nominas].[dbo].empresas where id =ISNULL(CONVERT(INT,@id_empresa),1))) ,@TOTAL  ,'BANCO C/DESPENSA',@FechaInicio,@FechaFin			

				SET @TOTAL=0;
			if @id_empresa=4 or  @id_empresa=14 begin


					/*INICIO RETENCIONES CROM*/
			SET @LinkedServer =  CONVERT(VARCHAR,(SELECT nombre FROM [Nominas].[dbo].empresas where id =ISNULL(CONVERT(INT,@id_empresa),1)))+'_CROM'
						SET @OPENQUERY = 'SELECT  * FROM OPENQUERY('+ @LinkedServer + ','''
						SET @where	  =' NATURALEZA=''R'' and n.tipo_nom=''N'' and n.FECHA between '''+@FechaInicio+''' and '''+@FechaFin  +''''
						SET @consulta = N'SELECT (SELECT OTRO_REG2 FROM DATOS_EMPRESA) as gpo,
													pd.IMPORTE	
										FROM PAGOS_NOMINA pn
												INNER JOIN EMPLEADOS e								ON		(e.EMPLEADO_ID =pn.EMPLEADO_ID)
												INNER JOIN NOMINAS n								ON      (n.NOMINA_ID = pn.NOMINA_ID)
												INNER JOIN PAGOS_NOMINA_DET  pd						ON      (pn.PAGO_NOMINA_ID = pd.PAGO_NOMINA_ID)
												INNER JOIN CONCEPTOS_NO c							ON		(c.CONCEPTO_NO_ID = pd.CONCEPTO_NO_ID)
											WHERE '+ REPLACE(@where, '''', '''''') + ''')'
				DELETE FROM @CROM_RETENCIONES 
				SET NOCOUNT ON;
				INSERT INTO @CROM_RETENCIONES 
				EXEC (@OPENQUERY+@consulta)	
				/*FIN RETENCIONES CROM*/
				/*INICIO PERCEPCIONES CROM*/
				SET @LinkedServer =  CONVERT(VARCHAR,(SELECT nombre FROM [Nominas].[dbo].empresas where id =ISNULL(CONVERT(INT,@id_empresa),1)))+'_CROM'
						SET @OPENQUERY = 'SELECT  * FROM OPENQUERY('+ @LinkedServer + ','''
						SET @where	  ='NATURALEZA=''P'' and n.tipo_nom=''N'' and n.FECHA between '''+@FechaInicio+''' and '''+@FechaFin  +''''

						SET @consulta = N'SELECT (SELECT OTRO_REG2 FROM DATOS_EMPRESA) as gpo,
													pd.IMPORTE	
										FROM PAGOS_NOMINA pn
												INNER JOIN EMPLEADOS e								ON		(e.EMPLEADO_ID =pn.EMPLEADO_ID)
												INNER JOIN NOMINAS n								ON      (n.NOMINA_ID = pn.NOMINA_ID)
												INNER JOIN PAGOS_NOMINA_DET  pd						ON      (pn.PAGO_NOMINA_ID = pd.PAGO_NOMINA_ID)
												INNER JOIN CONCEPTOS_NO c							ON		(c.CONCEPTO_NO_ID = pd.CONCEPTO_NO_ID)
											WHERE '+ REPLACE(@where, '''', '''''') + ''')'
				DELETE FROM @CROM_PERCEPCIONES 
				SET NOCOUNT ON;
				INSERT INTO @CROM_PERCEPCIONES
				EXEC (@OPENQUERY+@consulta)	

				/*FIN PERCEPCIONES CROM*/		
				SET @TOTAL_CROM= ISNULL((select sum(IMPORTE) FROM @CROM_PERCEPCIONES),0)-ISNULL((select sum(IMPORTE)  FROM @CROM_RETENCIONES),0);

				SET NOCOUNT ON;
				INSERT INTO @RelacionSolicitudes
				SELECT 'SIND. DE O. TRAB. AL SERVICIO' ,CONVERT(VARCHAR,(SELECT code FROM [Nominas].[dbo].empresas where id =ISNULL(CONVERT(INT,@id_empresa),1))), @TOTAL_CROM  ,'PREV.SOC/BANCO',@FechaInicio,@FechaFin
					
				SET @TOTAL_CROM=0;	
			end

		SET @id_empresa = @id_empresa + 1
	END
	
	
end

		delete  FROM [Nominas].[dbo].[relacionSolicitudes] WHERE FechaInicio = @FechaInicio and FechaFin = @FechaFin 
		SET NOCOUNT ON;
		INSERT INTO [Nominas].[dbo].[relacionSolicitudes]
		SELECT  razonSocial,code, CONVERT(VARCHAR, CONVERT(VARCHAR, CAST(total  AS MONEY), 1)),descripcion,fechaInicio,fechaFin FROM @RelacionSolicitudes order by CODE

		SET NOCOUNT ON;
		INSERT INTO @RelacionSolicitudes
		select 'TOTAL' ,'',(SELECT sum(total) as total FROM @RelacionSolicitudes  WHERE FechaInicio = @FechaInicio and FechaFin = @FechaFin),'',@FechaInicio,@FechaFin 

		
		SET NOCOUNT ON;
		INSERT INTO [Nominas].[dbo].[relacionSolicitudes]
		SELECT razonSocial,code, CONVERT(VARCHAR, CONVERT(VARCHAR, CAST(total  AS MONEY), 1)),descripcion,fechaInicio,fechaFin FROM @RelacionSolicitudes WHERE razonSocial='TOTAL'

		--SELECT * FROM [Nominas].[dbo].[relacionSolicitudes]  WHERE FechaInicio = @FechaInicio and FechaFin = @FechaFin 

	
	
	---suma de todo falta
END
