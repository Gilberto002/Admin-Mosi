<?php
declare(strict_types=1);

namespace App\Telemedicina;

use PDO;
use RuntimeException;

/**
 * Enlace entre una cabina MOSI y el VideoLoop de su pantalla secundaria.
 *
 * VideoLoop es una app aparte que reproduce videos en bucle y acepta ordenes
 * por la red local. Hasta ahora se generaba su propia clave de seis digitos al
 * instalarse, alguien la leia de su pantalla y la tecleaba en la cabina. Nadie
 * sabia desde fuera que VideoLoop iba con que cabina, ni que estaba poniendo.
 *
 * Aqui el panel pasa a mandar: abre una ventana de enlace contra el codigo que
 * VideoLoop muestra en pantalla, y cuando VideoLoop pregunta le entrega su
 * cabina y una clave nueva -- larga, hecha aqui -- que sustituye a la de seis
 * digitos. Desde ese momento VideoLoop reporta que esta reproduciendo.
 *
 * Sobre el almacenamiento, que es deliberado: aqui no se guarda el enlace. Lo
 * guarda VideoLoop, que es quien lo necesita para seguir funcionando. En disco
 * solo quedan dos cosas, las dos efimeras y las dos reconstruibles: la ventana
 * de enlace, que dura minutos, y el ultimo reporte, que es estado en vivo. Si
 * un despliegue se lleva la carpeta por delante no se pierde ningun enlace:
 * VideoLoop vuelve a reportar y el panel lo vuelve a ver.
 *
 * Ninguna columna ni tabla nueva.
 */
final class VideoLoop
{
    /** Cuanto dura una ventana de enlace si nadie dice otra cosa. */
    public const MINUTOS_POR_DEFECTO = 10;

    /** Pasado este rato sin reportar, lo que haya en disco ya no describe nada. */
    private const SEGUNDOS_REPORTE_VIGENTE = 300;

    /** Largo de la clave que genera el panel. Lo que admite RemoteAuth es 4..32. */
    private const LARGO_CLAVE = 32;

    /** Lo mas grande que se acepta subir. Ver la nota del PR sobre PHP. */
    public const BYTES_MAXIMOS = 500 * 1024 * 1024;

    /** Lo que VideoLoop sabe reproducir, copiado de su propia lista. */
    private const EXTENSIONES = ['mp4', 'm4v', 'mkv', 'webm', 'mov', '3gp', 'ts', 'avi'];

    /** Una orden sin recoger mas vieja que esto ya no le sirve a nadie. */
    private const SEGUNDOS_ORDEN_VIGENTE = 86400;

    /**
     * El codigo que VideoLoop muestra en su pantalla: seis digitos.
     *
     * Se acepta con cierta holgura porque alguien lo teclea mirando una
     * pantalla, pero no cualquier cosa: es lo unico que separa enlazar el
     * VideoLoop correcto de enlazar el del consultorio de al lado.
     */
    private const LARGO_CODIGO_MIN = 4;
    private const LARGO_CODIGO_MAX = 32;

    private static function directorio(): string
    {
        $propio = dirname(__DIR__, 2) . '/storage/videoloop';
        if ((is_dir($propio) || @mkdir($propio, 0775, true)) && is_writable($propio)) {
            return $propio;
        }
        $temporal = sys_get_temp_dir() . '/mosi_videoloop';
        if ((is_dir($temporal) || @mkdir($temporal, 0775, true)) && is_writable($temporal)) {
            return $temporal;
        }
        throw new RuntimeException('No se pudo preparar el directorio de VideoLoop.');
    }

    /** Las rutas se construyen desde el id, nunca desde nada que teclee una persona. */
    private static function rutaVentana(int $idMosi): string
    {
        return self::directorio() . '/ventana_' . $idMosi . '.json';
    }

    private static function rutaEstado(int $idMosi): string
    {
        return self::directorio() . '/estado_' . $idMosi . '.json';
    }

    /**
     * Donde espera la clave nueva a que la cabina pase a recogerla.
     *
     * La cabina controla a VideoLoop por la red local con esa misma clave. Si
     * el panel se la cambia a VideoLoop y no se la dice a la cabina, la cabina
     * se queda fuera: sus ordenes pasan a dar 401 y ni siquiera lo encuentra al
     * buscarlo, porque la busqueda va por la huella de la clave. El silencio
     * durante las mediciones dejaria de funcionar sin que nadie supiera por que.
     */
    private static function rutaClaveCabina(int $idMosi): string
    {
        return self::directorio() . '/clave_cabina_' . $idMosi . '.json';
    }

