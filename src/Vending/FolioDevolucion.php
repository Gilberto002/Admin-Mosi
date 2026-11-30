<?php

declare(strict_types=1);

namespace App\Vending;

use PDO;

/**
 * Folio de devolucion de vending hacia almacen.
 *
 * Requisito de almacen (2026-11-30): el folio debe EMPEZAR POR 777. Lo demas
 * lo definio el usuario en esta misma sesion:
 *
 *     777-KISC-1126-001
 *     |   |    |    +-- consecutivo, reinicia cada mes y cada sucursal
 *     |   |    +------- periodo MMAA (mes y anio a dos digitos)
 *     |   +------------ prefijo de la sucursal, tal cual esta en el catalogo
 *     +---------------- fijo, lo que pidio almacen
 *
 * Sobre el prefijo: la primera idea fue derivarlo del nombre ("MOsi" +
 * "COroneo" = MOCOR). Se descarto con datos: `cat_SucursalClinica` YA tiene
 * una columna `st_Prefix` que almacen ya ve en los folios de pedido
 * (PedidoCedisService usa prefijo + id a 7 digitos), y ahi MOSI Coroneo es
 * **KISC**, no COR. Los demas tampoco salen del nombre: Tepeapulco = KTEP,
 * Atizapan = KISA, Merida = MYUC, Sanborns = MOSISAN. Derivar letras del
 * nombre habria creado un segundo esquema de nombres en conflicto con el que
 * almacen ya usa, y dos sucursales con nombre parecido ("MOSI Bienestar ...")
 * habrian producido el mismo codigo.
 *
 * Sobre el consecutivo: sin el, `777-KISC-1126` se repetiria en cada
 * devolucion del mismo MOSI dentro del mismo mes. Se lleva en una tabla
 * contador propia, en el esquema `vendingm` de la aplicacion, y se incrementa
 * con un UPDATE ... OUTPUT, que es atomico bajo el lock de fila: dos
 * devoluciones simultaneas no pueden obtener el mismo numero.
 *
 * No se toca el esquema del ERP. `tbl_ReporteTraspasoSucursalSucursal` no
 * tiene columna de folio y es una tabla compartida con otras aplicaciones, asi
 * que el folio se guarda en tablas propias de `vendingm` y ademas se escribe
 * dentro de `st_Observaciones` del traspaso, que ya existe, para que aparezca
 * en los reportes del ERP sin ALTER TABLE ninguno.
 */
final class FolioDevolucion
{
    /** Lo unico que almacen especifico. */
    public const PREFIJO = '777';

    /** Digitos del consecutivo dentro del mes. */
    private const DIGITOS_CONSECUTIVO = 3;

