<?php

declare(strict_types=1);

namespace App\Telemedicina;

use RuntimeException;

/**
 * Temporada visual de una cabina: el adorno que pinta la MOSI en su pantalla de
 * inicio y de reposo.
 *
 * Es DECLARATIVO y por cabina, igual que [[LogosCliente]] y su logo de inicio, y
 * por el mismo motivo: no es una orden que se consuma una vez, es un estado que
 * la cabina debe reflejar mientras siga puesto. Viaja en el mismo latido
 * (mosi_orden_consultar.php), asi que un cambio llega al parque en unos 30 s sin
 * abrir otro canal.
 *
 * ## Por que en disco y no en la base
 *
 * La primera version guardaba esto en una columna nueva de
 * vendingm.telemedicina_mosi, creada sola con un ALTER TABLE idempotente. No
 * sirve: en este entorno el esquema no se toca. El ALTER fallaba en silencio y
 * la temporada no se guardaba nunca.
 *
 * Asi que vive en storage/temporadas, como ya viven el estado de VideoLoop, las
 * tareas de cabina y las reactivaciones. Esa carpeta tiene su propio web.config
 * que niega TODAS las extensiones, asi que IIS contesta 404.7 a cualquier
 * peticion a lo que hay dentro, subcarpetas incluidas; PHP lo lee y lo escribe
 * contra el disco, sin pasar por el servidor web.
 *
 * ## Un ajuste global y las excepciones
 *
 * No hay un archivo por cabina y ya: hay un global y, encima, las cabinas que
 * se salen de el.
 *
 * Asi "ponselo a todas" es escribir UN archivo y borrar las excepciones, sin
 * tener que enumerar el parque. Y una cabina dada de alta manana hereda la
 * temporada del parque sin que nadie se acuerde de ella, que es justo lo que no
 * pasaria con un archivo por cabina.
 *
 * Una excepcion que coincide con el global se borra en vez de guardarse: si no,
 * el panel diria "mixta" con todas las cabinas iguales.
 *
 * Quien elige la temporada es una persona desde el panel, y se queda puesta
 * hasta que la cambien: no hay rangos de fecha. Esa fue una decision deliberada
 * -- lo que se ve en el panel es lo que hay en la cabina, y nadie descubre en
 * enero que una fecha estaba mal escrita.
 */
final class TemporadaVisual
{
    /** Sin adorno. Es el valor por defecto y el unico que la cabina garantiza. */
    public const NINGUNA = 'ninguna';

    /**
     * Las temporadas que la cabina sabe pintar.
     *
     * Todas son el MISMO motor: cosas que caen de arriba abajo. Cambian la
     * figura, el color, el tamano y la velocidad, no el dibujo. Por eso anadir
     * una temporada es anadir un renglon aqui y su gemelo en la cabina, no
     * escribir otra animacion.
     *
     * La clave viaja en el JSON y queda guardada en disco: no se renombra sin
     * mirar antes que ninguna cabina vieja la siga esperando.
     */
    public const CATALOGO = [
        self::NINGUNA   => ['nombre' => 'Sin adorno',        'pista' => 'La pantalla de inicio, tal cual.'],
        'navidad'       => ['nombre' => 'Navidad',           'pista' => 'Copos de nieve cayendo despacio.'],
        'ano_nuevo'     => ['nombre' => 'Ano nuevo',         'pista' => 'Pirotecnia blanca y dorada.'],
        'dia_muertos'   => ['nombre' => 'Dia de muertos',    'pista' => 'Petalos de cempasuchil.'],
        'patrio'        => ['nombre' => 'Fiestas patrias',    'pista' => 'Confeti verde, blanco y rojo.'],
        'san_valentin'  => ['nombre' => 'San Valentin',      'pista' => 'Pirotecnia rosa y roja.'],
        'primavera'     => ['nombre' => 'Primavera',         'pista' => 'Pirotecnia verde y blanca.'],
        'otono'         => ['nombre' => 'Otono',             'pista' => 'Hojas que cruzan de lado.'],
    ];

    /** Solo lo tocan las pruebas, para no escribir en el almacen de verdad. */
    private static ?string $directorioPruebas = null;

    /**
     * Normaliza lo que llega de fuera. Devuelve null si no es una temporada del
     * catalogo, para que quien llama decida: el endpoint rechaza, y el latido
     * prefiere no mandar nada antes que mandar una clave que la cabina no sabra
     * pintar.
     */
    public static function valida(?string $clave): ?string
    {
        $c = strtolower(trim((string) $clave));
        return isset(self::CATALOGO[$c]) ? $c : null;
    }