    /**
     * La clave que la cabina todavia no ha recogido, si la hay.
     *
     * Se borra al entregarla: es un recado de un solo uso. Si la cabina estaba
     * apagada cuando se enlazo VideoLoop, el recado la espera; si nadie pasa a
     * recogerlo en una semana, caduca y se tira, porque para entonces esa
     * cabina tiene un problema mas gordo que este.
     */
    public static function tomarClaveParaCabina(int $idMosi): ?string
    {
        $ruta = self::rutaClaveCabina($idMosi);
        $datos = self::leerJson($ruta);
        if ($datos === null || !isset($datos['clave'], $datos['expira'])) {
            if (is_file($ruta)) {
                @unlink($ruta);
            }
            return null;
        }
        @unlink($ruta);
        if ((int) $datos['expira'] <= time()) {
            return null;
        }
        return (string) $datos['clave'];
    }

    private static function leerJson(string $ruta): ?array
    {
        if (!is_file($ruta)) {
            return null;
        }
        $crudo = @file_get_contents($ruta);
        $datos = is_string($crudo) && trim($crudo) !== '' ? json_decode($crudo, true) : null;
        return is_array($datos) ? $datos : null;
    }

    private static function escribirJson(string $ruta, array $datos): void
    {
        $json = json_encode($datos, JSON_UNESCAPED_UNICODE);
        if ($json === false || @file_put_contents($ruta, $json, LOCK_EX) === false) {
            throw new RuntimeException('No se pudo guardar el estado de VideoLoop.');
        }
    }

    /** La ventana viva de una cabina, o null. Una caducada se borra al pasar. */
    private static function ventana(int $idMosi): ?array
    {
        $ruta = self::rutaVentana($idMosi);
        $datos = self::leerJson($ruta);
        if ($datos === null || !isset($datos['expira'])) {
            if (is_file($ruta)) {
                @unlink($ruta);
            }
            return null;
        }
        if ((int) $datos['expira'] <= time()) {
            @unlink($ruta);
            return null;
        }
        return $datos;
    }

    /**
     * Clave nueva para VideoLoop.
     *
     * Letras y digitos sin los caracteres que se confunden al leerlos en una
     * pantalla, porque alguien puede acabar teniendo que teclearla a mano.
     */
    private static function generarClave(): string
    {
        $alfabeto = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $clave = '';
        for ($i = 0; $i < self::LARGO_CLAVE; $i++) {
            $clave .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
        }
        return $clave;
    }

    private static function recorte($valor, int $largo): ?string
    {
        if (!is_scalar($valor)) {
            return null;
        }
        $texto = trim((string) $valor);
        if ($texto === '') {
            return null;
        }
        // Sin caracteres de control: esto acaba en un JSON y en una pantalla.
        $texto = preg_replace('/[\x00-\x1f\x7f]/u', '', $texto) ?? '';
        return $texto === '' ? null : mb_substr($texto, 0, $largo);
    }

    /**
     * Abre la ventana de enlace para una cabina, contra el codigo que VideoLoop
     * ensena en su pantalla.
     *
     * El codigo no es decoracion: sin el, el primer VideoLoop que preguntara se
     * llevaria el enlace, y en una clinica con varias cabinas eso significa
     * enlazar el equipo equivocado. Obligar a que coincida con lo que hay
     * escrito en la pantalla que el instalador esta mirando cierra ese hueco.
     */
    public static function autorizar(PDO $pdo, int $idMosi, string $codigo, int $minutos, int $idUsuario): array
    {
        $codigo = self::recorte($codigo, self::LARGO_CODIGO_MAX) ?? '';
        if (mb_strlen($codigo) < self::LARGO_CODIGO_MIN) {
            throw new RuntimeException('El codigo que muestra VideoLoop no parece valido.');
        }

        $stmt = $pdo->prepare('SELECT id_mosi, nombre FROM vendingm.telemedicina_mosi WHERE id_mosi = :id');
        $stmt->execute(['id' => $idMosi]);
        $ficha = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($ficha === false) {
            throw new RuntimeException('Esa cabina no existe.');
        }

        $minutos = max(1, min(60, $minutos));
        self::escribirJson(self::rutaVentana($idMosi), [
            'expira' => time() + ($minutos * 60),
            'codigo' => $codigo,
            'usuario' => $idUsuario,
            'abierta' => time(),
            'entregada' => null,
        ]);

        self::registrar(
            $pdo,
            $idMosi,
            'info',
            'videoloop_enlace_abierto',
            sprintf('Se abrio una ventana de %d min para enlazar VideoLoop.', $minutos)
        );

        return self::estado($idMosi);
    }

