-- =============================================
-- Author:		Edgar Madrigal
-- Create date: 2019-12-11
-- Description:	ConsultaReporteCosto
-- EXEC ConsultaReporteCosto  '2023-03-13','2023-03-19'
-- =============================================
CREATE PROCEDURE [dbo].[ConsultaReporteCosto_CUADRADO]
@FechaInicio     varchar(max), @FechaFin     varchar(max)
AS
BEGIN		 
--declare @FechaInicio     varchar(max), @FechaFin     varchar(max)
--			set @FechaInicio='2023-03-13';
--			set @FechaFin='2023-03-19';			
			

/*mms*/
		/* 5 ,11,13 ,>=16 tampoco */
			
		DECLARE @OPENQUERY nvarchar(4000),  @LinkedServer nvarchar(4000)			
		DECLARE @nombreDep VARCHAR(MAX)
		DECLARE @CENTRO_COSTO TABLE(CENTRO_COSTO VARCHAR(MAX),DEPARTAMENTO VARCHAR(MAX), PLANILLA VARCHAR(MAX)
							,PERCEP VARCHAR(MAX), HOREXT VARCHAR(MAX),GRATIF VARCHAR(MAX),INCENT VARCHAR(MAX)
							,PPYADE VARCHAR(MAX),CROM VARCHAR(MAX),TOTPER VARCHAR(MAX),SUBEMP   VARCHAR(MAX)
							,ISPT VARCHAR(MAX),IMSS VARCHAR(MAX),CAJAAHO VARCHAR(MAX),INFONAVIT VARCHAR(MAX)
							,PREAHO VARCHAR(MAX),PREEMP VARCHAR(MAX),INTERGAS VARCHAR(MAX),OTRASRET VARCHAR(MAX)
							,TOTAL VARCHAR(MAX))
			DECLARE @consulta	varchar(max), @where    varchar(max)
			DECLARE @planillaTotal VARCHAR(MAX)
			DECLARE @TOTPER		DECIMAL(18,2)
			DECLARE @SUBEMP		DECIMAL(18,2)
			DECLARE @ISPT		DECIMAL(18,2)
			DECLARE @IMSS		DECIMAL(18,2)
			DECLARE @PERCEP		DECIMAL(18,2)
			DECLARE @HOREXT		DECIMAL(18,2)
			DECLARE @GRATIF		DECIMAL(18,2)
			DECLARE @INCENT		DECIMAL(18,2)
			DECLARE @PPYADE		DECIMAL(18,2)
			DECLARE @CAJAAHO	DECIMAL(18,2)
			DECLARE @INFONAVIT	DECIMAL(18,2)
			DECLARE @PREAHO		DECIMAL(18,2)
			DECLARE @PREEMP		DECIMAL(18,2)
			DECLARE @INTERGAS	DECIMAL(18,2)
			DECLARE @OTRASRET	DECIMAL(18,2)
			DECLARE @CROM		DECIMAL(18,2)
			
DECLARE @TABLA_NOMINA TABLE(gpo VARCHAR(MAX),empresa VARCHAR(MAX),IMPORTE decimal(18,2),IMPORTE_GRAVABLE decimal(18,2),IMPORTE_EXENTO decimal(18,2),TOTAL decimal(18,2 ),NOMBRECONCEPTO VARCHAR(MAX),CLAVE VARCHAR(MAX),tipo VARCHAR(MAX))

DECLARE @TABLA_CROM TABLE(gpo VARCHAR(MAX),departamento VARCHAR(MAX),id_depto int,IMPORTE decimal(18,2))

DECLARE @PLANILLA   TABLE(PLANILLA VARCHAR(MAX),DEPARTAMENTO VARCHAR(MAX))		

DECLARE @departamentos TABLE(id_depto int,departamento VARCHAR(MAX))

SET NOCOUNT ON;
INSERT INTO @departamentos VALUES(1,'ADMINISTRACIONMMS')
SET NOCOUNT ON;
INSERT INTO @departamentos VALUES(2,'COMPRAS')
SET NOCOUNT ON;
INSERT INTO @departamentos VALUES(3,'TR')
DECLARE @mms_departamentos INT
SET @mms_departamentos = 1

DECLARE @id_empresa INT
SET @id_empresa = 1

