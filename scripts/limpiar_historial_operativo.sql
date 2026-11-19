/*
  LIMPIA TODO EL HISTORIAL DE SURTIDO Y RECETAS.

  Elimina lo que alimenta:
    - Avance por receta
    - Movimientos y errores
    - Recetas pendientes, en proceso, parciales, fallidas y entregadas
    - Estadisticas de entregas y dispensaciones

  NO modifica maquinas, productos, carriles, lotes ni cantidades de stock.

  Para ejecutar, cambia @confirmar a 1.
*/
SET NOCOUNT ON;
SET XACT_ABORT ON;

DECLARE @confirmar BIT = 0;

DECLARE @recetas BIGINT = (SELECT COUNT_BIG(*) FROM vendingm.recetas);
DECLARE @detalles BIGINT = (SELECT COUNT_BIG(*) FROM vendingm.detalle_receta);
DECLARE @movimientos BIGINT = (SELECT COUNT_BIG(*) FROM vendingm.movimientos_salida);
DECLARE @stockCarrilesAntes BIGINT = (SELECT ISNULL(SUM(CAST(cantidad_actual AS BIGINT)), 0) FROM vendingm.carriles);
DECLARE @stockLotesAntes BIGINT = (SELECT ISNULL(SUM(CAST(cantidad_actual AS BIGINT)), 0) FROM vendingm.lotes);

SELECT
    @recetas AS recetas_a_eliminar,
    @detalles AS medicamentos_de_receta_a_eliminar,
    @movimientos AS movimientos_a_eliminar,
    @stockCarrilesAntes AS stock_carriles_no_se_modifica,
    @stockLotesAntes AS stock_lotes_no_se_modifica;

IF @confirmar <> 1
BEGIN
    PRINT 'Vista previa solamente. Cambia @confirmar = 1 para ejecutar la limpieza.';
    RETURN;
END;

BEGIN TRANSACTION;

DELETE FROM vendingm.movimientos_salida;

IF OBJECT_ID('vendingm.api_errores_surtido', 'U') IS NOT NULL
    DELETE FROM vendingm.api_errores_surtido;

IF OBJECT_ID('vendingm.api_eventos_android', 'U') IS NOT NULL
    DELETE FROM vendingm.api_eventos_android
    WHERE tipo IN ('receta_iniciar', 'receta_finalizar', 'error_surtido', 'dispensacion');

DELETE FROM vendingm.detalle_receta;
DELETE FROM vendingm.recetas;

DECLARE @stockCarrilesDespues BIGINT = (SELECT ISNULL(SUM(CAST(cantidad_actual AS BIGINT)), 0) FROM vendingm.carriles);
DECLARE @stockLotesDespues BIGINT = (SELECT ISNULL(SUM(CAST(cantidad_actual AS BIGINT)), 0) FROM vendingm.lotes);

IF @stockCarrilesAntes <> @stockCarrilesDespues OR @stockLotesAntes <> @stockLotesDespues
BEGIN
    ROLLBACK TRANSACTION;
    THROW 51000, 'La verificacion de inventario fallo. La limpieza fue revertida.', 1;
END;

COMMIT TRANSACTION;

SELECT
    (SELECT COUNT_BIG(*) FROM vendingm.recetas) AS recetas_restantes,
    (SELECT COUNT_BIG(*) FROM vendingm.detalle_receta) AS detalles_restantes,
    (SELECT COUNT_BIG(*) FROM vendingm.movimientos_salida) AS movimientos_restantes,
    @stockCarrilesDespues AS stock_carriles_conservado,
    @stockLotesDespues AS stock_lotes_conservado;

PRINT 'Limpieza completada. El inventario no fue modificado.';
