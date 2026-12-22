<?php
/**
 * josrafsmultienvio
 * Copyright (C) 2026 Josra
 */

namespace FacturaScripts\Plugins\josrafsmultienvio\Lib\Export;

use FacturaScripts\Core\Lib\Export\MAILExport as CoreMAILExport;
use FacturaScripts\Core\Response;
use FacturaScripts\Plugins\josrafsmultienvio\Lib\Josrafs\Multienvio;

/**
 * Apunta en qué idioma se pidió el documento, porque la pantalla de envío no lo recibe
 * y el PDF se vuelve a generar allí con el logo de la cuenta elegida.
 *
 * @author Josra
 */
class MAILExport extends CoreMAILExport
{
    /** @var string */
    protected $idiomaJmv = '';

    public function newDoc(string $title, int $idformat, string $langcode)
    {
        $this->idiomaJmv = $langcode;
        parent::newDoc($title, $idformat, $langcode);
    }

    public function show(Response &$response)
    {
        parent::show($response);
        Multienvio::recordarIdioma((string)($this->sendParams['fileName'] ?? ''), $this->idiomaJmv);
    }
}
