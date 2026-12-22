<?php
/**
 * josrafsmultienvio
 * Copyright (C) 2026 Josra
 */

namespace FacturaScripts\Plugins\josrafsmultienvio\Lib\Josrafs;

use FacturaScripts\Core\Cache;
use FacturaScripts\Core\Lib\Email\NewMail as CoreNewMail;
use FacturaScripts\Core\Tools;
use FacturaScripts\Dinamic\Lib\ExportManager;
use FacturaScripts\Dinamic\Model\FormatoDocumento;
use FacturaScripts\Plugins\josrafsmultienvio\Model\JosrafsEnvioDoc;
use Throwable;

/**
 * Trabajo común de las extensiones del multienvío.
 *
 * @author Josra
 */
class Multienvio
{
    const MODELOS = '\\FacturaScripts\\Dinamic\\Model\\';

    /**
     * Carga los documentos sobre los que se está enviando el correo.
     *
     * @return array
     */
    public static function cargarDocumentos(string $modelClassName, string $modelCode, string $modelCodes = ''): array
    {
        if (empty($modelClassName)) {
            return [];
        }

        $className = self::MODELOS . $modelClassName;
        if (false === class_exists($className)) {
            return [];
        }

        $codigos = [];
        if (false === empty($modelCode)) {
            $codigos[] = $modelCode;
        }
        foreach (explode(',', $modelCodes) as $codigo) {
            if (false === empty($codigo)) {
                $codigos[] = $codigo;
            }
        }

        $documentos = [];
        foreach (array_unique($codigos) as $codigo) {
            $documento = new $className();
            if ($documento->load($codigo)) {
                $documentos[] = $documento;
            }
        }

        return $documentos;
    }

    /**
     * Cliente (C:código) o proveedor (P:código) de un documento, para recordar su cuenta.
     */
    public static function sujeto($documento): ?string
    {
        if (false === empty($documento->codcliente)) {
            return 'C:' . $documento->codcliente;
        }

        return empty($documento->codproveedor) ? null : 'P:' . $documento->codproveedor;
    }

    /**
     * Dirección con la que ya se envió este documento o, si no, la última usada con su cliente.
     */
    public static function direccionRecordada($documento): ?string
    {
        if (empty(Tools::settings('josrafsmultienvio', 'recordarcliente', true))) {
            return null;
        }

        $envio = JosrafsEnvioDoc::buscarDoc($documento->modelClassName(), (string)$documento->primaryColumnValue())
            ?? JosrafsEnvioDoc::ultimoDe(self::sujeto($documento));

        return $envio && $envio->email ? $envio->email : null;
    }

    /**
     * Genera el PDF de los documentos con un formato. Devuelve null si no se ha podido.
     */
    public static function generarPdf(array $documentos, int $idformato, string $idioma = ''): ?string
    {
        // comprobamos que el formato existe antes de generar nada
        $formato = new FormatoDocumento();
        if (empty($documentos) || false === $formato->load($idformato)) {
            Tools::log()->warning('jmv-formato-no-encontrado', ['%id%' => $idformato]);
            return null;
        }

        try {
            $exportManager = new ExportManager();
            $exportManager->newDoc('PDF', (string)($documentos[0]->codigo ?? ''), $idformato, $idioma);
            foreach ($documentos as $documento) {
                // ojo: addBusinessDocPage() devuelve false también cuando va bien
                // ("no sigas exportando"), así que su resultado no dice si ha fallado
                $exportManager->addBusinessDocPage($documento);
            }

            $pdf = (string)$exportManager->getDoc();
        } catch (Throwable $exception) {
            Tools::log()->warning($exception->getMessage());
            return null;
        }

        return 0 === strpos($pdf, '%PDF') ? $pdf : null;
    }

    /**
     * PDF que recibiría el cliente si se envía con esa cuenta. Con $idformato a null
     * es el que ya estaba generado.
     */
    public static function pdfParaEnviar(array $documentos, string $fileName, ?int $idformato): ?string
    {
        if ($idformato) {
            return self::generarPdf($documentos, $idformato, self::idiomaRecordado($fileName));
        }

        $ruta = self::rutaAdjunto($fileName);
        return null === $ruta ? null : (string)file_get_contents($ruta);
    }

    /**
     * Vuelve a generar el PDF que se va a adjuntar, con el formato de la cuenta elegida.
     * Se escribe en el mismo archivo temporal, así que el adjunto que ya estaba puesto
     * sale con el logo nuevo y no se toca ningún otro archivo del correo.
     */
    public static function regenerarAdjunto(array $documentos, string $fileName, int $idformato): bool
    {
        $ruta = self::rutaAdjunto($fileName);
        if (empty($documentos) || null === $ruta) {
            return false;
        }

        $pdf = self::generarPdf($documentos, $idformato, self::idiomaRecordado($fileName));
        if (null === $pdf) {
            Tools::log()->warning('jmv-adjunto-no-regenerado');
            return false;
        }

        if (false === file_put_contents($ruta, $pdf)) {
            Tools::log()->warning('jmv-adjunto-no-escrito', ['%file%' => basename($ruta)]);
            return false;
        }

        return true;
    }

    /**
     * Guarda el idioma con el que se generó el PDF, para respetarlo al volver a generarlo.
     */
    public static function recordarIdioma(string $fileName, string $idioma): void
    {
        if ('' !== $fileName && '' !== $idioma) {
            Cache::set('jmv-idioma-' . md5($fileName), $idioma);
        }
    }

    private static function idiomaRecordado(string $fileName): string
    {
        return (string)Cache::get('jmv-idioma-' . md5($fileName), '');
    }

    /**
     * Apunta con qué cuenta y con qué formato ha salido cada documento. Se apunta siempre;
     * las opciones solo deciden si luego se usa para imprimir o para proponer la cuenta.
     */
    public static function recordarEnvio(array $documentos, ?int $idformato, ?int $idcuenta, ?string $email): void
    {
        try {
            foreach ($documentos as $documento) {
                JosrafsEnvioDoc::recordar(
                    $documento->modelClassName(),
                    (string)$documento->primaryColumnValue(),
                    $idformato,
                    $idcuenta,
                    $email,
                    self::sujeto($documento)
                );
            }
        } catch (Throwable $exception) {
            // el correo ya ha salido: que no se pueda apuntar no es motivo para fallar
            Tools::log()->warning($exception->getMessage());
        }
    }

    /**
     * Devuelve la ruta del PDF del documento dentro de la carpeta temporal de correo,
     * o null si el nombre no es uno de esos archivos. Nunca toca adjuntos subidos a mano.
     */
    private static function rutaAdjunto(string $fileName): ?string
    {
        $nombre = basename($fileName);
        if (empty($nombre) || false === strpos($nombre, '_mail_')
            || '.pdf' !== strtolower(substr($nombre, -4))) {
            return null;
        }

        $carpeta = realpath(FS_FOLDER . DIRECTORY_SEPARATOR . CoreNewMail::ATTACHMENTS_TMP_PATH);
        if (false === $carpeta) {
            return null;
        }

        $ruta = $carpeta . DIRECTORY_SEPARATOR . $nombre;
        if (false === file_exists($ruta) || false === is_writable($ruta)) {
            return null;
        }

        return $ruta;
    }
}