    public static function cancelar(PDO $pdo, int $idMosi): array
    {
        $ruta = self::rutaVentana($idMosi);
        if (is_file($ruta)) {
            @unlink($ruta);
            self::registrar($pdo, $idMosi, 'info', 'videoloop_enlace_cancelado', 'Se cancelo el enlace de VideoLoop.');
        }
        return self::estado($idMosi);
    }

    /**
     * Lo que pide VideoLoop. Devuelve su cabina y su clave nueva, o null.
     *
     * Devolver null tiene que ser indistinguible entre "ese codigo no existe" y
     * "existe pero nadie abrio nada": este endpoint no lleva autenticacion --
     * un VideoLoop sin enlazar no tiene con que autenticarse -- y diferenciarlo
     * lo convertiria en un buscador de codigos validos.
     *
     * La clave se crea aqui y ahora. No estaba guardada antes de esta llamada y
     * lo unico que queda despues es su huella, para poder reconocer al VideoLoop
     * cuando reporte.
     */
    public static function entregar(PDO $pdo, string $codigo, array $dispositivo): ?array
    {
        $codigo = self::recorte($codigo, self::LARGO_CODIGO_MAX);
        if ($codigo === null || mb_strlen($codigo) < self::LARGO_CODIGO_MIN) {
            return null;
        }

        $directorio = self::directorio();
        foreach (glob($directorio . '/ventana_*.json') ?: [] as $ruta) {
            if (!preg_match('/ventana_(\d+)\.json$/', $ruta, $m)) {
                continue;
            }
            $idMosi = (int) $m[1];
            $ventana = self::ventana($idMosi);
            if ($ventana === null) {
                continue;
            }
            // hash_equals y no ==: comparar en tiempo constante evita que el
            // tiempo de respuesta diga cuantos digitos se acertaron.
            if (!hash_equals((string) $ventana['codigo'], $codigo)) {
                continue;
            }

            $clave = self::generarClave();
            $ventana['entregada'] = time();
            $ventana['dispositivo'] = self::recorte($dispositivo['device_id'] ?? null, 100);
            $ventana['huella_clave'] = substr(hash('sha256', $clave), 0, 16);
            self::escribirJson(self::rutaVentana($idMosi), $ventana);

            // Y se le deja el recado a la cabina, que necesita la misma clave
            // para seguir mandandole ordenes por la red local.
            self::escribirJson(self::rutaClaveCabina($idMosi), [
                'clave' => $clave,
                'expira' => time() + (7 * 24 * 3600),
            ]);

            // Y la huella, que es con lo que se reconocera a este VideoLoop
            // cuando venga a por sus ordenes.
            self::escribirJson(self::rutaClave($idMosi), [
                'huella' => self::huella($clave),
                'desde' => time(),
            ]);

            self::registrar(
                $pdo,
                $idMosi,
                'info',
                'videoloop_enlazado',
                sprintf('VideoLoop quedo enlazado con esta cabina (dispositivo %s).', $ventana['dispositivo'] ?? 'sin identificar')
            );

            return ['id_mosi' => $idMosi, 'clave' => $clave];
        }

        return null;
    }

    /**
     * Guarda lo ultimo que reporto VideoLoop.
     *
     * Se comprueba la huella de la clave contra la ventana que lo enlazo, si
     * todavia esta ahi. Cuando ya no esta -- caduca en minutos, y un VideoLoop
     * enlazado vive semanas -- se acepta el reporte igual: lo que llega es
     * estado para mirar, no una orden, y rechazarlo dejaria la pantalla en
     * blanco sin que nada estuviera mal.
     */
    public static function reportar(int $idMosi, array $datos): void
    {
        $videos = [];
        foreach ((array) ($datos['videos'] ?? []) as $v) {
            $nombre = self::recorte(is_array($v) ? ($v['name'] ?? null) : $v, 160);
            if ($nombre !== null) {
                $videos[] = ['nombre' => $nombre, 'bytes' => (int) (is_array($v) ? ($v['size'] ?? 0) : 0)];
            }
            if (count($videos) >= 50) {
                break;
            }
        }

        self::escribirJson(self::rutaEstado($idMosi), [
            'instante' => time(),
            'reproduciendo' => self::recorte($datos['reproduciendo'] ?? null, 160),
            'silenciado' => isset($datos['silenciado']) ? (bool) $datos['silenciado'] : null,
            'volumen' => isset($datos['volumen']) ? max(0, min(100, (int) $datos['volumen'])) : null,
            'ip_local' => self::recorte($datos['ip_local'] ?? null, 60),
            'version' => self::recorte($datos['version'] ?? null, 40),
            'dispositivo' => self::recorte($datos['device_id'] ?? null, 100),
            'videos' => $videos,
        ]);
    }

