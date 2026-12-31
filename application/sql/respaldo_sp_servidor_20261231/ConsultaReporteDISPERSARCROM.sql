-- =============================================
-- Author:		Edgar Madrigal
-- Create date: 2019-12-11
-- Description:	ConsultaReporteCosto137
-- EXEC ConsultaReporteDISPERSARCROM  '2023/03/20','2023/03/26','14'
-- =============================================
CREATE PROCEDURE [dbo].[ConsultaReporteDISPERSARCROM]
 @FechaInicio			varchar(max)
,@FechaFin				varchar(max)
,@empresa_id			varchar(max)
---LA FECHA DE APLICACION HAY QUE AGREGARLA EN PHP MANUAL
AS
BEGIN
			--DECLARE @FechaInicio     varchar(max)
			--DECLARE @FechaFin     varchar(max)	,@EmpresaID int
			--SET @FechaInicio='2022/01/02'
			--SET	@FechaFin  ='2022/01/02' 
			--SET @EmpresaID=14

			---RIGHT(REPLICATE('0', 7)+ CAST(@Badge AS VARCHAR(7)), 7)   PARA PONER ESPACIOS A LA IZQUIERDA!!!

			DECLARE @EmpresaID INT
			SET @EmpresaID=CONVERT(INT,@empresa_id)

---SET STATISTICS IO, TIME ON

	 DECLARE @consulta varchar(max),@linked varchar(max),@nombreLinked	varchar(max)	



	 --declare @imss_impuesto decimal(18,2)

			SET @nombreLinked = (SELECT nombre FROM [Nominas].[dbo].[empresas] where id=@EmpresaID)

			/*IF @EmpresaID=2 OR @EmpresaID=14 OR @EmpresaID=4 OR @EmpresaID=15 OR @EmpresaID=9			
			BEGIN*/
			DECLARE @EMPRESA_CROM TABLE(NUMERO INT,NOMBRE VARCHAR(MAX),IMPORTE decimal(18,2))
			set     @consulta =
			'SELECT	 e.NUMERO 
					,e.NOMBRE_COMPLETO
					,SUM(pd.IMPORTE)	
					FROM PAGOS_NOMINA pn
					INNER JOIN EMPLEADOS e								ON (e.EMPLEADO_ID =pn.EMPLEADO_ID)
					LEFT OUTER JOIN DEPTOS_NO d							ON (d.DEPTO_NO_ID = e.DEPTO_NO_ID)
					LEFT OUTER JOIN PUESTOS_NO p						ON (p.PUESTO_NO_ID = e.PUESTO_NO_ID)
					INNER JOIN FRECUENCIAS_PAGO f						ON (f.FREPAG_ID = e.FREPAG_ID)
					INNER JOIN NOMINAS n								ON (n.NOMINA_ID = pn.NOMINA_ID)
					INNER JOIN PAGOS_NOMINA_DET  pd						ON (pn.PAGO_NOMINA_ID = pd.PAGO_NOMINA_ID)
					INNER JOIN CONCEPTOS_NO c							ON (c.CONCEPTO_NO_ID = pd.CONCEPTO_NO_ID)
					LEFT JOIN REG_PATRONALES REG						ON (REG.REG_PATRONAL_ID=e.REG_PATRONAL_ID)
				WHERE n.FECHA between  '''+@FechaInicio+''' and '''+@FechaFin+'''  AND n.tipo_nom=''N''
				 GROUP BY e.NUMERO ,e.NOMBRE_COMPLETO
				'
				set @linked =N'select  * from openquery('+ @nombreLinked+'_CROM,''' + REPLACE(@consulta, '''', '''''') + ''')'

			SET NOCOUNT ON;
			INSERT INTO @EMPRESA_CROM 
			EXEC (@linked)

			/*END*/
			



			--OPTION (OPTIMIZE FOR UNKNOWN)





END
