-- =============================================
-- Author:		Edgar Madrigal
-- Create date: 2019-12-03
-- Description:	Consulta Salario
-- EXEC ConsultaContrato 53,1,43,104,22,2,2,11,14
-- =============================================
CREATE PROCEDURE [dbo].[ConsultaContrato]
@idSalario				INT=NULL,
@idRepresentante		INT=NULL,
@idHorario				INT=NULL,
@idEmpleado				VARCHAR(MAX),
@idEmpresa				INT=NULL,
@idDescanso				INT=NULL,
@idComida				INT=NULL,
@idNacionalidad			INT=NULL,
@idRazon				INT=NULL
AS
BEGIN


--declare @idSalario				INT
--declare @idRepresentante			INT
--declare @idHorario				INT
--declare @idEmpleado				varchar(max)
--declare @idEmpresa				INT
--declare @idDescanso				INT
--declare @idRazon					INT
--declare @idComida	INT
--DECLARE @idNacionalidad INT


--set @idSalario		 =33
--set @idRepresentante	 =4
--set @idHorario		 =24
--set @idEmpleado		 =501
--set @idEmpresa		 =43
--set @idDescanso		 =2
--set @idRazon			 =6
--SET @idComida=2
--SET @idNacionalidad=20


set nocount on
DECLARE @LinkedServer nvarchar(4000)
SET @LinkedServer = (SELECT nombre FROM [Nominas].[dbo].empresas where id =ISNULL(CONVERT(INT,@idEmpresa),1))
declare  @consulta    varchar(max), @linked    varchar(max)

--select @LinkedServer


set    @consulta =  'SELECT EMPLEADOS_1.NUMERO, 
       EMPLEADOS_1.NOMBRE_COMPLETO, 
       EMPLEADOS_1.NOMBRES, 
       EMPLEADOS_1.DIAS_HRS_JSR, 
       EMPLEADOS_1.FECHA_INGRESO, 	   
       EMPLEADOS_1.CALLE, 
       EMPLEADOS_1.NOMBRE_CALLE, 
       EMPLEADOS_1.NUM_EXTERIOR, 
	   EMPLEADOS_1.RFC, 
       EMPLEADOS_1.CURP, EMPLEADOS_1.REG_IMSS, 
       EMPLEADOS_1.FECHA_NACIMIENTO,
       CIUDADES_1.NOMBRE, 
       ESTADOS_1.NOMBRE NOMBRE_2,
       ESTADOS_1.NOMBRE_ABREV, 
       PUESTOS_NO_1.NOMBRE NOMBRE_3,
       (CASE WHEN (INCIDENCIAS_1.TIPO=''R'') THEN (INCIDENCIAS_1.FECHA) ELSE (EMPLEADOS_1.FECHA_INGRESO) END) FECHAFINAL
	   ,EMPLEADOS_1.ESTADO_CIVIL
	   ,LE.BENEFICIARIO AS BENEFICIARIO
FROM EMPLEADOS EMPLEADOS_1
      LEFT OUTER JOIN CIUDADES CIUDADES_1		ON      (CIUDADES_1.CIUDAD_ID = EMPLEADOS_1.CIUDAD_ID)
      INNER JOIN ESTADOS ESTADOS_1				ON      (ESTADOS_1.ESTADO_ID = CIUDADES_1.ESTADO_ID)
      LEFT OUTER JOIN PUESTOS_NO PUESTOS_NO_1	ON      (PUESTOS_NO_1.PUESTO_NO_ID = EMPLEADOS_1.PUESTO_NO_ID)
     LEFT OUTER JOIN INCIDENCIAS INCIDENCIAS_1	ON      (INCIDENCIAS_1.EMPLEADO_ID = EMPLEADOS_1.EMPLEADO_ID ) 
	 INNER JOIN LIBRES_EMPLEADOS	LE				ON		(LE.EMPLEADO_ID=EMPLEADOS_1.EMPLEADO_ID)
	 WHERE EMPLEADOS_1.NUMERO='''+@idEmpleado+''''
set @linked =N'select * from openquery('+ @LinkedServer + ',''' + REPLACE(@consulta, '''', '''''') + ''')'

 DECLARE @CONTRATO TABLE (NUMERO INT
						,NOMBRE_COMPLETO VARCHAR(MAX)
						,NOMBRES VARCHAR(MAX)
						,DIAS_HRS_JSR DECIMAL(10,2)
						,FECHA_INGRESO DATE
						,CALLE VARCHAR(MAX)
						,NOMBRE_CALLE VARCHAR(MAX)
						,NUM_EXTERIOR VARCHAR(MAX)
						,RFC VARCHAR(MAX)
						,CURP VARCHAR(MAX)
						,REG_IMSS VARCHAR(MAX)
						,FECHA_NACIMIENTO DATE
						,NOMBRE VARCHAR(MAX)
						,NOMBRE_2 VARCHAR(MAX)
						,NOMBRE_ABREV VARCHAR(MAX)
						,NOMBRE_3 VARCHAR(MAX)
						,FECHAFINAL DATE
						,ESTADO_CIVIL VARCHAR(MAX)
						,BENEFICIARIO VARCHAR(MAX))

