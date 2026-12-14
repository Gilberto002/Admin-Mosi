<?php

declare(strict_types=1);

namespace App\Telemedicina;

use RuntimeException;

/**
 * Diagnostico de red de una MOSI, bajo demanda y sin base de datos.
 *
 * REGLA DURA DE ESTE MODULO: la IP publica, la MAC, la latencia y los anchos
 * de banda NO SE GUARDAN EN LA BASE NUNCA. Son datos de un momento concreto;
 * a los tres dias no dicen nada de nada y lo unico que harian es engordar
 * tablas que despues hay que mantener. Viven aqui, en un archivo que se borra
 * solo, el tiempo justo para que el tecnico los lea en pantalla.
 *
 * El ciclo completo es un unico archivo JSON por cabina:
 *
 *   pendiente -> tomada -> lista | error
 *
 * La cabina esta detras de NAT, asi que el servidor no la puede llamar: ella
 * pregunta cada 30 s si hay algo para ella. Por eso la orden se deja escrita
 * aqui y la cabina se la lleva en su siguiente sondeo.
 *
 * Todo paso que modifica el archivo pasa por flock(). No porque se esperen
 * carreras -- el sondeo es cada 30 s y las peticiones son a mano -- sino
 * porque la unica que las tendria es justo la peligrosa: dos cabinas, o una
 * cabina y el panel, escribiendo el mismo archivo a la vez y dejandolo a
 * medias. Un JSON truncado aqui es un diagnostico que nunca termina.
 */
final class DiagnosticoRed
{
    /** Vida total de una peticion. Pasado esto el archivo es basura y se borra. */
    public const VIDA_SEGUNDOS = 300;

    /** Si la cabina no recoge la orden en este plazo, se da por no contestada. */
    public const ESPERA_RECOGIDA_SEGUNDOS = 150;

    /** Y si la recogio pero no reporta en este plazo, igual: se rindio midiendo. */
    public const ESPERA_RESPUESTA_SEGUNDOS = 120;

    public const PENDIENTE = 'pendiente';
    public const TOMADA = 'tomada';
    public const LISTA = 'lista';
    public const ERROR = 'error';
    public const VENCIDA = 'vencida';

    /**
     * Normaliza el numero de serie a algo que puede ser un nombre de archivo.
     *
     * Esto es ademas la defensa contra el path traversal: la serie viene de la
     * cabina y del panel, y acaba pegada a una ruta. Fuera de [A-Z0-9_-] no
     * pasa nada, asi que ni ".." ni "/" sobreviven.
     */
    public static function serieValida(mixed $serie): ?string
    {
        // El cuerpo es JSON del exterior: numero_serie puede llegar como array
        // o como objeto, y entonces el (string) de abajo suelta un warning y
        // devuelve "Array". Lo que no es un escalar simplemente no es serie.
        if (!is_string($serie) && !is_int($serie) && !is_float($serie)) return null;
        $limpia = strtoupper(trim((string) $serie));
        $limpia = preg_replace('/[^A-Z0-9_-]/', '', $limpia) ?? '';
        return $limpia === '' ? null : substr($limpia, 0, 60);
    }

    private static function directorio(): string
    {
        // Dentro del propio despliegue, para que la carpeta viaje con el y no
        // haya que crearla a mano en cada servidor.
        $propio = dirname(__DIR__, 2) . '/storage/diagnostico_red';
        if ((is_dir($propio) || @mkdir($propio, 0775, true)) && is_writable($propio)) {
            return $propio;
        }

        // Si el despliegue quedo de solo lectura, el temporal del sistema
        // sirve igual: estos archivos no tienen que sobrevivir a nada.
        $temporal = sys_get_temp_dir() . '/mosi_diagnostico_red';
        if ((is_dir($temporal) || @mkdir($temporal, 0775, true)) && is_writable($temporal)) {
            return $temporal;
        }

        throw new RuntimeException('No se pudo preparar el directorio de diagnosticos.');
    }

    private static function ruta(string $serie): string
    {
        return self::directorio() . '/' . $serie . '.json';
    }

