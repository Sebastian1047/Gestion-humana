/* PROPUESTA SQL SERVER 2016+ (compatibility_level >= 130). NO EJECUTADA.
   Revisar en una base de pruebas antes de aprobar. No toca tablas históricas.
   El código de colaborador todavía NO tiene FK al maestro empresarial:
   el esquema y las claves reales no están disponibles en esta copia sin conexiones.
   No ejecutar hasta definir esa FK y el adaptador de autenticación/API real.
*/
SET XACT_ABORT ON;
BEGIN TRY
  BEGIN TRANSACTION;
  IF EXISTS (SELECT 1 FROM sys.schemas WHERE name = N'dotacion_v2')
    THROW 51000, 'El esquema dotacion_v2 ya existe. Revisar antes de continuar.', 1;
  EXEC(N'CREATE SCHEMA dotacion_v2 AUTHORIZATION dbo');

  CREATE TABLE dotacion_v2.Catalogo (
    Articulo varchar(32) NOT NULL PRIMARY KEY,
    Nombre nvarchar(80) NOT NULL,
    Grupo tinyint NOT NULL CHECK (Grupo BETWEEN 1 AND 3),
    CONSTRAINT UQ_DV2_CatalogoGrupo UNIQUE (Articulo, Grupo)
  );
  INSERT dotacion_v2.Catalogo(Articulo,Nombre,Grupo) VALUES
    ('camisa',N'Camibuso',1),('camisa_oxford',N'Camisa Oxford',1),('camisa_polo',N'Camisa Polo',1),
    ('pantalon',N'Pantalón',2),('sudadera',N'Sudadera',2),('jean',N'Jean',2),('overol',N'Overol',2),
    ('zapatos_seguridad',N'Zapatos de seguridad',3),('zapatos',N'Zapatos',3),('botas',N'Botas',3);

  CREATE TABLE dotacion_v2.Principal (
    PrincipalId bigint IDENTITY NOT NULL PRIMARY KEY,
    CodigoColaborador nvarchar(50) NOT NULL,
    Anio smallint NOT NULL CHECK (Anio BETWEEN 2020 AND 2100),
    Periodo tinyint NOT NULL CHECK (Periodo BETWEEN 1 AND 3),
    CreadoPor nvarchar(128) NOT NULL,
    CreadoEn datetime2(3) NOT NULL DEFAULT SYSUTCDATETIME(),
    Version rowversion NOT NULL,
    CONSTRAINT UQ_DV2_Periodo UNIQUE (CodigoColaborador,Anio,Periodo)
  );
  CREATE TABLE dotacion_v2.PlanPrenda (
    PrincipalId bigint NOT NULL,
    Articulo varchar(32) NOT NULL,
    Grupo tinyint NOT NULL,
    Talla nvarchar(20) NOT NULL CHECK (LEN(LTRIM(RTRIM(Talla))) > 0),
    Genero char(1) NOT NULL CHECK (Genero IN ('M','F')),
    CantidadPrevista smallint NOT NULL CHECK (CantidadPrevista BETWEEN 1 AND 99),
    CONSTRAINT PK_DV2_Plan PRIMARY KEY (PrincipalId,Articulo),
    CONSTRAINT UQ_DV2_GrupoPeriodo UNIQUE (PrincipalId,Grupo),
    CONSTRAINT FK_DV2_PlanPrincipal FOREIGN KEY (PrincipalId) REFERENCES dotacion_v2.Principal(PrincipalId),
    CONSTRAINT FK_DV2_PlanCatalogo FOREIGN KEY (Articulo,Grupo) REFERENCES dotacion_v2.Catalogo(Articulo,Grupo)
  );
  CREATE TABLE dotacion_v2.Movimiento (
    MovimientoId bigint IDENTITY NOT NULL PRIMARY KEY,
    PrincipalId bigint NOT NULL,
    SolicitudId uniqueidentifier NOT NULL,
    Tipo varchar(8) NOT NULL CHECK (Tipo IN ('normal','adelanto')),
    Modalidad varchar(8) NOT NULL CHECK (Modalidad IN ('parcial','completo')),
    FechaReal date NOT NULL,
    Concepto nvarchar(250) NOT NULL CHECK (LEN(LTRIM(RTRIM(Concepto))) > 0),
    Observaciones nvarchar(500) NOT NULL DEFAULT N'',
    Genero char(1) NOT NULL CHECK (Genero IN ('M','F')),
    CambioCarnet bit NOT NULL,
    FirmaReceptor varbinary(max) NOT NULL CHECK (DATALENGTH(FirmaReceptor) BETWEEN 1 AND 300000),
    MimeReceptor varchar(10) NOT NULL CHECK (MimeReceptor IN ('image/png','image/jpeg')),
    FirmaEncargado varbinary(max) NULL,
    MimeEncargado varchar(10) NULL,
    CreadoPor nvarchar(128) NOT NULL,
    CreadoEn datetime2(3) NOT NULL DEFAULT SYSUTCDATETIME(),
    CONSTRAINT UQ_DV2_Solicitud UNIQUE (SolicitudId),
    CONSTRAINT UQ_DV2_MovimientoPrincipal UNIQUE (MovimientoId,PrincipalId),
    CONSTRAINT FK_DV2_MovPrincipal FOREIGN KEY (PrincipalId) REFERENCES dotacion_v2.Principal(PrincipalId),
    CONSTRAINT CK_DV2_Firmas CHECK (
      (Tipo='normal' AND Modalidad='completo' AND FirmaEncargado IS NOT NULL AND
       DATALENGTH(FirmaEncargado) BETWEEN 1 AND 300000 AND MimeEncargado IS NOT NULL AND MimeEncargado IN ('image/png','image/jpeg'))
      OR (Tipo='adelanto' AND FirmaEncargado IS NULL AND MimeEncargado IS NULL))
  );
  CREATE UNIQUE INDEX UX_DV2_EntregaFormal ON dotacion_v2.Movimiento(PrincipalId) WHERE Tipo='normal';
  CREATE INDEX IX_DV2_MovHistorial ON dotacion_v2.Movimiento(PrincipalId,FechaReal,MovimientoId);
  CREATE TABLE dotacion_v2.MovimientoDetalle (
    MovimientoId bigint NOT NULL,
    PrincipalId bigint NOT NULL,
    Articulo varchar(32) NOT NULL,
    Cantidad smallint NOT NULL CHECK (Cantidad BETWEEN 1 AND 99),
    CONSTRAINT PK_DV2_MovDetalle PRIMARY KEY (MovimientoId,Articulo),
    CONSTRAINT FK_DV2_DetMovimiento FOREIGN KEY (MovimientoId,PrincipalId) REFERENCES dotacion_v2.Movimiento(MovimientoId,PrincipalId),
    CONSTRAINT FK_DV2_DetPlan FOREIGN KEY (PrincipalId,Articulo) REFERENCES dotacion_v2.PlanPrenda(PrincipalId,Articulo)
  );
  COMMIT;
END TRY
BEGIN CATCH
  IF @@TRANCOUNT > 0 ROLLBACK;
  THROW;
END CATCH;
GO
