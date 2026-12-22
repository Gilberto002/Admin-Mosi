<?php
// src/Vending/CatalogoVending.php
//
// El catalogo propio de la vending: vendingm.productos. NO es el catalogo
// de almacen (cat_ProductosAlmacenMaster), que es el del ERP de farmacia y
// este panel nunca escribe, solo lee.
//
// Existe porque el cambio de carril puede traer un medicamento que todavia
// no esta en el catalogo. Antes eso reventaba al confirmar, a mitad de la
// transaccion, con un mensaje que pedia darlo de alta en otra pantalla. El
// Excel ya trae todo lo que el alta necesita -- codigo de barras, nombre,
// nombre comercial, clave y sustancia activa --, asi que pedirlo aparte
// era pedir dos veces el mismo dato.
//
// La identidad sigue el mismo criterio que CatalogoUpserter: primero la
// "clave" de Cuadro Basico, que es mas estable que el codigo de barras
// entre presentaciones y proveedores; el codigo de barras solo como
// respaldo. Asi un alta hecha aqui y una carga de planograma no se
// duplican entre si.
declare(strict_types=1);

namespace App\Vending;

use App\Import\AnchoColumnas;
use PDO;

final class CatalogoVending
{
    /**
     * codigo_barras => id_producto, de los productos ACTIVOS.
     *
     * @param list<string> $codigos
     * @return array<string,int>
     */
    public static function porCodigo(PDO $pdo, array $codigos): array
    {
        $limpios = [];
        foreach ($codigos as $c) {
            $c = trim((string) $c);
            if ($c !== '') {
                $limpios[$c] = true;
            }
        }
        if ($limpios === []) {
            return [];
        }

        $mapa = [];
        // En tandas, como upcMapeados(): SQL Server corta en 2100 parametros
        // y un planograma grande pasa de mil codigos distintos.
        foreach (array_chunk(array_keys($limpios), 500) as $tanda) {
            $marcas = implode(',', array_fill(0, count($tanda), '?'));
            $stmt   = $pdo->prepare(
                "SELECT codigo_barras, id_producto FROM vendingm.productos
                  WHERE activo = 1 AND codigo_barras IN ({$marcas})"
            );
            $stmt->execute($tanda);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $p) {
                $mapa[trim((string) $p['codigo_barras'])] = (int) $p['id_producto'];
            }
        }