WHILE (@id_empresa <16)
BEGIN
	if @id_empresa=5 or @id_empresa=11 or @id_empresa=13 
	begin
		SET @id_empresa = @id_empresa + 1
	end
else begin

			if @id_empresa=2 
			begin
					if @mms_departamentos<4
						begin

						SET @nombreDep=(SELECT departamento from @departamentos where id_depto=@mms_departamentos)
						/*INICIO CROM DEL  DEPARTAMENTO*/
						SET @LinkedServer =  CONVERT(VARCHAR,(SELECT nombre FROM [Nominas].[dbo].empresas where id =ISNULL(CONVERT(INT,@id_empresa),1)))+'_CROM'
						SET @OPENQUERY = 'SELECT * FROM OPENQUERY('+ @LinkedServer + ','''
						SET @where	  =' d.nombre='''+@nombreDep+'''  AND n.tipo_nom=''N'' and  n.FECHA between '''+@FechaInicio+''' and '''+@FechaFin  +''''

						SET @consulta = N'SELECT	
						
										(SELECT OTRO_REG2 FROM DATOS_EMPRESA) as gpo,
										d.nombre as depto,
										d.DEPTO_NO_ID as id_depto,
										pd.IMPORTE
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
							
						DELETE FROM @TABLA_CROM
						SET NOCOUNT ON;
						INSERT INTO @TABLA_CROM 
						EXEC (@OPENQUERY+@consulta)

						/*FIN CROM DEL  DEPARTAMENTO*/

						
						/*INICIO PLANILLA*/
						SET @LinkedServer =  CONVERT(VARCHAR,(SELECT nombre FROM [Nominas].[dbo].empresas where id =ISNULL(CONVERT(INT,@id_empresa),1)))
						SET @OPENQUERY = 'SELECT * FROM OPENQUERY('+ @LinkedServer + ','''
						SET @where	  =' d.nombre='''+@nombreDep+''' 
													 and n.tipo_nom=''N'' and  n.FECHA between '''+@FechaInicio+''' and '''+@FechaFin  +''''

						SET @consulta = N'SELECT count(e.numero) AS PLANILLA, NULL as depto 
									FROM NOMINAS n 									
								   INNER JOIN PAGOS_NOMINA pn 							ON      (n.NOMINA_ID = pn.NOMINA_ID)
								INNER JOIN EMPLEADOS e									ON		(e.EMPLEADO_ID =pn.EMPLEADO_ID)
								    LEFT OUTER JOIN DEPTOS_NO d                         ON      (d.DEPTO_NO_ID = e.DEPTO_NO_ID)
											WHERE    '+ REPLACE(@where, '''', '''''') + ''')'
						
							DELETE FROM @PLANILLA
							SET NOCOUNT ON;
							INSERT INTO @PLANILLA 
							EXEC (@OPENQUERY+@consulta)		

							set @planillaTotal=(select planilla from  @PLANILLA)
							
						/*FIN PLANILLA*/
						
					end
					set @mms_departamentos=@mms_departamentos+1
			end 
			if @id_empresa=4 or  @id_empresa=14 or  @id_empresa=9 begin

					SET @LinkedServer = CONVERT(VARCHAR,(SELECT nombre FROM [Nominas].[dbo].empresas where id =@id_empresa))+'_CROM'
					SET @OPENQUERY = 'SELECT * FROM OPENQUERY('+ @LinkedServer + ','''
						SET @where	  =' n.tipo_nom=''N'' and  n.FECHA between '''+@FechaInicio+''' and '''+@FechaFin  +''''

						SET @consulta = N'SELECT	
						
										(SELECT OTRO_REG2 FROM DATOS_EMPRESA) as gpo,
										d.nombre as depto,
										d.DEPTO_NO_ID as id_depto,
										pd.IMPORTE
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
						
						delete @TABLA_CROM
						SET NOCOUNT ON;
						INSERT INTO @TABLA_CROM  
						EXEC (@OPENQUERY+@consulta)		
						--
			end

			if  @id_empresa<>2 
			begin

				SET @LinkedServer =  CONVERT(VARCHAR,(SELECT nombre FROM [Nominas].[dbo].empresas where id =ISNULL(CONVERT(INT,@id_empresa),1)))
						SET @OPENQUERY = 'SELECT distinct * FROM OPENQUERY('+ @LinkedServer + ','''
						SET @where	  ='i.fecha <=  (SELECT MAX(inc.FECHA)
                                               FROM INCIDENCIAS inc  
                                               WHERE inc.EMPLEADO_ID = i.EMPLEADO_ID  
                                                     AND inc.FECHA <= '''+@FechaFin  +''') and n.tipo_nom=''N'' and n.FECHA between '''+@FechaInicio+''' and '''+@FechaFin  +''''

						SET @consulta = N'SELECT distinct e.numero AS PLANILLA, NULL as depto 
									FROM NOMINAS n 									
								   INNER JOIN PAGOS_NOMINA pn 							ON      (n.NOMINA_ID = pn.NOMINA_ID)
								INNER JOIN EMPLEADOS e									ON		(e.EMPLEADO_ID =pn.EMPLEADO_ID)
								    LEFT OUTER JOIN DEPTOS_NO d                         ON      (d.DEPTO_NO_ID = e.DEPTO_NO_ID)
									
								  LEFT JOIN INCIDENCIAS i								ON		(i.EMPLEADO_ID =pn.EMPLEADO_ID)
											WHERE    '+ REPLACE(@where, '''', '''''') + ''')'
				DELETE FROM @PLANILLA 
				SET NOCOUNT ON;
				INSERT INTO @PLANILLA 
				EXEC (@OPENQUERY+@consulta)	

				--e.NUMERO as empleado,e.ESTATUS  as Depto

				set @planillaTotal=(select count(*) from  @PLANILLA)

				--select @planillaTotal
	
			end
			if @id_empresa=2
					begin
					SET @LinkedServer = CONVERT(VARCHAR,(SELECT nombre FROM [Nominas].[dbo].empresas where id =@id_empresa))
						
					SET @OPENQUERY = 'SELECT * FROM OPENQUERY('+ @LinkedServer + ','''
					SET @where	  =' n.tipo_nom=''N'' and  n.FECHA between '''+@FechaInicio+''' and '''+@FechaFin  +''' AND d.nombre='''+@nombreDep+''' GROUP BY c.NOMBRE,c.clave,c.NATURALEZA'

					SET @consulta = N'SELECT	
									(SELECT  OTRO_REG2 FROM DATOS_EMPRESA) as gpo
					    ,(SELECT  OTRO_REG2 FROM DATOS_EMPRESA)  as empresa	   
						,CAST(SUM(pd.IMPORTE) AS DECIMAL(18,2))    AS IMPORTE
						,CAST(SUM(pd.IMPORTE_GRAVABLE) AS DECIMAL(18,2))   AS IMPORTE_GRAVABLE
						,CAST(SUM(pd.IMPORTE_EXENTO) AS DECIMAL(18,2))   AS IMPORTE_EXENTO
						,CAST(SUM(pd.IMPORTE_GRAVABLE)+SUM(pd.IMPORTE_EXENTO) AS DECIMAL(18,2))    AS TOTAL 
						,c.NOMBRE AS NOMBRECONCEPTO
						,c.clave	as CLAVE		
						,c.NATURALEZA	as tipo	
						FROM NOMINAS n
								  INNER JOIN PAGOS_NOMINA pn 									ON      (n.NOMINA_ID = pn.NOMINA_ID)
								INNER JOIN EMPLEADOS e								ON		(e.EMPLEADO_ID =pn.EMPLEADO_ID)
								  LEFT OUTER JOIN DEPTOS_NO d							ON      (d.DEPTO_NO_ID = e.DEPTO_NO_ID)
								  LEFT OUTER JOIN PUESTOS_NO p							ON      (p.PUESTO_NO_ID = e.PUESTO_NO_ID)
								  INNER JOIN FRECUENCIAS_PAGO f							ON      (f.FREPAG_ID = e.FREPAG_ID)
								  INNER JOIN PAGOS_NOMINA_DET  pd						ON      (pn.PAGO_NOMINA_ID = pd.PAGO_NOMINA_ID)
								  INNER JOIN CONCEPTOS_NO c								ON		(c.CONCEPTO_NO_ID = pd.CONCEPTO_NO_ID)
								  LEFT JOIN REG_PATRONALES REG							ON      (REG.REG_PATRONAL_ID=e.REG_PATRONAL_ID)
							WHERE   '+ REPLACE(@where, '''', '''''') + ''')'
			
					
					delete @TABLA_NOMINA
					SET NOCOUNT ON;
					INSERT INTO @TABLA_NOMINA
					EXEC (@OPENQUERY+@consulta)	
					


				end
				else
					begin
					SET @LinkedServer = CONVERT(VARCHAR,(SELECT nombre FROM [Nominas].[dbo].[empresas]  where id =@id_empresa))
					SET @OPENQUERY = 'SELECT * FROM OPENQUERY('+ @LinkedServer + ','''
					SET @where	  =' n.tipo_nom=''N'' and  n.FECHA between '''+@FechaInicio+''' and '''+@FechaFin  +''' GROUP BY c.NOMBRE,c.clave,c.NATURALEZA'

					SET @consulta = N'SELECT	
									(SELECT  OTRO_REG2 FROM DATOS_EMPRESA) as gpo
					    ,(SELECT  OTRO_REG2 FROM DATOS_EMPRESA)  as empresa	   
						,CAST(SUM(pd.IMPORTE) AS DECIMAL(18,2))    AS IMPORTE
						,CAST(SUM(pd.IMPORTE_GRAVABLE) AS DECIMAL(18,2))   AS IMPORTE_GRAVABLE
						,CAST(SUM(pd.IMPORTE_EXENTO) AS DECIMAL(18,2))   AS IMPORTE_EXENTO
						,CAST(SUM(pd.IMPORTE_GRAVABLE)+SUM(pd.IMPORTE_EXENTO) AS DECIMAL(18,2))    AS TOTAL 
						,c.NOMBRE AS NOMBRECONCEPTO
						,c.clave	as CLAVE		
						,c.NATURALEZA	as tipo	
						FROM NOMINAS n
								  INNER JOIN PAGOS_NOMINA pn 									ON      (n.NOMINA_ID = pn.NOMINA_ID)
								INNER JOIN EMPLEADOS e								ON		(e.EMPLEADO_ID =pn.EMPLEADO_ID)
								  LEFT OUTER JOIN DEPTOS_NO d							ON      (d.DEPTO_NO_ID = e.DEPTO_NO_ID)
								  LEFT OUTER JOIN PUESTOS_NO p							ON      (p.PUESTO_NO_ID = e.PUESTO_NO_ID)
								  INNER JOIN FRECUENCIAS_PAGO f							ON      (f.FREPAG_ID = e.FREPAG_ID)
								  INNER JOIN PAGOS_NOMINA_DET  pd						ON      (pn.PAGO_NOMINA_ID = pd.PAGO_NOMINA_ID)
								  INNER JOIN CONCEPTOS_NO c								ON		(c.CONCEPTO_NO_ID = pd.CONCEPTO_NO_ID)
								  LEFT JOIN REG_PATRONALES REG							ON      (REG.REG_PATRONAL_ID=e.REG_PATRONAL_ID)
							WHERE   '+ REPLACE(@where, '''', '''''') + ''')'
					
					delete @TABLA_NOMINA
					SET NOCOUNT ON;
					INSERT INTO @TABLA_NOMINA
					EXEC (@OPENQUERY+@consulta)	
				end

			

			SET @SUBEMP=ISNULL(((-1)* (SELECT 
			SUM(IMPORTE) 
			FROM @TABLA_NOMINA as cu 
			WHERE 
			cu.NOMBRECONCEPTO 
			in('Subsidio para el empleo (efectivamente entregado al trabajador)'))) ,0)

			SET @ISPT=ISNULL((SELECT 
			SUM(IMPORTE) 
			FROM @TABLA_NOMINA as cu 
			WHERE 
				cu.NOMBRECONCEPTO in('ISR')),0)

			SET @IMSS=ISNULL((SELECT 
			SUM(IMPORTE) 
			FROM @TABLA_NOMINA as cu 
			WHERE 
			cu.NOMBRECONCEPTO in('Seguro social')),0)

			SET @PERCEP=ISNULL((SELECT 
				SUM(TOTAL) 
				FROM @TABLA_NOMINA as cu 
				WHERE cu.NOMBRECONCEPTO like '%PRIMA%' OR  
				cu.NOMBRECONCEPTO in('Séptimo día proporcional'
										,'Subsidio para el empleo (efectivamente entregado al trabajador)'
										,'Sueldo normal'
										,'Vacaciones'
										,'VACACIONES PAGADAS'
										,'DIA FESTIVO'
										,'PREMIO POR DESEMPEÑO'
										,'Prima Dominical'
										,'Horas especiales'
										,'BONO')   
			),0)

			SET @HOREXT= ISNULL((SELECT 
				SUM(IMPORTE) 
				FROM @TABLA_NOMINA as cu 
				WHERE 
				cu.NOMBRECONCEPTO in('Horas Extras')),0)

			SET @GRATIF=ISNULL((SELECT 
				SUM(IMPORTE) 
				FROM @TABLA_NOMINA as cu 
				WHERE 
					cu.NOMBRECONCEPTO like '%GRATIF%'),0)
			
			SET @INCENT=ISNULL((SELECT 
				SUM(IMPORTE) 
				FROM @TABLA_NOMINA as cu 
				WHERE 
					cu.NOMBRECONCEPTO like '%INCENT%'),0)
			
			SET @PPYADE=ISNULL((SELECT 
				SUM(IMPORTE) 
				FROM @TABLA_NOMINA as cu 
				WHERE  
				cu.NOMBRECONCEPTO in('AYUDA DE TRANSPORTE'
										,'DESPENSA'			
										,'DESPENSA P'									
										,'DESPENSA PRODUCCION'
										,'PREMIO ASIST PRODUCCION'
										,'PREMIO POR ASISTENCIA'
										,'PREMIO ASIST'
										,'PREMIO POR PUNTUALIDAD'
										,'PREMIO POR PUNTUALIAD'
										,'PREMIO PUNT'
										,'PREMIO PUNT PRODUCCION')),0)
			
			SET @CAJAAHO=ISNULL((SELECT 
			SUM(IMPORTE) 
			FROM @TABLA_NOMINA as cu 
			WHERE 
				cu.NOMBRECONCEPTO like '%CAJA%'),0)

			SET @INFONAVIT=	ISNULL((SELECT 
			SUM(IMPORTE) 
			FROM @TABLA_NOMINA as cu 
			WHERE 
				cu.NOMBRECONCEPTO in('CREDITO INFONAVIT %')),0)

			SET @PREAHO=ISNULL((SELECT 
			SUM(IMPORTE) 
			FROM @TABLA_NOMINA as cu 
			WHERE 
				cu.NOMBRECONCEPTO like '%PREAHO%'),0)

			SET @PREEMP=ISNULL((SELECT 
			SUM(IMPORTE) 
			FROM @TABLA_NOMINA as cu 
			WHERE 
				cu.NOMBRECONCEPTO like '%PREEMP%'),0)

			SET @INTERGAS=ISNULL((SELECT 
			SUM(IMPORTE) 
			FROM @TABLA_NOMINA as cu 
			WHERE 
				cu.NOMBRECONCEPTO in('INTERGAS')),0)
			
			SET @OTRASRET=ISNULL((SELECT 
			SUM(IMPORTE) 
			FROM @TABLA_NOMINA as cu 
			WHERE 
			cu.tipo='R' 
			AND cu.NOMBRECONCEPTO NOT in('CREDITO INFONAVIT %','Seguro social','ISR')),0)
			
			SET @CROM=isnull((SELECT SUM(IMPORTE) FROM @TABLA_CROM),0)

			SET @TOTPER=ISNULL((@CROM+ @PPYADE+@INCENT+@GRATIF+@HOREXT+@PERCEP),0)

			SET NOCOUNT ON;
			INSERT INTO @CENTRO_COSTO
			select distinct
			gpo AS CENTRO_COSTO
			,ISNULL(@nombreDep,'') AS DEPARTAMENTO
			,@planillaTotal AS PLANILLA
			,ISNULL(@PERCEP,0)  AS PERCEP
			,@HOREXT  AS HOREXT
			,@GRATIF  AS GRATIF
			,@INCENT  AS INCENT
			,@PPYADE  AS PPYADE
			,@CROM AS CROM
			,@TOTPER  AS TOTPER
			,@SUBEMP  AS SUBEMP
			,@ISPT	  AS ISPT
			,@IMSS	  AS IMSS
			,@CAJAAHO AS CAJAAHO
			,@INFONAVIT AS INFONAVIT		 
			,@PREAHO AS PREAHO		 
			,@PREEMP  AS PREEMP
		 	,@INTERGAS  AS INTERGAS
			,@OTRASRET  AS OTRASRET
			,(@TOTPER+((-1)*@SUBEMP))-(@OTRASRET+@INTERGAS+@PREEMP+@PREAHO+@INFONAVIT+@CAJAAHO+@IMSS+@ISPT) AS TOTAL
			FROM @TABLA_NOMINA
			
			DELETE FROM @TABLA_NOMINA 
			DELETE FROM @TABLA_CROM
			SET @nombreDep=''
			if @id_empresa=2 and @mms_departamentos<4
			begin
				SET @id_empresa = @id_empresa - 1
			end