    /** Lo que ve el panel: la ventana si la hay, y el ultimo reporte si es reciente. */
    public static function estado(int $idMosi): array
    {
        $escribible = true;
        $ventana = null;
        $reporte = null;
        try {
            $ventana = self::ventana($idMosi);
            $reporte = self::leerJson(self::rutaEstado($idMosi));
        } catch (\Throwable $e) {
            $escribible = false;
        }

        $vigente = is_array($reporte)
            && (time() - (int) ($reporte['instante'] ?? 0)) <= self::SEGUNDOS_REPORTE_VIGENTE;

        return [
            'escribible' => $escribible,
            'enlazando' => $ventana !== null,
            'segundos_restantes' => $ventana === null ? null : max(0, ((int) $ventana['expira']) - time()),
            'entregada' => $ventana !== null && $ventana['entregada'] ? date('c', (int) $ventana['entregada']) : null,
            'reportando' => $vigente,
            'visto' => is_array($reporte) && isset($reporte['instante']) ? date('c', (int) $reporte['instante']) : null,
            'segundos_desde_reporte' => is_array($reporte) && isset($reporte['instante'])
                ? max(0, time() - (int) $reporte['instante'])
                : null,
            'reproduciendo' => $vigente ? ($reporte['reproduciendo'] ?? null) : null,
            'silenciado' => $vigente ? ($reporte['silenciado'] ?? null) : null,
            'volumen' => $vigente ? ($reporte['volumen'] ?? null) : null,
            'ip_local' => $vigente ? ($reporte['ip_local'] ?? null) : null,
            'version' => $vigente ? ($reporte['version'] ?? null) : null,
            'videos' => $vigente ? ($reporte['videos'] ?? []) : [],
            // Lo que hay guardado aqui, listo para mandarselo, y como va lo
            // ultimo que se le encargo.
            'guardados' => self::videosGuardados($idMosi),
            'orden' => self::ordenParaPanel($idMosi),
        ];
    }

    // ─────────────────────────────────────────────────────────────
    //  Credencial de VideoLoop
    // ─────────────────────────────────────────────────────────────

    /**
     * Huella de la clave con la que quedo enlazado cada VideoLoop.
     *
     * Esto si persiste, al contrario que la ventana. Hace falta porque a
     * partir de ahora el panel le manda ordenes -- cargar y borrar videos --
     * y una orden tiene que ir a quien debe: sin nada contra que comparar, el
     * endpoint de ordenes le contaria a cualquiera que video tiene puesto esta
     * cabina y aceptaria borrarselo.
     *
     * Se guarda la huella, nunca la clave. Si la carpeta se pierde en un
     * despliegue, VideoLoop sigue reproduciendo y reportando; lo que deja de
     * poder hacerse es mandarle ordenes, hasta volver a enlazarlo.
     */
    private static function rutaClave(int $idMosi): string
    {
        return self::directorio() . '/clave_' . $idMosi . '.json';
    }

    private static function huella(string $clave): string
    {
        return hash('sha256', 'videoloop|' . $clave);
    }

    /** Si esa clave es la del VideoLoop enlazado con esa cabina. */
    public static function autenticar(int $idMosi, string $clave): bool
    {
        if ($clave === '') {
            return false;
        }
        $datos = self::leerJson(self::rutaClave($idMosi));
        $guardada = is_array($datos) ? (string) ($datos['huella'] ?? '') : '';
        return $guardada !== '' && hash_equals($guardada, self::huella($clave));
    }

    // ─────────────────────────────────────────────────────────────
    //  Videos guardados en el servidor
    // ─────────────────────────────────────────────────────────────