    /**
     * Lee, deja decidir y vuelve a escribir, con el archivo bloqueado todo el
     * rato. $decidir recibe el registro actual (o null) y devuelve el nuevo;
     * si devuelve null, el archivo se borra.
     */
    private static function conBloqueo(string $serie, callable $decidir): ?array
    {
        $ruta = self::ruta($serie);
        $manejador = @fopen($ruta, 'c+');
        if ($manejador === false) {
            throw new RuntimeException('No se pudo abrir el diagnostico de ' . $serie . '.');
        }
        try {
            if (!flock($manejador, LOCK_EX)) {
                throw new RuntimeException('No se pudo bloquear el diagnostico de ' . $serie . '.');
            }
            $crudo = stream_get_contents($manejador);
            $actual = is_string($crudo) && trim($crudo) !== '' ? json_decode($crudo, true) : null;
            if (!is_array($actual)) $actual = null;
            if ($actual !== null && self::caduco($actual)) $actual = null;

            $nuevo = $decidir($actual);

            if ($nuevo === null) {
                ftruncate($manejador, 0);
                flock($manejador, LOCK_UN);
                fclose($manejador);
                @unlink($ruta);
                return null;
            }
            $json = json_encode($nuevo, JSON_UNESCAPED_UNICODE);
            ftruncate($manejador, 0);
            rewind($manejador);
            fwrite($manejador, $json === false ? '{}' : $json);
            fflush($manejador);
            flock($manejador, LOCK_UN);
            return $nuevo;
        } finally {
            if (is_resource($manejador)) {
                @fclose($manejador);
            }
        }
    }

    /** Un registro esta caducado cuando ya nadie lo va a mirar. */
    private static function caduco(array $registro): bool
    {
        $ahora = time();
        $solicitado = (int) ($registro['solicitado_en'] ?? 0);
        if ($solicitado <= 0 || $ahora - $solicitado > self::VIDA_SEGUNDOS) return true;

        $estado = (string) ($registro['estado'] ?? '');
        if ($estado === self::PENDIENTE) {
            return $ahora - $solicitado > self::ESPERA_RECOGIDA_SEGUNDOS;
        }
        if ($estado === self::TOMADA) {
            $tomada = (int) ($registro['tomada_en'] ?? $solicitado);
            return $ahora - $tomada > self::ESPERA_RESPUESTA_SEGUNDOS;
        }
        return false;
    }

    /**
     * El panel pide un diagnostico. Sustituye cualquier peticion anterior de
     * esa cabina: si el tecnico vuelve a pulsar el boton es porque la anterior
     * ya no le interesa.
     */
    public static function solicitar(string $serie, ?int $idUsuario): array
    {
        $nonce = bin2hex(random_bytes(16));
        $registro = self::conBloqueo($serie, static fn(?array $actual): array => [
            'serie' => $serie,
            'nonce' => $nonce,
            'estado' => self::PENDIENTE,
            'solicitado_en' => time(),
            'solicitado_por' => $idUsuario,
            'tomada_en' => null,
            'respondido_en' => null,
            'datos' => null,
            'error' => null,
        ]);
        self::barrer();
        return $registro ?? [];
    }

    /**
     * La cabina pregunta si hay algo para ella. Devuelve la orden una sola vez
     * y la deja en 'tomada', para que un segundo sondeo del mismo equipo no
     * dispare una segunda medicion.
     */
    public static function tomar(string $serie): ?array
    {
        $entregada = null;
        self::conBloqueo($serie, static function (?array $actual) use (&$entregada): ?array {
            if ($actual === null) return null;
            if (($actual['estado'] ?? '') !== self::PENDIENTE) return $actual;
            $actual['estado'] = self::TOMADA;
            $actual['tomada_en'] = time();
            $entregada = $actual;
            return $actual;
        });
        return $entregada;
    }

    /**
     * La cabina entrega lo que midio. El nonce tiene que coincidir: si el
     * tecnico ya pidio otro diagnostico, el resultado viejo llega tarde y se
     * descarta en lugar de pisar el nuevo.
     */
    public static function reportar(string $serie, string $nonce, ?array $datos, ?string $error): bool
    {
        $aceptado = false;
        self::conBloqueo($serie, static function (?array $actual) use ($nonce, $datos, $error, &$aceptado): ?array {
            if ($actual === null) return null;
            if (!hash_equals((string) ($actual['nonce'] ?? ''), $nonce)) return $actual;
            $actual['estado'] = $error !== null ? self::ERROR : self::LISTA;
            $actual['respondido_en'] = time();
            $actual['datos'] = $datos;
            $actual['error'] = $error;
            $aceptado = true;
            return $actual;
        });
        return $aceptado;
    }

