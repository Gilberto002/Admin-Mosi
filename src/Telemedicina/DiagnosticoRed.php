<?php

declare(strict_types=1);

namespace App\Telemedicina;

/**
 * Pedirle a una MOSI que mande su log de red. Nada mas.
 *
 * Esto no guarda ninguna medicion, ni en base de datos ni en disco. Lo unico
 * que vive aqui es un aviso de una linea -- "a esta cabina le toca mandar el
 * log" -- que la propia cabina borra al recogerlo. El resultado no vuelve por
 * aqui: la cabina manda su log al correo de soporte, igual que hace al acabar
 * una teleconsulta.
 *
 * La razon de que exista este rodeo es que la MOSI esta detras del NAT de la
 * clinica y no se la puede llamar desde fuera. Ella pregunta cada 30 s si hay
 * algo para ella, y esto es ese "algo".
 *
 * Un aviso caduca a los dos minutos. Si la cabina esta apagada no se acumula
 * trabajo para cuando encienda: lo que el tecnico pidio hace una semana ya no
 * le interesa a nadie.
 */
final class DiagnosticoRed
{
    /** Un aviso sin recoger se tira pasado este plazo. */
    public const VIDA_SEGUNDOS = 120;

    /**
     * Normaliza el numero de serie a algo que puede ser un nombre de archivo.
     *
     * Es ademas la defensa contra el path traversal: la serie viene de la
     * cabina y del panel, y acaba pegada a una ruta. Fuera de [A-Z0-9_-] no
     * pasa nada, asi que ni ".." ni "/" sobreviven. Y lo que no es un escalar
     * no es una serie: el cuerpo es JSON del exterior y puede traer un array,
     * que con un (string) a secas soltaria un warning y valdria "Array".
     */
    public static function serieValida(mixed $serie): ?string
    {
        if (!is_string($serie) && !is_int($serie) && !is_float($serie)) return null;
        $limpia = preg_replace('/[^A-Z0-9_-]/', '', strtoupper(trim((string) $serie))) ?? '';
        return $limpia === '' ? null : substr($limpia, 0, 60);
    }

    /**
     * Donde se dejan los avisos.
     *
     * Va dentro del propio adminVending, asi que viaja con el despliegue y no
     * hay que crear nada a mano. Si aun asi no se pudiera escribir ahi -- un
     * permiso raro, un hosting con el arbol en solo lectura -- se cae al
     * directorio temporal del sistema en vez de reventar: son avisos de dos
     * minutos, no hay nada que conservar y desde luego no vale la pena que un
     * problema de permisos tire la peticion de la cabina.
     */
    private static function directorio(): ?string
    {
        $propio = dirname(__DIR__, 2) . '/storage/diagnostico_red';
        if (is_dir($propio) || @mkdir($propio, 0775, true)) {
            if (is_writable($propio)) return $propio;
        }
        $temporal = sys_get_temp_dir() . '/mosi_diagnostico_red';
        if (is_dir($temporal) || @mkdir($temporal, 0775, true)) {
            if (is_writable($temporal)) return $temporal;
        }
        return null;
    }

    private static function ruta(string $serie): ?string
    {
        $dir = self::directorio();
        return $dir === null ? null : $dir . '/' . $serie . '.pedido';
    }

    /** El tecnico pide el log. Pedirlo dos veces es pedirlo una vez. */
    public static function solicitar(string $serie): bool
    {
        $ruta = self::ruta($serie);
        if ($ruta === null) return false;
        self::barrer();
        return @file_put_contents($ruta, (string) time(), LOCK_EX) !== false;
    }

    /**
     * La cabina recoge su aviso. Devuelve true una sola vez: el archivo se
     * borra al leerlo, asi que el siguiente sondeo del mismo equipo no vuelve
     * a disparar otro log.
     */
    public static function tomar(string $serie): bool
    {
        $ruta = self::ruta($serie);
        if ($ruta === null || !is_file($ruta)) return false;

        $edad = time() - (int) @filemtime($ruta);
        @unlink($ruta);
        // Un aviso viejo se borra igual, pero no se atiende.
        return $edad <= self::VIDA_SEGUNDOS;
    }

    /** Tira los avisos que nadie recogio. El directorio tiene cuatro cosas. */
    public static function barrer(): void
    {
        $dir = self::directorio();
        if ($dir === null) return;
        foreach (glob($dir . '/*.pedido') ?: [] as $archivo) {
            if (time() - (int) @filemtime($archivo) > self::VIDA_SEGUNDOS) @unlink($archivo);
        }
    }
}
