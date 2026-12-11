<?php

declare(strict_types=1);

namespace App\Telemedicina;

use RuntimeException;

/**
 * Los logotipos de un cliente, vistos desde el panel de MOSI.
 *
 * Aqui no se guarda ninguna imagen. Los archivos viven en medical-life, en
 * system/uploads/subrogados_logos/<id_cliente>/, y se manejan por su API
 * (APIRest/Usuario_mosi). Esta clase es solo el intermediario: el navegador del
 * tecnico no puede llamar a esa API directamente porque la clave no tiene nada
 * que hacer en el navegador.
 *
 * Lo unico que esta base de datos guarda es CUAL de esos archivos usa cada
 * cabina en su pantalla de inicio, y eso es un nombre de archivo en
 * telemedicina_mosi.logo_inicio_archivo. La imagen sigue siendo de medical-life.
 */
final class LogosCliente
{
    /** Mas que esto y no es la red: es que la API esta caida. */
    private const TIMEOUT_SEGUNDOS = 12;

    private const MAX_BYTES_RESPUESTA = 2 * 1024 * 1024;

    /** Lo que acepta el POST de subida de medical-life. */
    public const MAX_BYTES_SUBIDA = 2 * 1024 * 1024;

    /**
     * Base de la API, sin barra final. Se configura en .env porque cambia entre
     * produccion y desarrollo, y porque la clave no debe estar en el repositorio.
     */
    public static function base(): string
    {
        $base = trim((string) ($_ENV['MEDICALLIFE_API_BASE'] ?? ''));
        if ($base === '') {
            throw new RuntimeException('Falta MEDICALLIFE_API_BASE en la configuracion.');
        }
        return rtrim($base, '/');
    }

    private static function clave(): string
    {
        $clave = trim((string) ($_ENV['MEDICALLIFE_API_KEY'] ?? ''));
        if ($clave === '') {
            throw new RuntimeException('Falta MEDICALLIFE_API_KEY en la configuracion.');
        }
        return $clave;
    }

    private static function nombreCabecera(): string
    {
        $nombre = trim((string) ($_ENV['MEDICALLIFE_API_KEY_HEADER'] ?? 'X-Api-Key'));
        return $nombre === '' ? 'X-Api-Key' : $nombre;
    }

    /**
     * El id de cliente que trae la ficha de la MOSI es texto libre en esta base
     * (id_cliente_externo), pero del otro lado es un entero. Se valida aqui en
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
     * acaba viajando a un borrado. La API tiene su propia defensa, pero que
     * dependa de una sola no es una defensa.
     */
    public static function archivoValido(mixed $v): ?string
    {
        if (!is_string($v)) return null;
        $nombre = basename(str_replace('\\', '/', trim($v)));
        if ($nombre === '' || $nombre === '.' || $nombre === '..') return null;
        if (strlen($nombre) > 260) return null;
        // Controles fuera: un salto de linea en un nombre de archivo solo puede
        // venir de alguien probando cosas.
        $nombre = preg_replace('/[\x00-\x1f\x7f]/u', '', $nombre) ?? '';
        return $nombre === '' ? null : $nombre;
    }

    /**
     * Si telemedicina_mosi ya tiene la columna del logo de inicio.
     *
     * Existe porque el despliegue es manual y por archivos sueltos: se puede
     * subir este codigo antes que Schema.php, o subirlo todo y que nadie haya
     * entrado aun al panel para que corra la migracion. Consultar una columna
     * que todavia no esta tumba la pantalla entera con un SQLSTATE en la cara,
     * y eso ya paso una vez. Preguntar primero cuesta una consulta trivial.
     */
    public static function columnaInicioDisponible(\PDO $pdo): bool
    {
        $r = $pdo->query(
            "SELECT CASE WHEN COL_LENGTH('vendingm.telemedicina_mosi', 'logo_inicio_archivo') IS NULL THEN 0 ELSE 1 END"
        );
        return $r !== false && (bool) $r->fetchColumn();
    }

    /**
     * @return array{codigo:int, cuerpo:array<string,mixed>}
     */
    private static function llamar(string $metodo, string $ruta, array $campos = [], ?array $archivo = null): array
    {
        $url = self::base() . $ruta;
        $ch = curl_init();
        if ($ch === false) {
            throw new RuntimeException('No se pudo iniciar la llamada a medical-life.');
        }

        $opciones = [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => self::TIMEOUT_SEGUNDOS,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => [
                self::nombreCabecera() . ': ' . self::clave(),
                'Accept: application/json',
            ],
        ];

        if ($metodo === 'POST') {
            $opciones[CURLOPT_POST] = true;
            if ($archivo !== null) {
                $campos['archivo'] = new \CURLFile($archivo['ruta'], $archivo['tipo'], $archivo['nombre']);
                $opciones[CURLOPT_POSTFIELDS] = $campos;
            } else {
                // http_build_query y no un array: con array suelto cURL manda
                // multipart aunque no haya archivo, y la API lee $_POST igual,
                // pero el form-urlencoded es lo que espera cualquier proxy.
                $opciones[CURLOPT_POSTFIELDS] = http_build_query($campos);
            }
        }

        curl_setopt_array($ch, $opciones);
        $cuerpo = curl_exec($ch);
        $codigo = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($cuerpo === false) {
            throw new RuntimeException('No se pudo hablar con medical-life: ' . ($error !== '' ? $error : 'sin detalle'));
        }
        if (strlen((string) $cuerpo) > self::MAX_BYTES_RESPUESTA) {
            throw new RuntimeException('medical-life devolvio una respuesta desproporcionada.');
        }

        $json = json_decode((string) $cuerpo, true);
        if (!is_array($json)) {
            // La API vieja contesta texto plano cuando algo revienta de verdad.
            throw new RuntimeException('medical-life no devolvio JSON (HTTP ' . $codigo . ').');
        }

        return ['codigo' => $codigo, 'cuerpo' => $json];
    }

