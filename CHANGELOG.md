# Changelog

## 1.1 — 2026-12-22

Se arregla:

- El PDF adjunto ya sale con el logo de la cuenta elegida. En la 1.0 no llegaba a cambiarse: el correo salia con el PDF de siempre y un aviso en pantalla.
- La cuenta predeterminada sale de verdad elegida en "Desde". Antes salia primera en la lista, pero la elegida era la de la instalacion.
- El campo Empresa de la cuenta ahora funciona: la cuenta solo se ofrece en los documentos de esa empresa.
- Al volver a generar el PDF se respeta el idioma con el que se pidio.
- La ficha ya no enseña la contraseña cifrada. Si se deja vacia, se conserva la guardada.

Cambia:

- La ficha de la cuenta va por pasos: la cuenta, el logo, el servidor, el diseño y las copias.
- El logo se elige directamente en la cuenta, sin tener que crear antes un formato de documento. Se usa en el PDF y en la cabecera del correo.
- Con Gmail, Outlook, Yahoo e iCloud el servidor se rellena solo. Al cambiar el puerto se ajusta la encriptacion.
- "Probar conexion" guarda antes lo que hay en pantalla y, si falla, dice el motivo y que hay que tocar.
- Las cuentas nuevas comprueban el certificado del servidor. Si no es valido, la prueba lo dice.

Nuevo:

- En la pantalla de envio se ve el nombre y el logo con los que va a salir el correo, y un boton para ver el PDF antes de enviarlo.
- Diseño del correo por cuenta: logo, color, firma, web y redes sociales, con "Ver correo" y "Enviarme una prueba".
- La cuenta que ya estaba configurada en FacturaScripts se da de alta sola como cuenta de envio.
- Al enviar se propone la cuenta que se uso la ultima vez con ese cliente. Se puede desactivar en las opciones.
- Cada cuenta se puede asignar a usuarios o grupos. Sin asignar, la usan todos.
- Limite opcional de correos por hora en cada cuenta.
- Se puede elegir por que cuenta salen los avisos automaticos de FacturaScripts.

## 1.0 — 2026-11-24

Primera version.

- Permite dar de alta tantas cuentas de correo de salida (SMTP) como se quiera, ademas de la cuenta de la propia instalacion. Se gestionan en Panel de control > Email > pestaña "Cuentas de envio", donde se pueden crear, editar, duplicar y borrar.
- Al enviar cualquier documento, el desplegable "Desde" muestra todas las cuentas activas. La elegida es la que manda el correo: su servidor, su usuario, su contraseña, su nombre de remitente, su firma, sus copias y su direccion de respuesta.
- Cada cuenta puede llevar asignado un formato de documento. Si lo lleva, el PDF que se adjunta al correo se vuelve a generar con ese formato antes de salir, asi que el cliente recibe el documento con el logo, el titulo y el texto de pie de esa cuenta, sin tener que elegir nada a mano.
- Opcion "recordar el formato usado" (Panel de control > Email > pestaña "Opciones del multienvio"): cuando esta activada, el documento se queda marcado con el formato con el que se envio, de forma que cualquier copia que se imprima o se vuelva a enviar despues sale con el mismo logo que recibio el cliente.
- Las contraseñas de las cuentas se guardan cifradas (AES-256-GCM). El plugin se encarga el solo de la clave de cifrado, sin tener que tocar nada a mano, y en su pantalla indica si por algun motivo no ha podido cifrarlas.
- Boton de prueba por cuenta: comprueba la conexion con el servidor de correo y deja apuntada la fecha y el resultado del ultimo intento, sin impedir guardar la configuracion si el servidor esta caido en ese momento.
