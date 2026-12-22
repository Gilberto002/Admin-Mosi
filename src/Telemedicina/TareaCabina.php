<?php

declare(strict_types=1);

namespace App\Telemedicina;

use RuntimeException;

/**
 * Tareas que el panel le encarga a una MOSI y cuyo resultado se mira al momento.
 *
 * Es el mismo ciclo que [[DiagnosticoRed]] -- pendiente -> tomada -> lista|error --
 * y por los mismos motivos: la cabina vive detras del NAT de la clinica, nadie
 * la puede llamar, asi que la orden se deja escrita y ella se la lleva en su
 * siguiente sondeo. Lo que cambia es que aqui caben varios tipos de tarea, y
 * que una tarea puede llevar datos de ida ademas de traer resultado.
 *
 * Nada de esto toca la base de datos: son encargos de un minuto cuyo valor
 * caduca enseguida. Un archivo JSON por cabina que se borra solo.
 *
 * Una tarea a la vez por cabina, a proposito. Encolarlas invitaria a mandar
 * tres seguidas y no saber en cual se quedo; pedir otra pisa la anterior, que
 * es lo que uno espera cuando se equivoca y lo vuelve a intentar.
 */
final class TareaCabina
{
    /** Buscar de nuevo a su VideoLoop en la red local. */
    public const VIDEOLOOP_RESCATE = 'videoloop_rescate';

    /** Decir si tiene configurado el envio de correo, y con que cuenta. */
    public const CORREO_ESTADO = 'correo_estado';

    /** Recibir la cuenta de correo y guardarla. */
    public const CORREO_CONFIGURAR = 'correo_configurar';

    /**
     * Pedir a la cabina que se traiga la actualizacion que se le lanzo.
     *
     * El encargo NO es lo que entrega el APK: eso sigue siendo el canal de
     * actualizaciones de siempre. Esto solo adelanta la consulta, que si no
     * ocurriria en el siguiente arranque o en la siguiente ronda del programador.
     * Por eso su respuesta es corta: si la cabina acepto buscarla ya, o por que
     * no puede en este momento.
     */
    public const ACTUALIZAR_APP = 'actualizar_app';

    public const TIPOS = [self::VIDEOLOOP_RESCATE, self::CORREO_ESTADO, self::CORREO_CONFIGURAR, self::ACTUALIZAR_APP];

    /**
     * Claves de ida que son secretas: se entregan una sola vez y se borran del
     * archivo en cuanto la cabina las recoge. Mientras la tarea espera
     * respuesta, en disco ya no queda nada que proteger.
     */
    private const SECRETAS = ['password'];

    public const VIDA_SEGUNDOS = 300;
    public const ESPERA_RECOGIDA_SEGUNDOS = 150;
    public const ESPERA_RESPUESTA_SEGUNDOS = 120;

    public const PENDIENTE = 'pendiente';
    public const TOMADA = 'tomada';
    public const LISTA = 'lista';
    public const ERROR = 'error';
    public const VENCIDA = 'vencida';

    public static function tipoValido(mixed $tipo): ?string
    {
        if (!is_string($tipo)) return null;
        $limpio = trim($tipo);
        return in_array($limpio, self::TIPOS, true) ? $limpio : null;
    }

    private static function directorio(): string
    {
        $propio = dirname(__DIR__, 2) . '/storage/tareas_cabina';
        if ((is_dir($propio) || @mkdir($propio, 0775, true)) && is_writable($propio)) {
            return $propio;
        }
        $temporal = sys_get_temp_dir() . '/mosi_tareas_cabina';
        if ((is_dir($temporal) || @mkdir($temporal, 0775, true)) && is_writable($temporal)) {
            return $temporal;
        }
        throw new RuntimeException('No se pudo preparar el directorio de tareas.');
    }

    private static function ruta(string $serie): string
    {
        return self::directorio() . '/' . $serie . '.json';
    }

    /** Igual que en el diagnostico: leer, decidir y escribir con el archivo bloqueado. */
    private static function conBloqueo(string $serie, callable $decidir): ?array
    {
        $ruta = self::ruta($serie);
        $manejador = @fopen($ruta, 'c+');
        if ($manejador === false) {
            throw new RuntimeException('No se pudo abrir la tarea de ' . $serie . '.');
        }
        try {
            if (!flock($manejador, LOCK_EX)) {
                throw new RuntimeException('No se pudo bloquear la tarea de ' . $serie . '.');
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

    /** El panel encarga algo. Sustituye lo anterior de esa cabina. */
    public static function solicitar(string $serie, string $tipo, ?int $idUsuario, array $datos = []): array
    {
        $nonce = bin2hex(random_bytes(16));
        $registro = self::conBloqueo($serie, static fn(?array $actual): array => [
            'serie' => $serie,
            'tipo' => $tipo,
            'nonce' => $nonce,
            'estado' => self::PENDIENTE,
            'solicitado_en' => time(),
            'solicitado_por' => $idUsuario,
            'tomada_en' => null,
            'respondido_en' => null,
            'datos_ida' => $datos,
            'datos' => null,
            'error' => null,
        ]);
        self::barrer();
        return $registro === null ? [] : self::paraPanel($registro);
    }

    /**
     * La cabina pregunta si hay algo para ella. Se entrega una sola vez y pasa
     * a 'tomada', para que un segundo sondeo no repita el encargo.
     *
     * Lo secreto que llevara de ida se borra del archivo aqui mismo: ya va de
     * camino, y dejarlo escrito solo abre una ventana para perderlo.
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

            $ida = is_array($actual['datos_ida'] ?? null) ? $actual['datos_ida'] : [];
            foreach (self::SECRETAS as $clave) {
                unset($ida[$clave]);
            }
            $actual['datos_ida'] = $ida;
            return $actual;
        });
        return $entregada;
    }

    /**
     * La cabina dice como fue. El nonce tiene que coincidir: si ya se pidio
     * otra cosa, lo que llega es el final de un encargo que ya no interesa.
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

    /** El panel mira como va lo que pidio. */
    public static function leer(string $serie, ?string $tipo = null, ?string $nonce = null): array
    {
        $registro = self::conBloqueo($serie, static fn(?array $actual): ?array => $actual);
        $vencida = ['serie' => $serie, 'tipo' => $tipo, 'estado' => self::VENCIDA, 'datos' => null, 'error' => null];
        if ($registro === null) {
            return $vencida;
        }
        if ($nonce !== null && !hash_equals((string) ($registro['nonce'] ?? ''), $nonce)) {
            return $vencida + ['reemplazada' => true];
        }
        if ($tipo !== null && ($registro['tipo'] ?? '') !== $tipo) {
            return $vencida + ['reemplazada' => true];
        }
        return self::paraPanel($registro);
    }

    /**
     * Lo que el panel puede ver. Nunca los datos de ida: ahi es donde viajan
     * las credenciales, y devolverlas al navegador que las mando no aporta
     * nada y las expone una vez mas.
     */
    private static function paraPanel(array $registro): array
    {
        unset($registro['datos_ida']);
        return $registro;
    }

    public static function barrer(): void
    {
        foreach (glob(self::directorio() . '/*.json') ?: [] as $archivo) {
            if (time() - (int) @filemtime($archivo) > self::VIDA_SEGUNDOS) @unlink($archivo);
        }
    }
}