    /**
     * Todos los archivos que el cliente tiene cargados, con su preview y con
     * donde se usa cada uno.
     *
     * @return list<array<string,mixed>>
     */
    public static function listar(int $idCliente): array
    {
        $r = self::llamar('GET', '/usuariosWeb/logosClienteArchivos?id_cliente=' . $idCliente);
        if (($r['cuerpo']['success'] ?? false) !== true) {
            throw new RuntimeException((string) ($r['cuerpo']['mensaje'] ?? 'medical-life rechazo la consulta.'));
        }
        $archivos = $r['cuerpo']['archivos'] ?? [];
        if (!is_array($archivos)) return [];

        $limpios = [];
        foreach ($archivos as $a) {
            if (!is_array($a)) continue;
            $nombre = self::archivoValido($a['archivo'] ?? null);
            if ($nombre === null) continue;
            $limpios[] = [
                'archivo' => $nombre,
                'url' => self::urlValida($a['url'] ?? null),
                'tipo' => self::textoCorto($a['tipo'] ?? null, 10),
                'bytes' => self::entero($a['bytes'] ?? null),
                'modificado' => self::textoCorto($a['modificado'] ?? null, 40),
                'usos' => self::usos($a['usos'] ?? null),
            ];
        }
        return $limpios;
    }

    /**
     * Borra un archivo. Devuelve las ranuras del PDF que quedaron vacias, para
     * que el panel pueda decirlo en lugar de que alguien lo descubra semanas
     * despues en un informe sin encabezado.
     *
     * @return list<string>
     */
    public static function eliminar(int $idCliente, string $archivo): array
    {
        $r = self::llamar('POST', '/usuariosWeb/logosClienteEliminar', [
            'id_cliente' => (string) $idCliente,
            'archivo' => $archivo,
        ]);
        if (($r['cuerpo']['success'] ?? false) !== true) {
            throw new RuntimeException((string) ($r['cuerpo']['mensaje'] ?? 'No se pudo eliminar el logotipo.'));
        }
        return self::usos($r['cuerpo']['ranuras_limpiadas'] ?? null);
    }

    /**
     * Sube un archivo a una de las tres ranuras del cliente.
     *
     * No hay subida "suelta": el POST de medical-life siempre guarda en una
     * ranura. Subir a 'izquierdo' deja el archivo en la carpeta Y lo pone como
     * logo izquierdo del PDF, que es el comportamiento que ya tenia la cabina.
     */
    public static function subir(int $idCliente, string $slot, string $rutaTemporal, string $nombre, string $tipoMime): void
    {
        $r = self::llamar('POST', '/usuariosWeb/logosCliente', [
            'id_cliente' => (string) $idCliente,
            'slot' => $slot,
        ], [
            'ruta' => $rutaTemporal,
            'nombre' => $nombre,
            'tipo' => $tipoMime,
        ]);
        if (($r['cuerpo']['success'] ?? false) !== true) {
            throw new RuntimeException((string) ($r['cuerpo']['mensaje'] ?? 'medical-life rechazo el archivo.'));
        }
    }

    /** @return list<string> */
    private static function usos(mixed $v): array
    {
        if (!is_array($v)) return [];
        $out = [];
        foreach ($v as $u) {
            $t = self::textoCorto($u, 60);
            if ($t !== null) $out[] = $t;
        }
        return $out;
    }

    private static function urlValida(mixed $v): ?string
    {
        if (!is_string($v)) return null;
        $u = trim($v);
        // Solo http(s): un 'javascript:' aqui acabaria en el src de una <img>
        // del panel.
        if (!preg_match('#^https?://#i', $u)) return null;
        return strlen($u) > 600 ? null : $u;
    }

    private static function textoCorto(mixed $v, int $max): ?string
    {
        if (!is_string($v) && !is_int($v) && !is_float($v)) return null;
        $s = preg_replace('/[\x00-\x1f\x7f]/u', '', trim((string) $v)) ?? '';
        if ($s === '') return null;
        return function_exists('mb_substr') ? mb_substr($s, 0, $max) : substr($s, 0, $max);
    }

    private static function entero(mixed $v): ?int
    {
        if (is_bool($v) || filter_var($v, FILTER_VALIDATE_INT) === false) return null;
        return max(0, (int) $v);
    }
}
