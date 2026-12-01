-- Historial auditable de cargas de planimetria y snapshot esperado por carril.
-- El codigo tambien crea estas tablas al usar la funcion por primera vez.

IF OBJECT_ID('vendingm.planimetria_cargas', 'U') IS NULL
BEGIN
    CREATE TABLE vendingm.planimetria_cargas (
        id_carga INT IDENTITY(1,1) NOT NULL CONSTRAINT PK_planimetria_cargas PRIMARY KEY,
        id_maquina_principal INT NOT NULL,
        id_reabastecimiento INT NULL,
        id_usuario INT NULL,
        usuario_operador NVARCHAR(180) NOT NULL,
        nombre_archivo_original NVARCHAR(255) NOT NULL,
        ruta_archivo NVARCHAR(500) NULL,
        hash_sha256 CHAR(64) NULL,
        filas_leidas INT NOT NULL,
        cantidad_esperada INT NOT NULL,
        fecha_carga DATETIME2(0) NOT NULL CONSTRAINT DF_planimetria_cargas_fecha DEFAULT SYSDATETIME(),
        CONSTRAINT FK_planimetria_cargas_maquina FOREIGN KEY (id_maquina_principal) REFERENCES vendingm.maquinas(id_maquina)
    );
    CREATE INDEX IX_planimetria_cargas_maquina_fecha
        ON vendingm.planimetria_cargas (id_maquina_principal, fecha_carga DESC, id_carga DESC);
END;

IF OBJECT_ID('vendingm.planimetria_carga_detalle', 'U') IS NULL
BEGIN
    CREATE TABLE vendingm.planimetria_carga_detalle (
        id_detalle BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_planimetria_carga_detalle PRIMARY KEY,
        id_carga INT NOT NULL,
        id_maquina INT NOT NULL,
        numero_carril INT NOT NULL,
        id_producto INT NULL,
        codigo_barras NVARCHAR(50) NULL,
        clave NVARCHAR(30) NULL,
        producto NVARCHAR(255) NULL,
        numero_lote NVARCHAR(50) NULL,
        fecha_caducidad DATE NULL,
        cantidad_esperada INT NOT NULL,
        CONSTRAINT FK_planimetria_detalle_carga FOREIGN KEY (id_carga)
            REFERENCES vendingm.planimetria_cargas(id_carga) ON DELETE CASCADE
    );
    CREATE INDEX IX_planimetria_detalle_carga_carril
        ON vendingm.planimetria_carga_detalle (id_carga, id_maquina, numero_carril);
END;

