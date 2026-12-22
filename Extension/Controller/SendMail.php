<?php
/**
 * josrafsmultienvio
 * Copyright (C) 2026 Josra
 */

namespace FacturaScripts\Plugins\josrafsmultienvio\Extension\Controller;

use Closure;
use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Validator;
use FacturaScripts\Plugins\josrafsmultienvio\Lib\Josrafs\Multienvio;

/**
 * Pantalla de envío: propone la cuenta adecuada, enseña el PDF con su logo y, al enviar,
 * vuelve a generar el adjunto con el formato de la cuenta elegida.
 *
 * Ojo: todos los métodos de una extensión tienen que devolver un Closure, así que el
 * trabajo de verdad está en la clase Lib\Josrafs\Multienvio.
 *
 * @author Josra
 */
class SendMail
{
    /**
     * Botón "Ver el PDF": lo enseña como lo recibiría el cliente con la cuenta elegida.
     */
    public function execAction(): Closure
    {
        return function ($action) {
            if ($action !== 'jmv-ver-pdf' || false === method_exists($this->newMail, 'cuentaJosrafs')) {
                return null;
            }

            $documentos = Multienvio::cargarDocumentos(
                (string)$this->request->queryOrInput('modelClassName', ''),
                (string)$this->request->queryOrInput('modelCode', ''),
                (string)$this->request->queryOrInput('modelCodes', '')
            );
            $cuenta = $this->newMail->cuentaJosrafs();
            $pdf = Multienvio::pdfParaEnviar(
                $documentos,
                (string)$this->request->queryOrInput('fileName', ''),
                $cuenta ? $cuenta->formatoEfectivo() : null
            );
            if (empty($pdf)) {
                Tools::log()->warning('jmv-pdf-no-disponible');
                return null;
            }

            $this->setTemplate(false);
            $this->response->pdf($pdf, (string)($documentos[0]->codigo ?? 'documento'));
            return null;
        };
    }

    /**
     * Se ejecuta con la cuenta ya elegida, justo antes de mandar el correo.
     */
    public function send(): Closure
    {
        return function () {
            $cuenta = method_exists($this->newMail, 'cuentaJosrafs') ? $this->newMail->cuentaJosrafs() : null;
            $idformato = $cuenta ? $cuenta->formatoEfectivo() : null;
            if (empty($idformato)) {
                return null;
            }

            $documentos = Multienvio::cargarDocumentos(
                (string)$this->request->queryOrInput('modelClassName', ''),
                (string)$this->request->queryOrInput('modelCode', ''),
                (string)$this->request->queryOrInput('modelCodes', '')
            );
            if (empty($documentos)) {
                return null;
            }

            Multienvio::regenerarAdjunto(
                $documentos,
                (string)$this->request->queryOrInput('fileName', ''),
                $idformato
            );

            return null;
        };
    }

    /**
     * Al abrir la pantalla: con el documento ya se sabe la empresa y a qué cliente va.
     */
    public function setEmail(): Closure
    {
        return function () {
            if (false === method_exists($this->newMail, 'documentoJosrafs')) {
                return null;
            }

            $documentos = Multienvio::cargarDocumentos(
                (string)$this->request->queryOrInput('modelClassName', ''),
                (string)$this->request->queryOrInput('modelCode', '')
            );
            if (empty($documentos)) {
                return null;
            }

            $this->newMail->documentoJosrafs(
                empty($documentos[0]->idempresa) ? null : (int)$documentos[0]->idempresa,
                Multienvio::direccionRecordada($documentos[0])
            );

            // si ya viene elegida en la dirección, se respeta
            if (false === Validator::email((string)$this->request->queryOrInput('email-from', ''))) {
                $this->newMail->proponerJosrafs();
            }

            return null;
        };
    }

    /**
     * Se ejecuta cuando el correo ya ha salido: apuntamos con qué cuenta y formato se envió.
     */
    public function updateFemail(): Closure
    {
        return function () {
            if (false === method_exists($this->newMail, 'cuentaJosrafs')) {
                return null;
            }

            $documentos = Multienvio::cargarDocumentos(
                (string)$this->request->queryOrInput('modelClassName', ''),
                (string)$this->request->queryOrInput('modelCode', ''),
                (string)$this->request->queryOrInput('modelCodes', '')
            );

            $cuenta = $this->newMail->cuentaJosrafs();
            Multienvio::recordarEnvio(
                $documentos,
                $cuenta ? $cuenta->formatoEfectivo() : null,
                $cuenta ? (int)$cuenta->id : null,
                (string)$this->newMail->fromEmail
            );

            return null;
        };
    }
}
