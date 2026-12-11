<?php

declare(strict_types=1);

namespace App\Telemedicina;

use PDO;
use RuntimeException;

/**
 * Los logotipos de un cliente, vistos desde el panel de MOSI.
 *
 * Admin-Mosi vive dentro del propio sitio de medical-life
 * (medical-life/php8/Admin-Mosi), asi que la carpeta de logotipos esta a dos
 * niveles de aqui y las imagenes las sirve el mismo dominio. No hace falta
 * ninguna API por HTTP ni ninguna clave: se lee el disco.
 *
 * La tabla logosCliente -- las tres ranuras del PDF -- vive en la base de
 * medical-life, no en vendingm, asi que se llega por LegacyConnection.
 *
 * Reparto de responsabilidades: los ARCHIVOS son de medical-life y aqui solo se
 * manipulan; lo unico que guarda la base de MOSI es cual usa cada cabina en su
 * pantalla de inicio (telemedicina_mosi.logo_inicio_archivo), que es un nombre
 * de archivo y nada mas.
 */
final class LogosCliente
{
    /** Lo mismo que acepta la subida de la app, para no tener dos reglas. */
    public const MAX_BYTES_SUBIDA = 2 * 1024 * 1024;

    private const EXTENSIONES = ['svg', 'png', 'jpg', 'jpeg', 'webp'];

    private const SLOTS = ['izquierdo' => 'logoI', 'derecho' => 'logoD', 'firma' => 'firma'];

    private const SUBCARPETA = 'system/uploads/subrogados_logos';

    /**
     * Raiz del sitio de medical-life.
     *
     * Por defecto se deduce: desde src/Telemedicina/ son dos niveles hasta la
     * raiz de Admin-Mosi y dos mas hasta medical-life. Si algun dia el panel se
     * despliega en otro sitio, MEDICALLIFE_RAIZ lo corrige sin tocar codigo.
     */
    public static function raiz(): string
    {
        $configurada = trim((string) ($_ENV['MEDICALLIFE_RAIZ'] ?? ''));
        $raiz = $configurada !== ''
            ? rtrim(str_replace('\\', '/', $configurada), '/')
            : dirname(__DIR__, 4);

        if (!is_dir($raiz . '/' . self::SUBCARPETA)) {
            throw new RuntimeException(
                'No se encontro la carpeta de logotipos de medical-life. '
                . 'Si el panel no esta dentro del sitio de medical-life, define MEDICALLIFE_RAIZ.'
            );
        }
        return $raiz;
    }

    /**
     * Prefijo para las URL de las imagenes.
     *
     * Vacio por defecto: el panel y medical-life los sirve el mismo dominio, asi
     * que una ruta absoluta desde la raiz basta y sigue funcionando aunque
     * cambie el dominio o se pase a https. Solo hace falta llenarlo si algun dia
     * las imagenes se sirven desde otro host.
     */
    private static function urlBase(): string
    {
        return rtrim(trim((string) ($_ENV['MEDICALLIFE_URL_BASE'] ?? '')), '/');
    }

    /**
     * El id de cliente que trae la ficha de la MOSI es texto libre en esta base
     * (id_cliente_externo), pero la carpeta es un numero. Se valida aqui en
     * lugar de confiar en que lo sea.
     */
    public static function idClienteValido(mixed $v): ?int
    {
        if (is_bool($v) || is_array($v)) return null;
        if (!is_string($v) && !is_int($v) && !is_float($v)) return null;
        $n = filter_var(trim((string) $v), FILTER_VALIDATE_INT);
        return ($n === false || $n <= 0) ? null : $n;
    }

    /**
     * Nombre de archivo tal y como lo devuelve el listado.
     *
     * Se queda con el basename y nada mas: este valor viene del navegador y
     * acaba en un unlink(). Un '../..' aqui borraria archivos del sitio.
     */
    public static function archivoValido(mixed $v): ?string
    {
        if (!is_string($v)) return null;
        $nombre = basename(str_replace('\\', '/', trim($v)));
        if ($nombre === '' || $nombre === '.' || $nombre === '..') return null;
        if (strlen($nombre) > 260) return null;
        $nombre = preg_replace('/[\x00-\x1f\x7f]/u', '', $nombre) ?? '';
        return $nombre === '' ? null : $nombre;
    }

    /** Carpeta de un cliente, sin crearla. */
    public static function carpeta(int $idCliente): string
    {
        return self::raiz() . '/' . self::SUBCARPETA . '/' . $idCliente;
    }

