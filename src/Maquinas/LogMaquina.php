<?php
declare(strict_types=1);

namespace App\Maquinas;

use PDO;

final class LogMaquina
{
    public const LIMITE_POR_MAQUINA = 50;

    public static function asegurarTabla(PDO $pdo): void
    {
        $pdo->exec("
            IF OBJECT_ID('vendingm.maquina_logs', 'U') IS NULL
            BEGIN
                CREATE TABLE vendingm.maquina_logs (
                    id_log BIGINT IDENTITY(1,1) NOT NULL PRIMARY KEY,
                    id_maquina INT NOT NULL,
                    evento_id NVARCHAR(120) NOT NULL,
                    nivel NVARCHAR(10) NOT NULL,
                    categoria NVARCHAR(80) NULL,
                    mensaje NVARCHAR(1000) NOT NULL,
                    contexto_json NVARCHAR(MAX) NULL,
                    fecha_dispositivo DATETIMEOFFSET(3) NULL,
                    fecha_recepcion DATETIME2 NOT NULL CONSTRAINT DF_maquina_logs_recepcion DEFAULT SYSDATETIME(),
                    CONSTRAINT UQ_maquina_logs_evento UNIQUE (id_maquina, evento_id)
                );
                CREATE INDEX IX_maquina_logs_maquina_fecha
                    ON vendingm.maquina_logs (id_maquina, fecha_recepcion DESC, id_log DESC);
            END
        ");
    }

    public static function depurar(PDO $pdo, int $idMaquina): void
    {
        $stmt = $pdo->prepare(
            "DELETE FROM vendingm.maquina_logs
             WHERE id_maquina = :id_maquina
               AND id_log NOT IN (
                   SELECT TOP " . self::LIMITE_POR_MAQUINA . " id_log
                   FROM vendingm.maquina_logs
                   WHERE id_maquina = :id_maquina_top
                   ORDER BY fecha_recepcion DESC, id_log DESC
               )"
        );
        $stmt->execute([
            'id_maquina' => $idMaquina,
            'id_maquina_top' => $idMaquina,
        ]);
    }
}