    /**
     * El panel consulta como va. Si el archivo ya no esta -- porque caduco o
     * porque nunca existio -- responde 'vencida', que es lo que el tecnico
     * necesita saber: la cabina no contesto.
     */
    public static function leer(string $serie, ?string $nonce = null): array
    {
        $registro = self::conBloqueo($serie, static fn(?array $actual): ?array => $actual);
        if ($registro === null) {
            return ['serie' => $serie, 'estado' => self::VENCIDA, 'datos' => null, 'error' => null];
        }
        if ($nonce !== null && !hash_equals((string) ($registro['nonce'] ?? ''), $nonce)) {
            // Hay un diagnostico en curso, pero no el que este navegador pidio.
            return ['serie' => $serie, 'estado' => self::VENCIDA, 'datos' => null, 'error' => null, 'reemplazada' => true];
        }
        return $registro;
    }

    /**
     * Se queda solo con los campos de red conocidos y acotados.
     *
     * Lo que manda la cabina acaba pintado en el navegador del tecnico, asi
     * que no se reenvia tal cual: campo por campo, con tipo y con tope. Lo que
     * llegue de mas se tira sin avisar.
     */
    public static function medicionNormalizada(mixed $v): ?array
    {
        if (!is_array($v)) return null;
        $m = [
            'ip_publica' => self::texto($v['ip_publica'] ?? null, 45),
            'ip_local' => self::texto($v['ip_local'] ?? null, 45),
            'mac' => self::texto($v['mac'] ?? $v['mac_address'] ?? null, 32),
            'interfaz' => self::texto($v['interfaz'] ?? null, 40),
            'tipo_conexion' => self::texto($v['tipo_conexion'] ?? null, 40),
            'nombre_red' => self::texto($v['nombre_red'] ?? $v['ssid'] ?? null, 120),
            'senal_dbm' => self::entero($v['senal_dbm'] ?? null, -140, 0),
            'senal_nivel' => self::entero($v['senal_nivel'] ?? null, 0, 4),
            'latencia_ms' => self::entero($v['latencia_ms'] ?? null, 0, 60000),
            'bajada_mbps' => self::numero($v['bajada_mbps'] ?? null, 10000.0),
            'subida_mbps' => self::numero($v['subida_mbps'] ?? null, 10000.0),
            'enlace_bajada_kbps' => self::entero($v['enlace_bajada_kbps'] ?? null, 0, 10000000),
            'enlace_subida_kbps' => self::entero($v['enlace_subida_kbps'] ?? null, 0, 10000000),
            'duracion_ms' => self::entero($v['duracion_ms'] ?? null, 0, 600000),
        ];
        // Si no vino ni un dato util, es como no haber medido.
        return array_filter($m, static fn($x): bool => $x !== null) === [] ? null : $m;
    }

    public static function texto(mixed $v, int $max): ?string
    {
        if (!is_string($v) && !is_int($v) && !is_float($v)) return null;
        $s = trim((string) $v);
        if ($s === '') return null;
        // Un salto de linea o un control dentro de la MAC o del SSID no aporta
        // nada y ensucia el modal.
        $s = preg_replace('/[\x00-\x1f\x7f]/u', '', $s) ?? '';
        if ($s === '') return null;
        return function_exists('mb_substr') ? mb_substr($s, 0, $max) : substr($s, 0, $max);
    }

    public static function numero(mixed $v, float $max): ?float
    {
        if (is_bool($v) || !is_numeric($v)) return null;
        $n = (float) $v;
        if (!is_finite($n) || $n < 0) return null;
        return round(min($n, $max), 2);
    }

    public static function entero(mixed $v, int $min, int $max): ?int
    {
        if (is_bool($v) || filter_var($v, FILTER_VALIDATE_INT) === false) return null;
        return max($min, min($max, (int) $v));
    }

    /**
     * Borra los archivos que ya no sirven. Se llama al solicitar, que es un
     * acto manual y poco frecuente: el sondeo de las cabinas, que si es
     * frecuente, no paga este recorrido.
     */
    public static function barrer(): void
    {
        $patron = self::directorio() . '/*.json';
        foreach (glob($patron) ?: [] as $archivo) {
            $edad = time() - (int) @filemtime($archivo);
            if ($edad > self::VIDA_SEGUNDOS) @unlink($archivo);
        }
    }
}