    /**
     * Ruta absoluta de un archivo del cliente, comprobando que de verdad cae
     * dentro de su carpeta. Devuelve null si no existe o si se sale.
     */
    private static function rutaSegura(int $idCliente, string $archivo): ?string
    {
        $carpeta = realpath(self::carpeta($idCliente));
        if ($carpeta === false) return null;

        $ruta = realpath($carpeta . DIRECTORY_SEPARATOR . $archivo);
        if ($ruta === false || !is_file($ruta)) return null;

        // Segundo cinturon, por si un enlace simbolico apuntara fuera: la ruta
        // resuelta tiene que seguir colgando de la carpeta del cliente.
        $prefijo = rtrim($carpeta, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        return str_starts_with($ruta, $prefijo) ? $ruta : null;
    }

    /**
     * Todos los archivos que el cliente tiene cargados, con su URL y con donde
     * se usa cada uno.
     *
     * @return list<array<string,mixed>>
     */
    public static function listar(int $idCliente): array
    {
        $carpeta = self::carpeta($idCliente);
        if (!is_dir($carpeta)) {
            // Un cliente al que nadie le ha subido nada todavia. No es un fallo.
            return [];
        }

        $enUso = self::enUso($idCliente);
        $urlCarpeta = self::urlBase() . '/' . self::SUBCARPETA . '/' . $idCliente;

        $archivos = [];
        foreach (scandir($carpeta) ?: [] as $entrada) {
            if ($entrada === '.' || $entrada === '..') continue;
            $ruta = $carpeta . '/' . $entrada;
            if (!is_file($ruta)) continue;

            $ext = strtolower(pathinfo($entrada, PATHINFO_EXTENSION));
            if (!in_array($ext, self::EXTENSIONES, true)) continue;

            $fecha = @filemtime($ruta);
            $archivos[] = [
                'archivo' => $entrada,
                'url' => $urlCarpeta . '/' . rawurlencode($entrada),
                'tipo' => $ext,
                'bytes' => (int) @filesize($ruta),
                'modificado' => $fecha ? date('c', $fecha) : null,
                'modificado_ts' => $fecha ?: 0,
                'usos' => $enUso[$entrada] ?? [],
            ];
        }

        // El mas reciente primero: es casi siempre el que alguien viene a mirar.
        usort($archivos, static function (array $a, array $b): int {
            return $b['modificado_ts'] <=> $a['modificado_ts']
                ?: strcmp((string) $b['archivo'], (string) $a['archivo']);
        });

        return $archivos;
    }

    /**
     * Que ranura del PDF ocupa cada archivo, para poder avisar antes de borrar.
     *
     * @return array<string, list<string>>
     */
    private static function enUso(int $idCliente): array
    {
        $uso = [];
        $apuntar = static function (?string $valor, string $etiqueta) use (&$uso): void {
            $valor = trim((string) $valor);
            if ($valor === '') return;
            $base = basename(str_replace('\\', '/', $valor));
            if ($base === '') return;
            if (!in_array($etiqueta, $uso[$base] ?? [], true)) {
                $uso[$base][] = $etiqueta;
            }
        };

        $fila = self::filaLogos($idCliente);
        if ($fila !== null) {
            $apuntar($fila['logoI'] ?? null, 'Logo izquierdo del PDF');
            $apuntar($fila['logoD'] ?? null, 'Logo derecho del PDF');
            $apuntar($fila['firma'] ?? null, 'Firma del PDF');
        }

        // El SVG de la carpeta GANA sobre la columna: la API lo prioriza por
        // convencion de nombre. Asi que lo que de verdad sale en el PDF puede
        // no ser lo que dice la tabla, y hay que marcar los dos.
        foreach (['izquierdo' => 'Logo izquierdo del PDF', 'derecho' => 'Logo derecho del PDF'] as $lado => $etiqueta) {
            $svg = self::svgPorLado($idCliente, $lado);
            if ($svg !== null) $apuntar($svg, $etiqueta);
        }

        return $uso;
    }

    /**
     * El SVG que la API elegiria para un lado: prefijo del nombre delimitado
     * por '_', '-' o '.', y gana el de fecha mas reciente.
     *
     * Esto replica _logoSvgPorLado() de usuariosWeb.php a proposito. Si aquella
     * cambia, esta tiene que cambiar igual, o el panel dira que un archivo no
     * se usa cuando si se usa.
     */
    private static function svgPorLado(int $idCliente, string $lado): ?string
    {
        $carpeta = self::carpeta($idCliente);
        if (!is_dir($carpeta)) return null;

        $lado = strtolower($lado);
        $largo = strlen($lado);
        $mejor = null;
        $mejorFecha = -1;

        foreach (scandir($carpeta) ?: [] as $entrada) {
            if ($entrada === '.' || $entrada === '..') continue;
            $nombre = strtolower($entrada);
            if (!str_ends_with($nombre, '.svg')) continue;
            if (!str_starts_with($nombre, $lado)) continue;

            // Delimitado, para que 'derecho' no pegue con 'derechoXY'.
            $siguiente = substr($nombre, $largo, 1);
            if ($siguiente !== '_' && $siguiente !== '-' && $siguiente !== '.') continue;

            $ruta = $carpeta . '/' . $entrada;
            if (!is_file($ruta)) continue;

            $fecha = (int) (@filemtime($ruta) ?: 0);
            if ($fecha > $mejorFecha || ($fecha === $mejorFecha && $mejor !== null && strcmp($entrada, $mejor) > 0)) {
                $mejorFecha = $fecha;
                $mejor = $entrada;
            }
        }
        return $mejor;
    }

    /** @return array<string,mixed>|null */
    private static function filaLogos(int $idCliente): ?array
    {
        try {
            $stmt = LegacyConnection::get()->prepare(
                'SELECT logoI, logoD, firma FROM logosCliente WHERE id_Cliente = :id'
            );
            $stmt->execute(['id' => $idCliente]);
            $fila = $stmt->fetch(PDO::FETCH_ASSOC);
            return is_array($fila) ? $fila : null;
        } catch (\Throwable $e) {
            // Throwable y no PDOException: si la base legada no responde -- mal
            // configurada, caida, o sin la tabla -- la galeria sigue siendo
            // util. Lo unico que se pierde es poder decir en que ranura esta
            // cada archivo, y eso no justifica tumbar el apartado entero.
            // pero la galeria sigue siendo util: se listan sin marcar usos en
            // lugar de tumbar el apartado entero.
            error_log('[LogosCliente] No se pudo leer logosCliente: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Borra un archivo y limpia las ranuras que lo apuntaran.
     *
     * @return list<string> las ranuras que quedaron vacias
     */
    public static function eliminar(int $idCliente, string $archivo): array
    {
        $ruta = self::rutaSegura($idCliente, $archivo);
        if ($ruta === null) {
            // Ya no estaba. Para quien llamo el resultado es el mismo.
            return [];
        }
        if (!@unlink($ruta)) {
            throw new RuntimeException('No se pudo borrar el archivo. Revisa los permisos de la carpeta.');
        }

        $fila = self::filaLogos($idCliente);
        if ($fila === null) return [];

        $limpiadas = [];
        $etiquetas = ['logoI' => 'Logo izquierdo del PDF', 'logoD' => 'Logo derecho del PDF', 'firma' => 'Firma del PDF'];
        foreach ($etiquetas as $col => $etiqueta) {
            $valor = trim((string) ($fila[$col] ?? ''));
            if ($valor === '' || basename(str_replace('\\', '/', $valor)) !== $archivo) continue;
            try {
                // Dejarla apuntando a un archivo que ya no existe produce un PDF
                // roto, que es peor y mas dificil de diagnosticar que uno vacio.
                LegacyConnection::get()
                    ->prepare("UPDATE logosCliente SET {$col} = NULL WHERE id_Cliente = :id")
                    ->execute(['id' => $idCliente]);
                $limpiadas[] = $etiqueta;
            } catch (\Throwable $e) {
                error_log('[LogosCliente] No se pudo limpiar ' . $col . ': ' . $e->getMessage());
            }
        }
        return $limpiadas;
    }

    /**
     * Guarda un archivo nuevo en la carpeta del cliente y lo deja como esa
     * ranura del PDF.
     *
     * Mismo nombre que genera la API -- <slot>_<timestamp>.<ext> -- porque de
     * ese prefijo depende la prioridad del SVG sobre la columna.
     */
    public static function subir(int $idCliente, string $slot, string $rutaTemporal): string
    {
        if (!isset(self::SLOTS[$slot])) {
            throw new RuntimeException('Ranura invalida.');
        }
        $ext = self::extensionReal($rutaTemporal);
        if ($ext === null) {
            throw new RuntimeException('Tipo de archivo no permitido (solo SVG, PNG o JPG).');
        }

        $carpeta = self::carpeta($idCliente);
        if (!is_dir($carpeta) && !@mkdir($carpeta, 0775, true) && !is_dir($carpeta)) {
            throw new RuntimeException('No se pudo crear la carpeta del cliente.');
        }

        $nombre = $slot . '_' . date('YmdHis') . '.' . $ext;
        $destino = $carpeta . '/' . $nombre;
        if (!@move_uploaded_file($rutaTemporal, $destino) && !@rename($rutaTemporal, $destino)) {
            throw new RuntimeException('No se pudo guardar el archivo. Revisa los permisos de la carpeta.');
        }
        @chmod($destino, 0644);

        // La ruta se guarda con el prefijo '../../../../' que usan los uploads
        // antiguos desde bionline/Logos/, para que la API la resuelva igual que
        // todo lo que ya estaba.
        $rutaColumna = '../../../../' . self::SUBCARPETA . '/' . $idCliente . '/' . $nombre;
        self::fijarRanura($idCliente, self::SLOTS[$slot], $rutaColumna);

        return $nombre;
    }

    private static function fijarRanura(int $idCliente, string $columna, string $ruta): void
    {
        try {
            $pdo = LegacyConnection::get();
            $existe = $pdo->prepare('SELECT 1 FROM logosCliente WHERE id_Cliente = :id');
            $existe->execute(['id' => $idCliente]);
            if ($existe->fetchColumn()) {
                $pdo->prepare("UPDATE logosCliente SET {$columna} = :ruta WHERE id_Cliente = :id")
                    ->execute(['ruta' => $ruta, 'id' => $idCliente]);
            } else {
                $pdo->prepare("INSERT INTO logosCliente (id_Cliente, {$columna}) VALUES (:id, :ruta)")
                    ->execute(['id' => $idCliente, 'ruta' => $ruta]);
            }
        } catch (\Throwable $e) {
            // El archivo ya esta en la carpeta y, si es SVG, la API lo
            // encontrara igual por el prefijo del nombre. Que no se haya podido
            // escribir la columna no vuelve inutil la subida.
            error_log('[LogosCliente] No se pudo fijar la ranura ' . $columna . ': ' . $e->getMessage());
        }
    }

    /**
     * Extension real por magic bytes, no por el Content-Type que mande el
     * navegador. Rechaza el SVG que traiga algo ejecutable: esa imagen se va a
     * servir desde nuestro propio dominio.
     */
    public static function extensionReal(string $ruta): ?string
    {
        $fh = @fopen($ruta, 'rb');
        if ($fh === false) return null;
        $cabecera = (string) fread($fh, 512);
        fclose($fh);

        if (str_starts_with($cabecera, "\x89PNG\r\n\x1a\n")) return 'png';
        if (str_starts_with($cabecera, "\xff\xd8\xff")) return 'jpg';
        if (str_starts_with($cabecera, 'RIFF') && str_contains(substr($cabecera, 0, 16), 'WEBP')) return 'webp';

        $muestra = ltrim($cabecera);
        if (stripos($muestra, '<svg') === false && stripos($muestra, '<?xml') !== 0) return null;

        $contenido = strtolower((string) @file_get_contents($ruta));
        foreach (['<script', 'javascript:', '<foreignobject', ' onload=', ' onerror=', ' onclick=', ' onmouseover='] as $prohibido) {
            if (str_contains($contenido, $prohibido)) return null;
        }
        return 'svg';
    }

    /**
     * URL absoluta de un archivo del cliente, para la cabina.
     *
     * El panel se conforma con una ruta desde la raiz del dominio porque el
     * navegador ya esta en el. La cabina no: necesita esquema y host. Si
     * MEDICALLIFE_URL_BASE no esta puesta se deduce del propio servidor, que
     * es el mismo que sirve las imagenes.
     *
     * Devuelve null si el archivo ya no esta en la carpeta: es mejor no
     * mandar nada que mandar a la cabina a descargar un 404.
     */
    public static function urlAbsoluta(int $idCliente, string $archivo): ?string
    {
        if (self::rutaSegura($idCliente, $archivo) === null) return null;

        $base = rtrim(trim((string) ($_ENV['MEDICALLIFE_URL_BASE'] ?? '')), '/');
        if ($base === '') {
            $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
            if ($host === '') return null;
            $https = ($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off';
            $base = ($https ? 'https://' : 'http://') . $host;
        }
        if (!preg_match('#^https?://#i', $base)) return null;

        return $base . '/' . self::SUBCARPETA . '/' . $idCliente . '/' . rawurlencode($archivo);
    }

    /**
     * Si telemedicina_mosi ya tiene la columna del logo de inicio.
     *
     * El despliegue es manual y por archivos sueltos: se puede subir este
     * codigo antes que Schema.php. Consultar una columna que todavia no esta
     * tumba la pantalla entera con un SQLSTATE en la cara, y eso ya paso.
     */
    public static function columnaInicioDisponible(PDO $pdo): bool
    {
        $r = $pdo->query(
            "SELECT CASE WHEN COL_LENGTH('vendingm.telemedicina_mosi', 'logo_inicio_archivo') IS NULL THEN 0 ELSE 1 END"
        );
        return $r !== false && (bool) $r->fetchColumn();
    }
}
