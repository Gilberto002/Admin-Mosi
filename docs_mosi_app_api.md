# Integracion de la app MOSI

La app deja de usar una llave global. Cada cabina se activa una vez y recibe un token propio `MLMOSI_...`, que debe guardarse en Android Keystore/EncryptedSharedPreferences. El servidor solo conserva su SHA-256.

## Flujo inicial

1. Dar de alta la cabina en **MOSI > Inventario** (`telemedicina.php`).
2. Abrir su ficha y pulsar **Generar activacion**. El codigo vence en 24 horas y funciona una sola vez.
3. La app llama `POST /api/mosi_activar.php`:

```json
{
  "codigo_activacion": "MOSI-ACT-123.secreto",
  "numero_serie": "MOSI-001",
  "device_id": "identificador-estable",
  "android_id": "android-id",
  "package_name": "com.sybiml.mosi",
  "certificado_sha256": "64-caracteres-hex"
}
```

La respuesta entrega `data.token` una sola vez y las rutas/intervalo de sincronizacion. Una reactivacion revoca el token anterior al completarse.

## Autenticacion normal

Enviar en todas las llamadas:

```http
Authorization: Bearer MLMOSI_TOKEN
Content-Type: application/json
```

El `numero_serie` del cuerpo debe coincidir con la cabina asociada al token.

## Telemetria tecnica

`POST /api/mosi_telemetria.php`, recomendado cada 300 segundos y al ocurrir un error importante:

```json
{
  "request_id": "uuid-unico",
  "numero_serie": "MOSI-001",
  "device_id": "identificador-estable",
  "telemetria": {
    "version_code": 42,
    "version_name": "2.6.0",
    "tipo_conexion": "wifi",
    "internet_disponible": true,
    "wifi_conectado": true,
    "ethernet_conectado": false,
    "nombre_red": "Clinica",
    "pendientes_sincronizacion": 3,
    "errores_recientes": 0,
    "ultima_sincronizacion": "2026-10-30T12:00:00-06:00",
    "device_owner": true,
    "sensores": [{"nombre":"bascula","conectado":true,"estado":"ok"}]
  }
}
```

`request_id` hace el envío idempotente. El servidor conserva el historial técnico y actualiza el último estado. No enviar pacientes, nombres, teléfonos, fotografías, mediciones clínicas ni resultados.

## Eventos de telemedicina

`POST /api/mosi_telemedicina_evento.php` registra el ciclo técnico de la consulta
con el mismo token individual. Los eventos permitidos son `inicio`, `fin`,
`cancelacion`, `error`, `intermitencia`, los cinco del ciclo de la app
(`app_arranque`, `app_primer_plano`, `app_segundo_plano`, `app_cierre`,
`app_caida`), `medicion_parcial` y `ecg_error`.

```json
{
  "request_id": "uuid-unico",
  "numero_serie": "MOSI-001",
  "sesion_id": "uuid-de-la-sesion-local",
  "evento": "inicio",
  "version_code": 42,
  "version_name": "2.6.0"
}
```

`request_id` evita duplicados. `sesion_id` permite relacionar inicio y fin sin
usar identificadores de pacientes. No enviar `id_usuario_web`, nombres ni datos
clinicos en este endpoint.

### Intermitencia del servicio de internet

El evento `intermitencia` no pertenece a una consulta: lo manda la cabina cuando
recupera la conexión a internet, para dejar constancia del corte. Como durante el
corte no hay red para avisar, la app anota la hora de la caída en disco y envía el
evento al volver, ya con las dos horas. Si la cabina se reinicia durante el corte,
el evento sale en el siguiente arranque. Los cortes de menos de 20 segundos no se
reportan: cambiar de Wi-Fi a ethernet produce huecos que no son caídas de servicio.