INSERT INTO @CONTRATO EXEC (@linked)



--select * from @CONTRATO 

SELECT distinct
	UPPER((SELECT  NOMBRE FROM [Nominas].[dbo].[representante] where id=@idRepresentante)) AS REPRESENTANTE
	,CASE WHEN @LinkedServer='NAZARENO1' OR @LinkedServer='NAZARENO2' OR @LinkedServer='NAZARENO3' 
		THEN 'NAZARENO DURANGO A' 
		ELSE  CASE WHEN @LinkedServer='CUENCAME' 
		THEN 'CUENCAME DURANGO A'  
		ELSE  'TORREON COAH. A' END END AS EMPRESA
	,UPPER(NOMBRE_COMPLETO) AS NOMBRE
	,UPPER(CASE WHEN ESTADO_CIVIL='C'then 'Casado/a' ELSE 
	 CASE WHEN ESTADO_CIVIL='S'then 'Soltero/a'		 ELSE
	 CASE WHEN ESTADO_CIVIL='D'then 'Divorciado/a'   ELSE
	 CASE WHEN ESTADO_CIVIL='V'then 'Viudo/a'		 ELSE
	 CASE WHEN ESTADO_CIVIL='U'then 'Unión libre'	 ELSE
	 'INDEFINIDO' END END END END END) AS EDOCIVIL
	 ,UPPER(CASE WHEN LTRIM(RTRIM(NOMBRE_CALLE))=LTRIM(RTRIM(CALLE))
		THEN	CONVERT(VARCHAR(MAX),CALLE+' '+NUM_EXTERIOR+' '+NOMBRE+' '+NOMBRE_ABREV)
		ELSE 
			CONVERT(VARCHAR(MAX),NOMBRE_CALLE+' '+NUM_EXTERIOR+' '+NOMBRE+' '+NOMBRE_ABREV)
		END)
		AS DIRECCION 
	 ,UPPER(REG_IMSS) AS IMSS
	 ,UPPER(RFC) AS RFC
	 ,UPPER(CURP) AS CURP
	 ,UPPER(NOMBRE_3) as PUESTO
	,UPPER((SELECT  direccion FROM [Nominas].[dbo].[razonSocial] WHERE id=@idRazon)) AS DIRECCIONEMPRESA
	,(SELECT  notario FROM [Nominas].[dbo].[razonSocial]         WHERE id=@idRazon) AS NOTARIO
	,UPPER((SELECT   NOMBRE FROM [Nominas].[dbo].[horarioContrato] where id=@idHorario)) AS HORARIOCONTRATO
	,UPPER((SELECT  [salario] FROM [Nominas].[dbo].[salarioPorAnio] where id=@idSalario)) AS SALARIO
	,UPPER((SELECT   [descripcion] FROM [Nominas].[dbo].[salarioPorAnio] where id=@idSalario)) AS DESCRIPCIONSALARIO
	,UPPER((SELECT   NOMBRE FROM [Nominas].[dbo].[descanso] where id=@idDescanso)) AS DESCANSO
	,UPPER((SELECT   comida FROM [Nominas].[dbo].[comida] where id=@idComida)) AS COMIDA
	,UPPER((SELECT   nombre FROM [Nominas].[dbo].nacionalidad where id=@idNacionalidad)) AS NACIONALIDAD
	,floor((cast(convert(varchar(8),getdate(),112) as int)-cast(convert(varchar(8),FECHA_NACIMIENTO,112) as int) ) / 10000)as EDAD
	, FECHAFINAL as FECHAANTIGUEDAD
	, case when FECHAFINAL<(SELECT CONVERT(DATE,'2019-10-10')) THEN (SELECT CONVERT(DATE,'2019-10-10')) ELSE FECHAFINAL END as FECHAIMPRESION
	 --- , case when FECHAFINAL<(SELECT CONVERT(DATE,'2016-09-30')) THEN (SELECT CONVERT(DATE,'2017-02-01')) ELSE FECHAFINAL END as FECHAIMPRESION
	,(SELECT nombre FROM [Nominas].[dbo].[razonSocial]  WHERE id=@idRazon) as RAZONSOCIAL
	,BENEFICIARIO AS BENEFICIARIO
	,FECHA_INGRESO
	FROM @CONTRATO	 
	WHERE NUMERO=@idEmpleado
	ORDER BY FECHAFINAL desc


END