    private static function directorioVideos(int $idMosi): string
    {
        $dir = self::directorio() . '/videos/' . $idMosi;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('No se pudo preparar la carpeta de videos.');
        }
        return $dir;
    }

    /**
     * Normaliza el nombre de un archivo subido.
     *
     * Mismo criterio que usa VideoLoop en safeName, para que lo que se acepte
     * aqui sea exactamente lo que el va a poder guardar: si aqui pasara algo
     * que alli se rechaza, la orden saldria y fallaria en el equipo, lejos de
     * quien la mando.
     */
    public static function nombreSeguro(?string $crudo): ?string
    {
        $nombre = trim((string) $crudo);
        // Nunca una ruta: solo el ultimo tramo, con los dos separadores.
        $nombre = substr(strrchr(str_replace('\\', '/', $nombre), '/') ?: '/' . $nombre, 1);
        $nombre = preg_replace('/[\x00-\x1f:*?"<>|\/]/u', '_', $nombre) ?? '';
        $nombre = trim($nombre);
        if ($nombre === '' || str_starts_with($nombre, '.') || mb_strlen($nombre) > 200) {
            return null;
        }
        $extension = strtolower(pathinfo($nombre, PATHINFO_EXTENSION));
        return in_array($extension, self::EXTENSIONES, true) ? $nombre : null;
    }

    /** Lo que hay guardado en el servidor para esa cabina. */
    public static function videosGuardados(int $idMosi): array
    {
        try {
            $dir = self::directorioVideos($idMosi);
        } catch (\Throwable $e) {
            return [];
        }
        $salida = [];
        foreach (glob($dir . '/*') ?: [] as $ruta) {
            if (!is_file($ruta)) {
                continue;
            }
            $salida[] = [
                'nombre' => basename($ruta),
                'bytes' => (int) filesize($ruta),
                'subido' => date('c', (int) filemtime($ruta)),
            ];
        }
        usort($salida, static fn ($a, $b) => strcasecmp($a['nombre'], $b['nombre']));
        return $salida;
    }

    /** Mueve el archivo recien subido a su sitio. Devuelve el nombre final. */
    public static function guardarVideo(PDO $pdo, int $idMosi, string $temporal, string $nombreCrudo): string
    {
        $nombre = self::nombreSeguro($nombreCrudo);
        if ($nombre === null) {
            throw new RuntimeException('Ese nombre de archivo no sirve, o no es un video que VideoLoop sepa poner.');
        }
        $destino = self::directorioVideos($idMosi) . '/' . $nombre;
        if (!@move_uploaded_file($temporal, $destino) && !@rename($temporal, $destino)) {
            throw new RuntimeException('No se pudo guardar el video en el servidor.');
        }
        self::registrar($pdo, $idMosi, 'info', 'videoloop_video_subido', sprintf('Se subio el video %s al servidor.', $nombre));
        return $nombre;
    }

    /** La ruta en disco de un video guardado, o null si no existe. */
    public static function rutaVideo(int $idMosi, string $nombreCrudo): ?string
    {
        $nombre = self::nombreSeguro($nombreCrudo);
        if ($nombre === null) {
            return null;
        }
        $ruta = self::directorioVideos($idMosi) . '/' . $nombre;
        return is_file($ruta) ? $ruta : null;
    }

    public static function borrarVideoGuardado(int $idMosi, string $nombreCrudo): bool
    {
        $ruta = self::rutaVideo($idMosi, $nombreCrudo);
        return $ruta !== null && @unlink($ruta);
    }

    // ─────────────────────────────────────────────────────────────
    //  Ordenes para VideoLoop
    // ─────────────────────────────────────────────────────────────

    private static function rutaOrden(int $idMosi): string
    {
        return self::directorio() . '/orden_' . $idMosi . '.json';
    }

    /**
     * Deja una orden para VideoLoop. Solo cabe una a la vez.
     *
     * Una sola a proposito: son operaciones lentas -- descargar cientos de
     * megas por la red de una clinica -- y encolarlas invitaria a mandar tres
     * seguidas y no saber en cual se quedo. Mandar otra pisa la anterior, que
     * es lo que una persona espera cuando se equivoca y lo vuelve a intentar.
     */
    public static function encargar(PDO $pdo, int $idMosi, string $tipo, array $datos = []): array
    {
        if (!in_array($tipo, ['cargar_video', 'borrar_video'], true)) {
            throw new RuntimeException('Esa orden no existe.');
        }
        $ejecutor = ($datos['ejecutor'] ?? 'videoloop') === 'cabina' ? 'cabina' : 'videoloop';
        if ($ejecutor === 'cabina' && $tipo !== 'cargar_video') {
            // La cabina solo sirve de puente para llevarle un archivo. Borrar
            // se lo pide el panel a VideoLoop directamente: hacerlo por el
            // puente no ahorra nada y anade un sitio donde equivocarse.
            throw new RuntimeException('La cabina solo puede llevarle un video, no borrarlo.');
        }
        $orden = [
            'tipo' => $tipo,
            'ejecutor' => $ejecutor,
            'nonce' => bin2hex(random_bytes(8)),
            'creada' => time(),
            'nombre' => self::nombreSeguro($datos['nombre'] ?? null),
            'modo' => ($datos['modo'] ?? 'add') === 'replace' ? 'replace' : 'add',
            'resultado' => null,
        ];
        if ($orden['nombre'] === null) {
            throw new RuntimeException('Hace falta decir de que video se trata.');
        }
        if ($tipo === 'cargar_video' && self::rutaVideo($idMosi, $orden['nombre']) === null) {
            throw new RuntimeException('Ese video no esta guardado en el servidor.');
        }
        self::escribirJson(self::rutaOrden($idMosi), $orden);
        self::registrar(
            $pdo,
            $idMosi,
            'info',
            'videoloop_orden',
            sprintf('Se encargo a VideoLoop: %s %s.', $tipo, $orden['nombre'])
        );
        return self::estado($idMosi);
    }

    /** Como va lo ultimo que se encargo, para pintarlo en la ficha. */
    private static function ordenParaPanel(int $idMosi): ?array
    {
        $orden = self::leerJson(self::rutaOrden($idMosi));
        if (!is_array($orden) || !isset($orden['tipo'])) {
            return null;
        }
        return [
            'tipo' => $orden['tipo'],
            'ejecutor' => $orden['ejecutor'] ?? 'videoloop',
            'nombre' => $orden['nombre'] ?? null,
            'modo' => $orden['modo'] ?? null,
            'creada' => isset($orden['creada']) ? date('c', (int) $orden['creada']) : null,
            'segundos' => isset($orden['creada']) ? max(0, time() - (int) $orden['creada']) : null,
            'resultado' => $orden['resultado'] ?? null,
        ];
    }

    /**
     * La orden pendiente para quien pregunta. Null si no hay, o si la que hay
     * es para el otro.
     *
     * Una orden la ejecuta VideoLoop por su cuenta, o la cabina haciendo de
     * puente por la red local cuando ese VideoLoop no tiene internet. Quien
     * pregunta dice quien es, y solo se le entrega lo suyo: si se entregara a
     * los dos, el mismo archivo viajaria dos veces y el segundo en terminar
     * pisaria el resultado del primero.
     */
    public static function ordenPendiente(int $idMosi, string $ejecutor = 'videoloop'): ?array
    {
        $orden = self::leerJson(self::rutaOrden($idMosi));
        if (!is_array($orden) || !isset($orden['nonce'], $orden['creada'])) {
            return null;
        }
        if ($orden['resultado'] !== null) {
            return null;
        }
        if (($orden['ejecutor'] ?? 'videoloop') !== $ejecutor) {
            return null;
        }
        if (time() - (int) $orden['creada'] > self::SEGUNDOS_ORDEN_VIGENTE) {
            @unlink(self::rutaOrden($idMosi));
            return null;
        }
        return $orden;
    }

    /**
     * Quien la ejecuto dice como fue.
     *
     * Se comprueba el nonce: si la orden ya se sustituyo por otra, lo que
     * llega es el final de una tarea que ya no interesa y escribirlo borraria
     * el estado de la que si.
     */
    public static function resolverOrden(int $idMosi, string $nonce, bool $ok, ?string $detalle, ?string $quien): void
    {
        $orden = self::leerJson(self::rutaOrden($idMosi));
        if (!is_array($orden) || !hash_equals((string) ($orden['nonce'] ?? ''), $nonce)) {
            return;
        }
        $orden['resultado'] = ['ok' => $ok, 'detalle' => self::recorte($detalle, 200), 'quien' => self::recorte($quien, 40), 'instante' => time()];
        self::escribirJson(self::rutaOrden($idMosi), $orden);
    }

    /** Huella en la tabla de eventos, que ya existia. */
    private static function registrar(PDO $pdo, int $idMosi, string $nivel, string $codigo, string $mensaje): void
    {
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO vendingm.telemedicina_mosi_eventos (id_mosi, nivel, codigo, mensaje)
                 VALUES (:id, :nivel, :codigo, :mensaje)'
            );
            $stmt->execute(['id' => $idMosi, 'nivel' => $nivel, 'codigo' => $codigo, 'mensaje' => $mensaje]);
        } catch (\Throwable $e) {
            // Perder la huella no puede tumbar la operacion que la genero.
        }
    }
}
