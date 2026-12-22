/**
 * josrafsmultienvio
 * Copyright (C) 2026 Josra
 *
 * Pantalla de envío: al cambiar de cuenta en "Desde" enseña su nombre, su logo y su firma.
 */
document.addEventListener('DOMContentLoaded', function () {
    const panel = document.getElementById('jmv-panel');
    const desde = document.querySelector('select[name="email-from"]');
    if (!panel || !desde) {
        return;
    }

    const cuentas = {};
    JSON.parse(panel.dataset.cuentas).forEach(function (cuenta) {
        cuentas[cuenta.email] = cuenta;
    });

    Array.from(desde.options).forEach(function (opcion) {
        const cuenta = cuentas[opcion.value];
        if (cuenta && cuenta.remitente) {
            opcion.textContent = cuenta.remitente + ' <' + cuenta.email + '>';
        }
    });

    const mostrar = function (id, visible) {
        document.getElementById(id).style.display = visible ? '' : 'none';
    };

    const pintar = function () {
        const cuenta = cuentas[desde.value];
        if (!cuenta) {
            return;
        }

        document.getElementById('jmv-remitente').textContent = cuenta.remitente + ' <' + cuenta.email + '>';

        const logo = document.getElementById('jmv-logo');
        if (cuenta.logo) {
            logo.src = cuenta.logo;
        }
        mostrar('jmv-logo', cuenta.logo !== '');

        const formato = document.getElementById('jmv-formato');
        formato.textContent = cuenta.formato || formato.dataset.habitual;
        mostrar('jmv-recordada', cuenta.recordada);

        const pdf = document.getElementById('jmv-pdf');
        if (panel.dataset.pdf) {
            pdf.href = panel.dataset.pdf + encodeURIComponent(cuenta.email);
        }
        mostrar('jmv-pdf', panel.dataset.pdf !== '');

        const firma = desde.form.querySelector('textarea[readonly]');
        if (firma) {
            firma.value = cuenta.firma;
        }
    };

    desde.addEventListener('change', pintar);
    pintar();
});
