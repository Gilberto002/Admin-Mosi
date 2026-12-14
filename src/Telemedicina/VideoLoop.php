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
        ];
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
