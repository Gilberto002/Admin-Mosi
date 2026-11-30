/* =====================================================================
   Folio de devolucion de vending hacia almacen.  2026-11-30

   Requisito de almacen: el folio debe EMPEZAR POR 777. El resto lo
   definio el usuario:

       777-KISC-1126-001
       |   |    |    +-- consecutivo, reinicia cada mes y cada sucursal
       |   |    +------- periodo MMAA (mes y anio a dos digitos)
       |   +------------ st_Prefix de la sucursal, tal cual el catalogo
       +---------------- fijo

   NO se toca el esquema del ERP. `tbl_ReporteTraspasoSucursalSucursal`
   no tiene columna de folio y la comparten otras aplicaciones, asi que
   el folio vive en estas dos tablas de `vendingm` y ademas se escribe
   dentro de `st_Observaciones` del traspaso, que ya existe, para que se
   vea en los reportes del ERP sin ALTER TABLE ninguno.

   La aplicacion crea estas tablas sola la primera vez
   (FolioDevolucion::asegurarTablas, mismo patron que
   SolicitudPedidoGenerador). Este script es para crearlas a proposito,
   antes, si se prefiere no dejar que la app toque el esquema.

   Es idempotente: se puede correr varias veces sin efecto.
   ===================================================================== */

/* Contador por sucursal y periodo.
   La PK compuesta es lo que hace imposible repetir un consecutivo. */
IF OBJECT_ID('vendingm.devoluciones_folio_contador', 'U') IS NULL
BEGIN
    CREATE TABLE vendingm.devoluciones_folio_contador (
        id_sucursal INT      NOT NULL,
        periodo     CHAR(4)  NOT NULL,   -- MMAA
        consecutivo INT      NOT NULL,
        CONSTRAINT PK_devoluciones_folio_contador
            PRIMARY KEY (id_sucursal, periodo)
    );
END
GO

/* Folios emitidos. Permite responder "que se devolvio con el folio
   777-KISC-1126-002" sin leer el texto libre de st_Observaciones. */
IF OBJECT_ID('vendingm.devoluciones_folio', 'U') IS NULL
BEGIN
    CREATE TABLE vendingm.devoluciones_folio (
        id_devolucion_folio BIGINT IDENTITY(1,1) NOT NULL PRIMARY KEY,
        folio               VARCHAR(40) NOT NULL,
        id_sucursal         INT         NOT NULL,
        periodo             CHAR(4)     NOT NULL,
        consecutivo         INT         NOT NULL,
        id_traspaso         BIGINT      NULL,   -- tbl_ReporteTraspasoSucursalSucursal
        id_producto_almacen INT         NULL,
        cantidad            INT         NULL,
        motivo              VARCHAR(60) NULL,
        fecha_registro      DATETIME2   NOT NULL
            CONSTRAINT DF_devoluciones_folio_fecha DEFAULT SYSDATETIME(),
        CONSTRAINT UQ_devoluciones_folio UNIQUE (folio)
    );
END
GO

/* Consulta de apoyo: devoluciones con folio, por sucursal y mes.

SELECT f.folio, f.fecha_registro, f.cantidad, s.st_Nombre AS sucursal,
       t.st_Observaciones
FROM vendingm.devoluciones_folio f
LEFT JOIN cat_SucursalClinica s ON s.id_SucursalClinica = f.id_sucursal
LEFT JOIN tbl_ReporteTraspasoSucursalSucursal t
       ON t.id_ReporteTraspasoSucursalSucursal = f.id_traspaso
WHERE f.periodo = '1126'
ORDER BY f.id_sucursal, f.consecutivo;

*/
