/**
 * josrafsmultienvio
 * Copyright (C) 2026 Josra
 *
 * Ficha de la cuenta: rellena el servidor de los proveedores conocidos y empareja
 * el puerto con la encriptación.
 */
document.addEventListener('DOMContentLoaded', function () {
    const campo = function (nombre) {
        return document.querySelector('#EditJosrafsCuentaEmail [name="' + nombre + '"]')
            || document.querySelector('[name="' + nombre + '"]');
    };
    const email = campo('email');
    const host = campo('host');
    const puerto = campo('puerto');
    const enc = campo('enc');
    if (!email || !host || !puerto || !enc) {
        return;
    }

    const proveedores = [
        [/@(gmail|googlemail)\./, 'smtp.gmail.com', 465, 'ssl'],
        [/@(outlook|hotmail|live|msn)\./, 'smtp-mail.outlook.com', 587, 'tls'],
        [/@yahoo\./, 'smtp.mail.yahoo.com', 465, 'ssl'],
        [/@(icloud|me|mac)\.com$/, 'smtp.mail.me.com', 587, 'tls']
    ];
    const cifrados = {465: 'ssl', 587: 'tls'};

    const elegirCifrado = function (valor) {
        enc.value = valor;
        enc.dispatchEvent(new Event('change', {bubbles: true}));
    };

    email.addEventListener('change', function () {
        // nunca se pisa un servidor que ya esté puesto
        if (host.value.trim() !== '') {
            return;
        }

        const direccion = email.value.trim().toLowerCase();
        const conocido = proveedores.find(function (proveedor) {
            return proveedor[0].test(direccion);
        });
        if (conocido) {
            host.value = conocido[1];
            puerto.value = conocido[2];
            elegirCifrado(conocido[3]);
        }
    });

    puerto.addEventListener('change', function () {
        if (cifrados[puerto.value]) {
            elegirCifrado(cifrados[puerto.value]);
        }
    });
});