```json
{
  "request_id": "uuid-unico",
  "numero_serie": "MOSI-001",
  "sesion_id": "red-1766000000000",
  "evento": "intermitencia",
  "inicio_offline": "2026-12-16T10:05:00-06:00",
  "fin_offline": "2026-12-16T10:40:00-06:00",
  "duracion_segundos": 2100,
  "version_code": 42,
  "version_name": "2.6.0"
}
```

`sesion_id` es el identificador del incidente (`red-<milisegundos del inicio>`), no
una sesión de telemedicina: así un reintento tardío nunca se confunde con un corte
nuevo. El servidor lo guarda con nivel `warning` y código `RED_INTERMITENCIA`, y la
ficha del módulo lo muestra en la carpeta **Eventos** bajo el filtro *Intermitencia
en servicio*.

### Fallo del ECG

El evento `ecg_error` lo manda la cabina cuando se intentó un ECG y no generó
trazo. Solo se envía si el ECG **se intentó**: una paciente que simplemente no se
lo hizo no produce evento, o se marcaría a casi todas. Uno por intento, aunque el
reintento interno falle varias veces.

El `detalle` trae el código y el motivo en un formato fijo que el servidor trocea:

```json
{
  "request_id": "uuid-unico",
  "numero_serie": "MOSI-001",
  "sesion_id": "app-uuid-unico",
  "evento": "ecg_error",
  "detalle": "ECG-04 ECG_SIN_IMAGEN: El ECG no genero la imagen del trazo.",
  "version_code": 77,
  "version_name": "1.0.77"
}
```

Los ocho códigos:

| Código | Clave | Qué pasó |
|---|---|---|
| ECG-01 | `ECG_APP_NO_DISPONIBLE` | la app de ECG no se pudo abrir |
| ECG-02 | `ECG_SIN_ALMACENAMIENTO` | no hay almacenamiento externo montado |
| ECG-03 | `ECG_SIN_ARCHIVO` | nunca apareció el XML de esa medición |
| ECG-04 | `ECG_SIN_IMAGEN` | hay XML pero el JPG no se escribió o no se puede leer |
| ECG-05 | `ECG_XML_ILEGIBLE` | el XML llegó vacío |
| ECG-06 | `ECG_DATOS_INCOMPLETOS` | resultado sin frecuencia cardíaca o sin imagen |
| ECG-07 | `ECG_TIEMPO_AGOTADO` | se agotó la espera |
| ECG-08 | `ECG_FALLO_LECTURA` | excepción al leer los archivos |

El servidor lo guarda con nivel `error` y código `ECG_ERROR`, y deja en el payload
`codigo_ecg`, `clave_ecg` y `motivo_ecg`. Si el `detalle` no cuadra con ese
formato se conserva entero y la ficha lo muestra tal cual. En la carpeta
**Eventos** aparece bajo el filtro *Fallo de ECG*.

No enviar en `detalle` nada de la paciente: el código y su mensaje bastan para
saber qué cabina falla y por qué.

## Actualizaciones MOSI

- `POST /api/mosi_actualizacion_consultar.php`: cuerpo con `numero_serie`, `version_code_actual`, `version_name_actual` y `request_id`.
- Descargar `data.actualizacion.apk_url` usando el mismo header `Authorization`.
- Validar el SHA-256 antes de instalar.
- `POST /api/mosi_actualizacion_evento.php`: informar `descarga`, `instalacion` o `error`, incluyendo `id_actualizacion`, versión y `request_id`.

Los APK se publican en **Actualizaciones app > MOSI**. Este canal es independiente del canal de vending/clientes.

## Cambios que debe hacer Mosy.SYBI

- Pantalla de activacion que solicite codigo y serie.
- Sustituir la API key global por el token individual.
- Worker periódico con reintentos y `request_id` persistente.
- Consumir el canal de actualizaciones del servidor en lugar de GitHub Releases.
- Guardar secretos con Android Keystore y retirar llaves/tokens de código, logs y respaldos.
- No enviar la base `quiosco.db` ni información clínica por estos endpoints.
