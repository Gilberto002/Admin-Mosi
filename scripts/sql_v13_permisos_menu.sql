-- Matriz de permisos de menu por usuario.
-- Es seguro ejecutar este script mas de una vez.

IF OBJECT_ID('vendingm.usuarios_permisos_menu', 'U') IS NULL
BEGIN
    CREATE TABLE vendingm.usuarios_permisos_menu (
        id_usuario INT NOT NULL,
        clave_menu NVARCHAR(80) NOT NULL,
        permitido BIT NOT NULL CONSTRAINT DF_usuarios_permisos_menu_permitido DEFAULT 1,
        fecha_actualizacion DATETIME2(0) NOT NULL CONSTRAINT DF_usuarios_permisos_menu_fecha DEFAULT SYSDATETIME(),
        CONSTRAINT PK_usuarios_permisos_menu PRIMARY KEY (id_usuario, clave_menu),
        CONSTRAINT FK_usuarios_permisos_menu_usuario FOREIGN KEY (id_usuario)
            REFERENCES vendingm.usuarios(id_usuario) ON DELETE CASCADE
    );
END;