    public static function asegurarTablas(PDO $pdo): void
    {
        static $verificado = false;
        if ($verificado) {
            return;
        }

        // Contador por sucursal y periodo. La PK compuesta es la que hace
        // imposible que se repita un consecutivo.
        $pdo->exec("
            IF OBJECT_ID('vendingm.devoluciones_folio_contador', 'U') IS NULL
            BEGIN
                CREATE TABLE vendingm.devoluciones_folio_contador (
                    id_sucursal INT NOT NULL,
                    periodo CHAR(4) NOT NULL,
                    consecutivo INT NOT NULL,
                    CONSTRAINT PK_devoluciones_folio_contador
                        PRIMARY KEY (id_sucursal, periodo)
                );
            END
        ");

        // Registro de folios emitidos. Es lo que permite responder "que se
        // devolvio con el folio 777-KISC-1126-002" sin tener que leer el
        // texto libre de st_Observaciones.
        $pdo->exec("
            IF OBJECT_ID('vendingm.devoluciones_folio', 'U') IS NULL
            BEGIN
                CREATE TABLE vendingm.devoluciones_folio (
                    id_devolucion_folio BIGINT IDENTITY(1,1) NOT NULL PRIMARY KEY,
                    folio VARCHAR(40) NOT NULL,
                    id_sucursal INT NOT NULL,
                    periodo CHAR(4) NOT NULL,
                    consecutivo INT NOT NULL,
                    id_traspaso BIGINT NULL,
                    id_producto_almacen INT NULL,
                    cantidad INT NULL,
                    motivo VARCHAR(60) NULL,
                    fecha_registro DATETIME2 NOT NULL CONSTRAINT DF_devoluciones_folio_fecha DEFAULT SYSDATETIME(),
                    CONSTRAINT UQ_devoluciones_folio UNIQUE (folio)
                );
            END
        ");

        $verificado = true;
    }

    /**
     * Emite un folio nuevo. $idSucursal es la sucursal REAL (la del MOSI), no
     * la virtual: el folio identifica el punto fisico ante almacen.
     */
    public static function generar(PDO $pdo, int $idSucursal, ?\DateTimeImmutable $momento = null): string
    {
        self::asegurarTablas($pdo);

        $momento ??= new \DateTimeImmutable('now');
        $periodo = $momento->format('my');   // 'm' = mes 2 digitos, 'y' = anio 2 digitos
        $clave = self::claveSucursal($pdo, $idSucursal);
        $consecutivo = self::siguienteConsecutivo($pdo, $idSucursal, $periodo);

        return sprintf(
            '%s-%s-%s-%0' . self::DIGITOS_CONSECUTIVO . 'd',
            self::PREFIJO,
            $clave,
            $periodo,
            $consecutivo
        );
    }

    /**
     * Deja constancia del folio emitido. Se llama despues de que el traspaso
     * existe, para poder guardar su id.
     */
    public static function registrar(
        PDO $pdo,
        string $folio,
        int $idSucursal,
        ?int $idTraspaso,
        ?int $idProductoAlmacen,
        ?int $cantidad,
        string $motivo
    ): void {
        self::asegurarTablas($pdo);

        $partes = explode('-', $folio);
        $periodo = $partes[2] ?? '';
        $consecutivo = isset($partes[3]) ? (int) $partes[3] : 0;

        $stmt = $pdo->prepare(
            'INSERT INTO vendingm.devoluciones_folio
                (folio, id_sucursal, periodo, consecutivo, id_traspaso,
                 id_producto_almacen, cantidad, motivo)
             VALUES (:folio, :sucursal, :periodo, :consecutivo, :traspaso,
                     :producto, :cantidad, :motivo)'
        );
        $stmt->execute([
            'folio' => $folio,
            'sucursal' => $idSucursal,
            'periodo' => $periodo,
            'consecutivo' => $consecutivo,
            'traspaso' => $idTraspaso,
            'producto' => $idProductoAlmacen,
            'cantidad' => $cantidad,
            'motivo' => $motivo,
        ]);
    }

    /**
     * Prefijo de la sucursal, tal cual lo trae el catalogo.
     *
     * 97 de las 5,719 sucursales no tienen `st_Prefix` (medido el
     * 2026-11-30). Para esas se usa 'S' + el id, que es feo pero unico y
     * evita emitir dos folios distintos que se vean iguales. Si una de esas
     * sucursales llega a tener MOSI, lo correcto es capturarle su prefijo en
     * el catalogo, no cambiar esto.
     */
    private static function claveSucursal(PDO $pdo, int $idSucursal): string
    {
        $stmt = $pdo->prepare(
            'SELECT st_Prefix FROM cat_SucursalClinica WHERE id_SucursalClinica = :id'
        );
        $stmt->execute(['id' => $idSucursal]);
        $prefijo = $stmt->fetchColumn();

        $prefijo = $prefijo === false || $prefijo === null ? '' : (string) $prefijo;
        // Mayusculas y solo A-Z 0-9: st_Prefix esta capturado a mano y trae
        // espacios y minusculas. Mismo criterio que PedidoCedisService, que
        // ya fuerza mayusculas por pedido explicito del usuario.
        $prefijo = preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($prefijo))) ?? '';

        return $prefijo !== '' ? $prefijo : 'S' . $idSucursal;
    }

    /**
     * Siguiente numero del mes para esa sucursal.
     *
     * El UPDATE ... OUTPUT es atomico: toma el lock de la fila, incrementa y
     * devuelve el valor ya incrementado en una sola operacion, asi que dos
     * devoluciones a la vez no pueden llevarse el mismo numero. El INSERT
     * inicial puede perder una carrera contra otra sesion; por eso, si choca
     * con la PK, se reintenta el UPDATE en vez de fallar.
     */
    private static function siguienteConsecutivo(PDO $pdo, int $idSucursal, string $periodo): int
    {
        $parametros = ['sucursal' => $idSucursal, 'periodo' => $periodo];

        $sqlUpdate =
            'UPDATE vendingm.devoluciones_folio_contador
             SET consecutivo = consecutivo + 1
             OUTPUT INSERTED.consecutivo
             WHERE id_sucursal = :sucursal AND periodo = :periodo';

        $stmt = $pdo->prepare($sqlUpdate);
        $stmt->execute($parametros);
        $consecutivo = $stmt->fetchColumn();

        if ($consecutivo !== false && $consecutivo !== null) {
            return (int) $consecutivo;
        }

        // Primera devolucion de esa sucursal en ese mes.
        try {
            $ins = $pdo->prepare(
                'INSERT INTO vendingm.devoluciones_folio_contador (id_sucursal, periodo, consecutivo)
                 VALUES (:sucursal, :periodo, 1)'
            );
            $ins->execute($parametros);

            return 1;
        } catch (\PDOException $e) {
            // Otra sesion la creo entre nuestro UPDATE y nuestro INSERT.
            $stmt = $pdo->prepare($sqlUpdate);
            $stmt->execute($parametros);
            $consecutivo = $stmt->fetchColumn();

            if ($consecutivo === false || $consecutivo === null) {
                throw $e;
            }

            return (int) $consecutivo;
        }
    }
}