        return $mapa;
    }

    /**
     * Da de alta un medicamento con lo que trae el Excel y devuelve su id.
     *
     * Si ya existe por clave o por codigo de barras NO inserta: devuelve el
     * que ya estaba. Que este metodo se llame "darDeAlta" y aun asi no
     * duplique es a proposito -- entre la vista previa y la confirmacion
     * alguien mas pudo darlo de alta, y dos productos con el mismo codigo
     * dejarian carriles apuntando a catalogos distintos.
     *
     * @param array{codigo:string,nombre:string,comercial:string,clave:string,sustancia:string} $datos
     */
    public static function darDeAlta(PDO $pdo, array $datos): int
    {
        $codigo = self::recortar($pdo, 'codigo_barras', trim($datos['codigo'] ?? ''), 50);
        $clave  = self::recortar($pdo, 'clave', trim($datos['clave'] ?? ''), 15);

        if ($codigo === '' && $clave === '') {
            throw new \RuntimeException(
                'No se puede dar de alta un medicamento sin codigo de barras ni clave.'
            );
        }

        $yaEsta = self::buscar($pdo, $codigo, $clave);
        if ($yaEsta !== null) {
            return $yaEsta;
        }

        [$nombre, $presentacion] = self::etiquetar($datos, $codigo);

        $ins = $pdo->prepare(
            'INSERT INTO vendingm.productos
             (codigo_barras, clave, nombre, presentacion, id_categoria)
             OUTPUT INSERTED.id_producto
             VALUES (:codigo, :clave, :nombre, :presentacion, :categoria)'
        );
        $ins->execute([
            'codigo'       => $codigo,
            'clave'        => $clave !== '' ? $clave : null,
            'nombre'       => self::recortar($pdo, 'nombre', $nombre, 150),
            'presentacion' => self::recortar($pdo, 'presentacion', $presentacion, 255),
            'categoria'    => self::categoriaSinClasificar($pdo),
        ]);

        return (int) $ins->fetchColumn();
    }

    /**
     * Con que nombre y presentacion entra al catalogo, a partir de lo que
     * trae el Excel. Separado y puro para poder comprobarlo: un alta con el
     * nombre vacio no falla, solo deja un producto que nadie reconoce
     * despues en la pantalla de catalogo.
     *
     * "nombre" es el comercial si viene, como en CatalogoUpserter; el
     * generico se guarda en "presentacion", que es mas ancha. Si no vino
     * ninguno de los dos, el codigo de barras es mejor etiqueta que una
     * celda vacia: deja el producto identificable para corregirlo luego.
     *
     * @param array<string,mixed> $datos
     * @return array{0:string,1:string} nombre, presentacion
     */
    public static function etiquetar(array $datos, string $codigo): array
    {
        $generico  = trim((string) ($datos['nombre'] ?? ''));
        $comercial = trim((string) ($datos['comercial'] ?? ''));
        $sustancia = trim((string) ($datos['sustancia'] ?? ''));

        $nombre = $comercial !== '' ? $comercial : $generico;
        if ($nombre === '') {
            $nombre = $sustancia !== '' ? $sustancia : $codigo;
        }

        // La presentacion es el primer dato que NO sea ya el nombre. Si el
        // generico subio a nombre por falta de comercial, la sustancia
        // todavia aporta algo; repetir el nombre no aporta nada.
        $presentacion = '';
        foreach ([$generico, $sustancia] as $candidato) {
            if ($candidato !== '' && $candidato !== $nombre) {
                $presentacion = $candidato;
                break;
            }
        }

        return [$nombre, $presentacion];
    }

    /**
     * Por clave primero, por codigo de barras despues. Sin filtrar por
     * activo: si el medicamento existe pero esta dado de baja, reactivarlo
     * es una decision de catalogo, no algo que deba pasar solo por subir un
     * Excel -- devolverlo aqui haria que el carril apuntara a un producto
     * inactivo sin que nadie se entere.
     */
    private static function buscar(PDO $pdo, string $codigo, string $clave): ?int
    {
        if ($clave !== '') {
            $stmt = $pdo->prepare(
                'SELECT id_producto FROM vendingm.productos WHERE activo = 1 AND clave = :clave'
            );
            $stmt->execute(['clave' => $clave]);
            $id = $stmt->fetchColumn();
            if ($id !== false) {
                return (int) $id;
            }
        }
        if ($codigo !== '') {
            $stmt = $pdo->prepare(
                'SELECT id_producto FROM vendingm.productos WHERE activo = 1 AND codigo_barras = :codigo'
            );
            $stmt->execute(['codigo' => $codigo]);
            $id = $stmt->fetchColumn();
            if ($id !== false) {
                return (int) $id;
            }
        }

        return null;
    }

    /** La misma categoria que usa la carga de planograma. */
    private static function categoriaSinClasificar(PDO $pdo): int
    {
        $nombre = 'Sin clasificar';

        $stmt = $pdo->prepare(
            'SELECT id_categoria FROM vendingm.categorias_producto WHERE nombre = :nombre'
        );
        $stmt->execute(['nombre' => $nombre]);
        $id = $stmt->fetchColumn();
        if ($id !== false) {
            return (int) $id;
        }

        $ins = $pdo->prepare(
            'INSERT INTO vendingm.categorias_producto
             (nombre, requiere_receta, es_control_especial, activo)
             OUTPUT INSERTED.id_categoria
             VALUES (:nombre, 0, 0, 1)'
        );
        $ins->execute(['nombre' => $nombre]);
        return (int) $ins->fetchColumn();
    }

    /**
     * Al ancho real de la columna, leido en vivo del esquema. Sin esto, una
     * sola fila larga tira la transaccion entera por el XACT_ABORT implicito
     * del driver, y se lleva por delante los cambios de carril que ya se
     * habian aplicado.
     */
    private static function recortar(PDO $pdo, string $columna, string $valor, int $porDefecto): string
    {
        if ($valor === '') {
            return '';
        }
        $anchos = AnchoColumnas::obtener($pdo, 'vendingm', 'productos');
        $max    = $anchos[$columna] ?? $porDefecto;

        return mb_substr($valor, 0, $max, 'UTF-8');
    }
}
