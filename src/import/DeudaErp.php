<?php

declare(strict_types=1);

namespace App\Import;

/**
 * Deja constancia de las piezas que se cargaron a un carril SIN respaldo en el
 * ERP, con el interruptor "sin mover el ERP" (ver LoteRegistrador::$sinMoverErp).
 *
 * Por que en JSON y no en una tabla: en este panel no se toca el esquema de
 * SQL Server. Lo nuevo vive en storage/, como ya hacen PlanimetriaHistorial,
 * TareaCabina, Reactivacion y DiagnosticoRed.
 *
 * Un archivo por carga, nunca uno compartido que haya que concatenar: dos
 * cargas a la vez no se pisan.
 */
final class DeudaErp
{
    private const CARPETA = 'storage/deuda_erp';

    private static function directorio(): string
    {
        return dirname(__DIR__, 2) . '/' . self::CARPETA;
    }

    /**
     * Guarda la deuda de una carga. Devuelve la ruta relativa, o null si no
     * habia nada que anotar o la carpeta no se pudo crear.
     *
     * Nunca lanza: una carga real no se puede perder porque el disco no deje
     * escribir una nota. Si falla, el llamador lo ve en el null y la deuda
     * sigue estando en la respuesta de la carga.
     *
     * @param list<array<string, mixed>> $piezas
     * @param array<string, mixed>       $contexto
     */
    public static function registrar(array $piezas, array $contexto = []): ?string
    {
        if ($piezas === []) {
            return null;
        }

        $directorio = self::directorio();
        if (!is_dir($directorio) && !mkdir($directorio, 0770, true) && !is_dir($directorio)) {
            return null;
        }

        $sinRespaldo = 0;
        foreach ($piezas as $p) {
            $sinRespaldo += (int) ($p['cantidad_sin_respaldo'] ?? 0);
        }

        $registro = [
            'fecha'                 => date('Y-m-d H:i:s'),
            'carriles'              => count($piezas),
            'piezas_sin_respaldo'   => $sinRespaldo,
            'pendiente'             => true,
        ] + $contexto;
        $registro['detalle'] = $piezas;

        $nombre = date('Ymd_His') . '_' . substr(bin2hex(random_bytes(4)), 0, 8) . '.json';
        $json   = json_encode($registro, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($json === false) {
            return null;
        }
        if (file_put_contents($directorio . '/' . $nombre, $json, LOCK_EX) === false) {
            return null;
        }

        return self::CARPETA . '/' . $nombre;
    }

    /**
     * Todo lo que sigue por regularizar, lo mas reciente primero.
     *
     * @return list<array<string, mixed>>
     */
    public static function pendientes(): array
    {
        $directorio = self::directorio();
        if (!is_dir($directorio)) {
            return [];
        }

        $registros = [];
        foreach (glob($directorio . '/*.json') ?: [] as $ruta) {
            $contenido = file_get_contents($ruta);
            if ($contenido === false) {
                continue;
            }
            $datos = json_decode($contenido, true);
            if (!is_array($datos) || ($datos['pendiente'] ?? false) !== true) {
                continue;
            }
            $datos['archivo_registro'] = self::CARPETA . '/' . basename($ruta);
            $registros[] = $datos;
        }

        usort($registros, static fn (array $a, array $b): int
            => strcmp((string) ($b['fecha'] ?? ''), (string) ($a['fecha'] ?? '')));

        return $registros;
    }

    /**
     * Marca una carga como ya regularizada en el ERP.
     */
    public static function regularizar(string $archivoRegistro, string $usuario = ''): bool
    {
        $nombre = basename($archivoRegistro);
        $ruta   = self::directorio() . '/' . $nombre;
        if (!is_file($ruta)) {
            return false;
        }
        $datos = json_decode((string) file_get_contents($ruta), true);
        if (!is_array($datos)) {
            return false;
        }
        $datos['pendiente']             = false;
        $datos['regularizado_en']       = date('Y-m-d H:i:s');
        $datos['regularizado_por']      = $usuario;
        $json = json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        return $json !== false && file_put_contents($ruta, $json, LOCK_EX) !== false;
    }
}
