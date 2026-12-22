<?php
/**
 * josrafsmultienvio
 * Copyright (C) 2026 Josra
 */

namespace FacturaScripts\Plugins\josrafsmultienvio;

use FacturaScripts\Core\Template\InitClass;
use FacturaScripts\Core\Tools;
use FacturaScripts\Plugins\josrafsmultienvio\Lib\Josrafs\Cuentas;
use FacturaScripts\Plugins\josrafsmultienvio\Model\JosrafsAsignacion;
use FacturaScripts\Plugins\josrafsmultienvio\Model\JosrafsCuentaEmail;
use FacturaScripts\Plugins\josrafsmultienvio\Model\JosrafsEnvioDoc;

/**
 * @author Josra
 */
class Init extends InitClass
{
    public function init(): void
    {
        $this->loadExtension(new Extension\Controller\ConfigEmail());
        $this->loadExtension(new Extension\Controller\SendMail());
    }

    public function uninstall(): void
    {
    }

    public function update(): void
    {
        // crea o repara las tablas del plugin
        new JosrafsCuentaEmail();
        new JosrafsEnvioDoc();
        new JosrafsAsignacion();

        // opciones que vienen activadas de serie
        if (null === Tools::settings('josrafsmultienvio', 'recordarcliente')) {
            Tools::settingsSet('josrafsmultienvio', 'recordarcliente', true);
            Tools::settingsSave();
        }

        // las cuentas creadas con la 1.0 no tenían diseño de correo
        foreach (JosrafsCuentaEmail::all([], [], 0, 0) as $cuenta) {
            if (empty($cuenta->color)) {
                $cuenta->save();
            }
        }

        Cuentas::importarNativa();
    }
}
