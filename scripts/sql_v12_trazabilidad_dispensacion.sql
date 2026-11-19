/* Trazabilidad receta -> medicamento -> movimiento fisico.
   Seguro para instalaciones existentes: no altera cantidades de stock. */
SET XACT_ABORT ON;
BEGIN TRANSACTION;

IF COL_LENGTH('vendingm.movimientos_salida', 'id_receta') IS NULL
    ALTER TABLE vendingm.movimientos_salida ADD id_receta INT NULL;

IF COL_LENGTH('vendingm.movimientos_salida', 'id_detalle_receta') IS NULL
    ALTER TABLE vendingm.movimientos_salida ADD id_detalle_receta INT NULL;

UPDATE ms
   SET id_receta = r.id_receta,
       id_detalle_receta = dr.id_detalle_receta
FROM vendingm.movimientos_salida ms
INNER JOIN vendingm.recetas r
  ON ms.observaciones LIKE 'Receta ' + COALESCE(r.codigo_receta, CONVERT(varchar(36), r.folio)) + '%'
INNER JOIN vendingm.carriles ca ON ca.id_carril = ms.id_carril
INNER JOIN vendingm.detalle_receta dr
  ON dr.id_receta = r.id_receta
 AND COALESCE(dr.id_maquina, r.id_maquina) = ms.id_maquina
 AND dr.numero_carril = ca.numero_carril
 AND dr.id_producto = ms.id_producto
WHERE ms.id_receta IS NULL;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id = OBJECT_ID('vendingm.movimientos_salida') AND name = 'IX_movimientos_salida_receta')
    CREATE INDEX IX_movimientos_salida_receta
        ON vendingm.movimientos_salida (id_receta, id_detalle_receta, fecha_movimiento DESC)
        INCLUDE (id_maquina, id_producto, cantidad, id_tipo_movimiento);

COMMIT TRANSACTION;