SET @id_empresa = @id_empresa + 1
end


END



delete from  [Nominas].[dbo].[reporteCostos] --where FechaInicio=@FechaInicio and FechaFin=@FechaFin
SET NOCOUNT ON;
INSERT INTO [Nominas].[dbo].[reporteCostos]
		SELECT 
			  RTRIM(CENTRO_COSTO)
			, DEPARTAMENTO
			, PLANILLA		
			, CONVERT(VARCHAR, CONVERT(VARCHAR, CAST(PERCEP  AS MONEY), 1))
			, CONVERT(VARCHAR, CONVERT(VARCHAR, CAST(HOREXT  AS MONEY), 1))
			, CONVERT(VARCHAR, CONVERT(VARCHAR, CAST(GRATIF  AS MONEY), 1))
			, CONVERT(VARCHAR, CONVERT(VARCHAR, CAST(INCENT  AS MONEY), 1))
			, CONVERT(VARCHAR, CONVERT(VARCHAR, CAST(PPYADE		AS MONEY), 1))
			, CONVERT(VARCHAR, CONVERT(VARCHAR, CAST(CROM		AS MONEY), 1))
			, CONVERT(VARCHAR, CONVERT(VARCHAR, CAST(TOTPER		AS MONEY), 1))
			, CONVERT(VARCHAR, CONVERT(VARCHAR, CAST(SUBEMP		AS MONEY), 1))
			, CONVERT(VARCHAR, CONVERT(VARCHAR, CAST(ISPT		AS MONEY), 1))
			, CONVERT(VARCHAR, CONVERT(VARCHAR, CAST(IMSS		AS MONEY), 1))
			, CONVERT(VARCHAR, CONVERT(VARCHAR, CAST(CAJAAHO	AS MONEY), 1))
			, CONVERT(VARCHAR, CONVERT(VARCHAR, CAST(INFONAVIT	AS MONEY), 1))
			, CONVERT(VARCHAR, CONVERT(VARCHAR, CAST(PREAHO		AS MONEY), 1))
			, CONVERT(VARCHAR, CONVERT(VARCHAR, CAST(PREEMP		AS MONEY), 1))
		 	, CONVERT(VARCHAR, CONVERT(VARCHAR, CAST(INTERGAS	AS MONEY), 1))
			, CONVERT(VARCHAR, CONVERT(VARCHAR, CAST(OTRASRET	AS MONEY), 1))
			, CONVERT(VARCHAR, CONVERT(VARCHAR, CAST(TOTAL		AS MONEY), 1))
			,@FechaInicio
			, @FechaFin
		FROM @CENTRO_COSTO

		 
select  
			  CENTRO_COSTO
			, DEPARTAMENTO
			, PLANILLA		
			, PERCEP		
			, HOREXT		
			, GRATIF		
			, INCENT		
			, PPYADE		
			, CROM			
			, TOTPER		
			, SUBEMP		
			, ISPT			
			, IMSS			
			, CAJAAHO		
			, INFONAVIT		
			, PREAHO		
			, PREEMP		
		 	, INTERGAS		
			, OTRASRET		
			, TOTAL	 from  [Nominas].[dbo].[reporteCostos] 
			where FechaInicio=@FechaInicio and FechaFin=@FechaFin
			order by CENTRO_COSTO





END