    /** Solo para las pruebas. Pasar null devuelve el almacen de verdad. */
    public static function usarDirectorio(?string $ruta): void
    {
        self::$directorioPruebas = $ruta;
    }

    private static function directorio(): string
    {
        if (self::$directorioPruebas !== null) {
            if (!is_dir(self::$directorioPruebas) && !@mkdir(self::$directorioPruebas, 0775, true)) {
                throw new RuntimeException('No se pudo preparar el directorio de pruebas.');
            }
            return self::$directorioPruebas;
        }

        $propio = dirname(__DIR__, 2) . '/storage/temporadas';
        if ((is_dir($propio) || @mkdir($propio, 0775, true)) && is_writable($propio)) {
            return $propio;
        }
        // Mismo respaldo que VideoLoop. Es peor -- un reinicio puede llevarselo y
        // el parque volveria a quedarse sin adorno -- pero deja el panel en pie.
        $temporal = sys_get_temp_dir() . '/mosi_temporadas';
        if ((is_dir($temporal) || @mkdir($temporal, 0775, true)) && is_writable($temporal)) {
            return $temporal;
        }
        throw new RuntimeException('No se pudo preparar el directorio de temporadas.');
    }

    private static function rutaGlobal(): string
    {
        return self::directorio() . '/parque.json';
    }

    /** La ruta se construye desde el id, nunca desde nada que teclee una persona. */
    private static function rutaCabina(int $idMosi): string
    {
        return self::directorio() . '/cabina_' . $idMosi . '.json';
    }

    private static function leer(string $ruta): ?string
    {
        if (!is_file($ruta)) {
            return null;
        }
        $crudo = @file_get_contents($ruta);
        $datos = is_string($crudo) && trim($crudo) !== '' ? json_decode($crudo, true) : null;
        return is_array($datos) ? self::valida($datos['temporada'] ?? null) : null;
    }

    private static function escribir(string $ruta, string $clave): bool
    {
        $json = json_encode(
            ['temporada' => $clave, 'guardado' => date('c')],
            JSON_UNESCAPED_UNICODE
        );
        return $json !== false && @file_put_contents($ruta, $json, LOCK_EX) !== false;
    }

    /** La temporada del parque entero. Lo que hereda una cabina sin excepcion. */
    public static function delParque(): string
    {
        return self::leer(self::rutaGlobal()) ?? self::NINGUNA;
    }

    /** La temporada de ESTA cabina: su excepcion si la tiene, si no la del parque. */
    public static function de(int $idMosi): string
    {
        return self::leer(self::rutaCabina($idMosi)) ?? self::delParque();
    }

    /**
     * Fija la temporada de UNA cabina.
     *
     * Si coincide con la del parque, se borra la excepcion en vez de guardarla:
     * una excepcion que no excede nada haria que el panel dijera "mixta" con
     * todas las cabinas iguales.
     */
    public static function asignar(int $idMosi, ?string $clave): bool
    {
        $c = self::valida($clave);
        if ($c === null) {
            return false;
        }

        $ruta = self::rutaCabina($idMosi);
        if ($c === self::delParque()) {
            if (is_file($ruta) && !@unlink($ruta)) {
                return false;
            }
            return true;
        }
        return self::escribir($ruta, $c);
    }

    /**
     * Pone la misma temporada en TODAS las cabinas.
     *
     * Escribe el global y borra las excepciones: "todas" tiene que significar
     * todas, tambien las que alguien habia apartado antes.
     */
    public static function asignarATodas(?string $clave): bool
    {
        $c = self::valida($clave);
        if ($c === null) {
            return false;
        }
        if (!self::escribir(self::rutaGlobal(), $c)) {
            return false;
        }
        foreach (glob(self::directorio() . '/cabina_*.json') ?: [] as $f) {
            @unlink($f);
        }
        return true;
    }

    /**
     * Lo que hay en el parque, para la ficha del panel.
     *
     * mixta = alguna cabina se sale del global. Como una excepcion igual al
     * global se borra al guardarla, que quede un archivo ya significa que de
     * verdad difiere.
     */
    public static function resumen(): array
    {
        return [
            'clave' => self::delParque(),
            'mixta' => count(glob(self::directorio() . '/cabina_*.json') ?: []) > 0,
        ];
    }
}
