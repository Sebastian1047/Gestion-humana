/* PROPUESTA, NO EJECUTADA. Requiere 001. Ejecutar solo tras aprobación.
   Solo la API autenticada podrá ejecutar este procedimiento. El navegador no
   decide CreadoPor ni valida la existencia del colaborador empresarial.
   La API debe validar identidad/permisos, maestro de colaboradores y las imágenes.
   El rol de aplicación NO debe tener INSERT/UPDATE/DELETE directo en estas tablas.
   Todos los movimientos de un principal se serializan mediante sp_getapplock.
*/
CREATE PROCEDURE dotacion_v2.RegistrarMovimiento
  @Codigo nvarchar(50), @Anio smallint, @Periodo tinyint,
  @SolicitudId uniqueidentifier, @Tipo varchar(8), @Modalidad varchar(8), @Fecha date,
  @Concepto nvarchar(250), @Observaciones nvarchar(500), @Genero char(1), @CambioCarnet bit,
  @FirmaReceptor varbinary(max), @MimeReceptor varchar(10),
  @FirmaEncargado varbinary(max), @MimeEncargado varchar(10),
  @CreadoPor nvarchar(128), @Articulos nvarchar(max)
AS
BEGIN
  SET NOCOUNT ON; SET XACT_ABORT ON;
  IF @Tipo='normal' AND NULLIF(LTRIM(RTRIM(@Concepto)),N'') IS NULL SET @Concepto=N'Entrega normal';
  IF NULLIF(LTRIM(RTRIM(@Codigo)),N'') IS NULL OR @Anio NOT BETWEEN 2020 AND 2100 OR @Anio IS NULL OR
     @Periodo NOT BETWEEN 1 AND 3 OR @Periodo IS NULL OR @SolicitudId IS NULL OR
     @Tipo IS NULL OR @Tipo NOT IN ('normal','adelanto') OR @Modalidad IS NULL OR @Modalidad NOT IN ('parcial','completo') OR
     @Fecha IS NULL OR NULLIF(LTRIM(RTRIM(@CreadoPor)),N'') IS NULL OR
     NULLIF(LTRIM(RTRIM(@Concepto)),N'') IS NULL OR @Genero IS NULL OR @Genero NOT IN ('M','F') OR @CambioCarnet IS NULL
    THROW 51100, 'Datos del movimiento inválidos.', 1;
  DECLARE @FechaProgramada date=DATEFROMPARTS(@Anio-CASE WHEN @Periodo=1 THEN 1 ELSE 0 END,CASE @Periodo WHEN 1 THEN 12 WHEN 2 THEN 4 ELSE 8 END,1);
  IF @Tipo='normal' AND (YEAR(@Fecha)<>YEAR(@FechaProgramada) OR MONTH(@Fecha)<>MONTH(@FechaProgramada) OR @Modalidad<>'completo')
    THROW 51101, 'La entrega normal solo se permite en el mes y anio programados.', 1;
  IF @Tipo='adelanto' AND (@Fecha<DATEADD(month,-3,@FechaProgramada) OR @Fecha>=@FechaProgramada)
    THROW 51102, 'El adelanto solo se permite durante los tres meses anteriores al mes de entrega programado.', 1;
  IF @FirmaReceptor IS NULL OR DATALENGTH(@FirmaReceptor) NOT BETWEEN 1 AND 300000 OR @MimeReceptor IS NULL OR @MimeReceptor NOT IN ('image/png','image/jpeg') OR
     (@Tipo='normal' AND (@FirmaEncargado IS NULL OR DATALENGTH(@FirmaEncargado) NOT BETWEEN 1 AND 300000 OR @MimeEncargado IS NULL OR @MimeEncargado NOT IN ('image/png','image/jpeg'))) OR
     (@Tipo='adelanto' AND (@FirmaEncargado IS NOT NULL OR @MimeEncargado IS NOT NULL))
    THROW 51103, 'Firmas requeridas inválidas.', 1;
  IF ISJSON(@Articulos)<>1 OR @Articulos IS NULL OR LEFT(LTRIM(@Articulos),1)<>'[' OR DATALENGTH(@Articulos)>20000
    THROW 51104, 'Detalle JSON inválido.', 1;
  IF EXISTS(SELECT 1 FROM OPENJSON(@Articulos) j WHERE j.type<>5 OR
    TRY_CONVERT(decimal(18,6),JSON_VALUE(j.value,'$.cantidad')) IS NULL OR
    TRY_CONVERT(decimal(18,6),JSON_VALUE(j.value,'$.prevista')) IS NULL OR
    TRY_CONVERT(decimal(18,6),JSON_VALUE(j.value,'$.cantidad'))<>FLOOR(TRY_CONVERT(decimal(18,6),JSON_VALUE(j.value,'$.cantidad'))) OR
    TRY_CONVERT(decimal(18,6),JSON_VALUE(j.value,'$.prevista'))<>FLOOR(TRY_CONVERT(decimal(18,6),JSON_VALUE(j.value,'$.prevista'))) OR
    LEN(JSON_VALUE(j.value,'$.id'))>32 OR LEN(JSON_VALUE(j.value,'$.talla'))>20 OR LEN(JSON_VALUE(j.value,'$.genero'))<>1)
    THROW 51104, 'Cantidades no enteras o detalle fuera de longitud.', 1;
  DECLARE @Items TABLE (Articulo varchar(32), Cantidad int, Prevista int, Talla nvarchar(20), Genero char(1));
  INSERT @Items SELECT id,cantidad,prevista,talla,genero FROM OPENJSON(@Articulos)
    WITH (id varchar(32), cantidad int, prevista int, talla nvarchar(20), genero char(1));
  IF (SELECT COUNT(*) FROM @Items) NOT BETWEEN 1 AND 10 OR
     EXISTS (SELECT Articulo FROM @Items GROUP BY Articulo HAVING COUNT(*)>1) OR
     EXISTS (SELECT 1 FROM @Items i LEFT JOIN dotacion_v2.Catalogo c ON c.Articulo=i.Articulo WHERE c.Articulo IS NULL OR
       i.Cantidad IS NULL OR i.Cantidad<1 OR i.Prevista IS NULL OR i.Prevista NOT BETWEEN 1 AND 99 OR i.Cantidad>i.Prevista OR
       NULLIF(LTRIM(RTRIM(i.Talla)),N'') IS NULL OR i.Genero IS NULL OR i.Genero NOT IN ('M','F'))
    THROW 51105, 'Prendas, tallas o cantidades inválidas.', 1;
  IF EXISTS(SELECT 1 FROM @Items i JOIN dotacion_v2.Catalogo c ON c.Articulo=i.Articulo WHERE
    (c.Grupo=1 AND i.Talla NOT IN ('XS','S','M','L','XL','XXL','XXXL')) OR
    (c.Grupo=2 AND (TRY_CONVERT(int,i.Talla) IS NULL OR TRY_CONVERT(int,i.Talla) NOT BETWEEN 4 AND 46 OR TRY_CONVERT(int,i.Talla)%2<>0)) OR
    (c.Grupo=3 AND (TRY_CONVERT(int,i.Talla) IS NULL OR TRY_CONVERT(int,i.Talla) NOT BETWEEN 34 AND 45)))
    THROW 51105, 'Talla fuera del catálogo.', 1;
  BEGIN TRY
    BEGIN TRANSACTION;
    DECLARE @lock int, @resource nvarchar(255)=N'dotacion_v2:'+@Codigo+N':'+CONVERT(nvarchar(4),@Anio)+N':'+CONVERT(nvarchar(1),@Periodo);
    EXEC @lock=sys.sp_getapplock @Resource=@resource,@LockMode='Exclusive',@LockOwner='Transaction',@LockTimeout=10000;
    IF @lock<0 THROW 51106, 'No fue posible bloquear el periodo. Reintentar.', 1;
    IF EXISTS (SELECT 1 FROM dotacion_v2.Movimiento WHERE SolicitudId=@SolicitudId)
      THROW 51107, 'Solicitud ya registrada. No se repetirá el movimiento.', 1;
    DECLARE @Principal bigint;
    SELECT @Principal=PrincipalId FROM dotacion_v2.Principal WITH (UPDLOCK,HOLDLOCK)
      WHERE CodigoColaborador=@Codigo AND Anio=@Anio AND Periodo=@Periodo;
    IF @Principal IS NULL
    BEGIN
      INSERT dotacion_v2.Principal(CodigoColaborador,Anio,Periodo,CreadoPor) VALUES (@Codigo,@Anio,@Periodo,@CreadoPor);
      SET @Principal=SCOPE_IDENTITY();
    END;
    IF EXISTS(SELECT 1 FROM dotacion_v2.Movimiento WHERE PrincipalId=@Principal AND (Tipo='normal' OR Modalidad='completo'))
      THROW 51108, 'El periodo está cerrado; entrega duplicada bloqueada.', 1;
    IF EXISTS(SELECT 1 FROM dotacion_v2.Movimiento WHERE PrincipalId=@Principal AND FechaReal>@Fecha)
      THROW 51109, 'Fecha anterior al historial del periodo.', 1;
    IF EXISTS(SELECT c.Grupo FROM @Items i JOIN dotacion_v2.Catalogo c ON c.Articulo=i.Articulo GROUP BY c.Grupo HAVING COUNT(*)>1) OR
       EXISTS(SELECT 1 FROM @Items i JOIN dotacion_v2.Catalogo c ON c.Articulo=i.Articulo JOIN dotacion_v2.PlanPrenda p ON p.PrincipalId=@Principal AND p.Grupo=c.Grupo WHERE p.Articulo<>i.Articulo)
      THROW 51110, 'Solo se admite una opción de cada grupo por periodo.', 1;
    IF EXISTS(SELECT 1 FROM @Items i JOIN dotacion_v2.PlanPrenda p ON p.PrincipalId=@Principal AND p.Articulo=i.Articulo WHERE
      p.Talla<>i.Talla OR p.CantidadPrevista<>i.Prevista OR p.Genero<>i.Genero)
      THROW 51111, 'No se puede cambiar una prenda/talla/cantidad prevista reservada.', 1;
    IF EXISTS(SELECT 1 FROM @Items i LEFT JOIN dotacion_v2.PlanPrenda p ON p.PrincipalId=@Principal AND p.Articulo=i.Articulo WHERE i.Cantidad<>1 OR i.Prevista<>ISNULL(p.CantidadPrevista,1))
      THROW 51116, 'Solo se permite una unidad por prenda y trabajador.', 1;
    INSERT dotacion_v2.PlanPrenda(PrincipalId,Articulo,Grupo,Talla,Genero,CantidadPrevista)
      SELECT @Principal,i.Articulo,c.Grupo,i.Talla,i.Genero,i.Prevista FROM @Items i JOIN dotacion_v2.Catalogo c ON c.Articulo=i.Articulo
      WHERE NOT EXISTS(SELECT 1 FROM dotacion_v2.PlanPrenda p WHERE p.PrincipalId=@Principal AND p.Articulo=i.Articulo);
    DECLARE @Given TABLE(Articulo varchar(32) PRIMARY KEY,Cantidad int);
    INSERT @Given SELECT Articulo,SUM(CONVERT(int,Cantidad)) FROM dotacion_v2.MovimientoDetalle WHERE PrincipalId=@Principal GROUP BY Articulo;
    IF EXISTS(SELECT 1 FROM @Items i LEFT JOIN @Given g ON g.Articulo=i.Articulo WHERE ISNULL(g.Cantidad,0)+i.Cantidad>i.Prevista)
      THROW 51112, 'La cantidad excede el saldo pendiente.', 1;
    IF (@Tipo='normal' OR @Modalidad='completo') AND (SELECT COUNT(DISTINCT Grupo) FROM dotacion_v2.PlanPrenda WHERE PrincipalId=@Principal)<>3
      THROW 51115, 'La entrega normal o el adelanto completo requieren cubrir camisas, ropa inferior u overol y calzado, contando los adelantos anteriores.', 1;
    IF (@Tipo='normal' OR @Modalidad='completo') AND EXISTS(
      SELECT 1 FROM dotacion_v2.PlanPrenda p LEFT JOIN @Items i ON p.Articulo=i.Articulo LEFT JOIN @Given g ON p.Articulo=g.Articulo
      WHERE p.PrincipalId=@Principal AND ISNULL(g.Cantidad,0)+ISNULL(i.Cantidad,0)<>p.CantidadPrevista)
      THROW 51113, 'La entrega formal o adelanto completo debe completar todos los pendientes.', 1;
    IF @Tipo='adelanto' AND @Modalidad='parcial' AND (SELECT COUNT(*) FROM dotacion_v2.PlanPrenda WHERE PrincipalId=@Principal)=3 AND NOT EXISTS(
      SELECT 1 FROM dotacion_v2.PlanPrenda p LEFT JOIN @Items i ON p.Articulo=i.Articulo LEFT JOIN @Given g ON p.Articulo=g.Articulo
      WHERE p.PrincipalId=@Principal AND ISNULL(g.Cantidad,0)+ISNULL(i.Cantidad,0)<p.CantidadPrevista)
      THROW 51114, 'Todos los grupos están cubiertos. Registre el adelanto como completo.', 1;
    INSERT dotacion_v2.Movimiento(PrincipalId,SolicitudId,Tipo,Modalidad,FechaReal,Concepto,Observaciones,Genero,CambioCarnet,FirmaReceptor,MimeReceptor,FirmaEncargado,MimeEncargado,CreadoPor)
      VALUES(@Principal,@SolicitudId,@Tipo,@Modalidad,@Fecha,@Concepto,ISNULL(@Observaciones,N''),@Genero,@CambioCarnet,@FirmaReceptor,@MimeReceptor,@FirmaEncargado,@MimeEncargado,@CreadoPor);
    DECLARE @Movimiento bigint=SCOPE_IDENTITY();
    INSERT dotacion_v2.MovimientoDetalle(MovimientoId,PrincipalId,Articulo,Cantidad) SELECT @Movimiento,@Principal,Articulo,Cantidad FROM @Items;
    COMMIT;
    SELECT @Principal AS PrincipalId,@Movimiento AS MovimientoId;
  END TRY
  BEGIN CATCH
    IF @@TRANCOUNT>0 ROLLBACK;
    THROW;
  END CATCH;
END;
GO
CREATE VIEW dotacion_v2.Saldos AS
  SELECT p.PrincipalId,p.Articulo,p.Talla,p.Genero,p.CantidadPrevista,ISNULL(SUM(CONVERT(int,d.Cantidad)),0) AS CantidadEntregada,
    p.CantidadPrevista-ISNULL(SUM(CONVERT(int,d.Cantidad)),0) AS CantidadPendiente
  FROM dotacion_v2.PlanPrenda p LEFT JOIN dotacion_v2.MovimientoDetalle d ON d.PrincipalId=p.PrincipalId AND d.Articulo=p.Articulo
  GROUP BY p.PrincipalId,p.Articulo,p.Talla,p.Genero,p.CantidadPrevista;
GO
/* Estados a calcular en la API con fecha de consulta explícita:
   sin movimientos: Pendiente;
   normal/completo: Completado (o Adelantado completamente antes del periodo);
   parcial antes del periodo: Adelantado parcialmente;
   parcial dentro/después: Pendiente de completar.
   Los cambios de estado por calendario no requieren UPDATE de históricos.
   Antes de publicar: agregar FK al maestro real y GRANT EXECUTE al rol mínimo.
   No otorgar DML directo: las restricciones de sumatorias requieren el procedimiento.
*/
