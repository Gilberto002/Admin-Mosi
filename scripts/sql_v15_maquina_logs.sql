/* Ultimos 50 logs tecnicos enviados por cada maquina Android. */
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
END;
