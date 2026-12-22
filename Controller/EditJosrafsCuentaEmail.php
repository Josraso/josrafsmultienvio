<?php
/**
 * josrafsmultienvio
 * Copyright (C) 2026 Josra
 */

namespace FacturaScripts\Plugins\josrafsmultienvio\Controller;

use FacturaScripts\Core\Base\DataBase\DataBaseWhere;
use FacturaScripts\Core\Lib\ExtendedController\BaseView;
use FacturaScripts\Core\Lib\ExtendedController\EditController;
use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Validator;
use FacturaScripts\Dinamic\Lib\Email\ButtonBlock;
use FacturaScripts\Dinamic\Lib\Email\NewMail;
use FacturaScripts\Dinamic\Model\FacturaCliente;
use FacturaScripts\Dinamic\Model\PresupuestoCliente;
use FacturaScripts\Plugins\josrafsmultienvio\Lib\Josrafs\Multienvio;
use FacturaScripts\Plugins\josrafsmultienvio\Lib\Josrafs\Secretos;
use FacturaScripts\Plugins\josrafsmultienvio\Model\JosrafsCuentaEmail;
use Throwable;

/**
 * Ficha de una cuenta de correo de salida. No sale en el menú: se abre desde
 * Panel de control > Email > Cuentas de envío.
 *
 * @author Josra
 */
class EditJosrafsCuentaEmail extends EditController
{
    public function getModelClassName(): string
    {
        return 'JosrafsCuentaEmail';
    }

    public function getPageData(): array
    {
        $data = parent::getPageData();
        $data['menu'] = 'admin';
        $data['title'] = 'jmv-cuenta';
        $data['icon'] = 'fa-solid fa-at';
        $data['showonmenu'] = false;
        return $data;
    }

    protected function createViews(): void
    {
        parent::createViews();

        $mvn = $this->getMainViewName();
        $this->setSettings($mvn, 'btnOptions', false);
        $this->setSettings($mvn, 'btnPrint', false);

        $this->addEditListView('EditJosrafsAsignacion', 'JosrafsAsignacion', 'jmv-asignaciones', 'fa-solid fa-users')
            ->disableColumn('jmv-cuenta', true)
            ->setInLine(true);

        $this->setTabsPosition('bottom');
    }

    /**
     * Crea una copia desactivada de la cuenta, para cambiarle el email y activarla.
     */
    protected function duplicarAction(): void
    {
        if (false === $this->validateFormToken()) {
            return;
        } elseif (false === $this->permissions->allowUpdate) {
            Tools::log()->warning('not-allowed-modify');
            return;
        }

        $cuenta = $this->cuentaActual();
        if (null === $cuenta) {
            return;
        }

        $copia = new JosrafsCuentaEmail();
        foreach ($cuenta->getModelFields() as $campo => $datos) {
            if ($campo === 'id') {
                continue;
            }
            $copia->{$campo} = $cuenta->{$campo};
        }

        // cada cuenta mantiene su propio formato
        $copia->idformatoauto = null;
        $copia->activa = false;
        $copia->predeterminada = false;
        $copia->nombre = Tools::textBreak((string)$cuenta->nombre . ' (' . Tools::trans('jmv-copia') . ')', 50);
        $copia->testfecha = null;
        $copia->testmotivo = null;
        $copia->testok = null;

        if (false === $copia->save()) {
            Tools::log()->warning('record-save-error');
            return;
        }

        Tools::log()->notice('jmv-duplicada');
        $this->redirect($copia->url());
    }

    protected function execPreviousAction($action)
    {
        switch ($action) {
            case 'jmv-duplicar':
                $this->duplicarAction();
                break;

            case 'jmv-muestra':
                $this->muestraAction();
                break;

            case 'jmv-pdf':
                return $this->pdfAction();

            case 'jmv-previa':
                return $this->previaAction();

            case 'jmv-test':
                $this->testAction();
                break;
        }

        return parent::execPreviousAction($action);
    }

    /**
     * @param string $viewName
     * @param BaseView $view
     */
    protected function loadData($viewName, $view)
    {
        $mvn = $this->getMainViewName();

        switch ($viewName) {
            case $mvn:
                parent::loadData($viewName, $view);

                // si solo hay una empresa, la columna no aporta nada
                if ($this->empresa->count() < 2) {
                    $view->disableColumn('company');
                }

                if ($view->model->exists()) {
                    $this->botones($viewName, 'EditJosrafsCuentaEmail?code=' . $view->model->id . '&action=');
                    $this->avisoUltimaPrueba($view->model);

                    // ni en claro ni cifrada: si se deja vacía, se conserva la guardada
                    $view->model->password = '';
                }

                $motivo = Secretos::motivo();
                if (false === empty($motivo)) {
                    Tools::log()->warning($motivo);
                }
                break;

            case 'EditJosrafsAsignacion':
                $where = [new DataBaseWhere('idcuenta', $this->getViewModelValue($mvn, 'id'))];
                $view->loadData('', $where, ['id' => 'ASC']);
                break;

            default:
                parent::loadData($viewName, $view);
                break;
        }
    }

    /**
     * Manda al usuario un correo de ejemplo con el remitente, la firma y el diseño de la cuenta.
     */
    protected function muestraAction(): void
    {
        $cuenta = $this->guardarFormulario();
        if (null === $cuenta) {
            return;
        }

        $destino = Validator::email((string)$this->user->email) ? $this->user->email : $cuenta->email;
        try {
            $enviado = $this->correoMuestra($cuenta)->to($destino)->send();
        } catch (Throwable $exception) {
            $enviado = false;
            Tools::log()->error($exception->getMessage());
        }

        if ($enviado) {
            Tools::log()->notice('jmv-muestra-enviada', ['%email%' => $destino]);
            return;
        }

        Tools::log()->warning('jmv-muestra-error');
    }

    /**
     * Enseña la última factura (o presupuesto) con el logo de esta cuenta, sin enviarla.
     */
    protected function pdfAction(): bool
    {
        $cuenta = $this->cuentaActual();
        $idformato = $cuenta ? $cuenta->formatoEfectivo() : null;
        if (null === $idformato) {
            Tools::log()->warning('jmv-sin-logo');
            return true;
        }

        $documentos = FacturaCliente::all([], ['idfactura' => 'DESC'], 0, 1)
            ?: PresupuestoCliente::all([], ['idpresupuesto' => 'DESC'], 0, 1);
        if (empty($documentos)) {
            Tools::log()->warning('jmv-sin-documentos');
            return true;
        }

        $pdf = Multienvio::generarPdf($documentos, $idformato);
        if (null === $pdf) {
            Tools::log()->warning('jmv-pdf-no-disponible');
            return true;
        }

        $this->setTemplate(false);
        $this->response->pdf($pdf, (string)$documentos[0]->codigo);
        return false;
    }

    /**
     * Abre en el navegador un correo de ejemplo con el diseño de la cuenta.
     */
    protected function previaAction(): bool
    {
        $cuenta = $this->cuentaActual();
        if (null === $cuenta) {
            return true;
        }

        $this->setTemplate(false);
        $this->response->setContent($this->correoMuestra($cuenta)->previsualizarJosrafs());
        return false;
    }

    /**
     * Guarda lo que haya en pantalla y comprueba la conexión con el servidor de correo.
     */
    protected function testAction(): void
    {
        $cuenta = $this->guardarFormulario();
        if (null === $cuenta) {
            return;
        }

        if ($cuenta->mailer !== 'smtp') {
            Tools::log()->warning('jmv-test-solo-smtp');
            return;
        }

        $mail = new NewMail();
        $mail->usarCuentaJosrafs($cuenta);
        $motivo = $mail->probarJosrafs();

        $cuenta->testfecha = Tools::dateTime();
        $cuenta->testok = '' === $motivo;
        $cuenta->testmotivo = mb_substr($motivo, 0, 250);
        $cuenta->save();

        if ('' === $motivo) {
            Tools::log()->notice('jmv-conexion-correcta');
        }
    }

    /**
     * Deja a la vista el último fallo, con su motivo, hasta que la prueba salga bien.
     */
    private function avisoUltimaPrueba($cuenta): void
    {
        if ($cuenta->testfecha && false === (bool)$cuenta->testok && $cuenta->testmotivo) {
            Tools::log()->warning(Tools::trans('jmv-conexion-fallida', ['%fecha%' => $cuenta->testfecha])
                . ' ' . Tools::fixHtml($cuenta->testmotivo));
        }
    }

    private function botones(string $viewName, string $url): void
    {
        $botones = [
            ['action' => 'jmv-test', 'color' => 'info', 'icon' => 'fa-solid fa-plug', 'label' => 'jmv-probar'],
            ['action' => 'jmv-muestra', 'color' => 'info', 'icon' => 'fa-solid fa-paper-plane', 'label' => 'jmv-muestra'],
            ['action' => $url . 'jmv-previa', 'color' => 'light', 'icon' => 'fa-solid fa-eye', 'label' => 'jmv-ver-correo', 'type' => 'link', 'target' => '_blank'],
            ['action' => $url . 'jmv-pdf', 'color' => 'light', 'icon' => 'fa-solid fa-file-pdf', 'label' => 'jmv-ver-pdf', 'type' => 'link', 'target' => '_blank'],
            ['action' => 'jmv-duplicar', 'color' => 'secondary', 'icon' => 'fa-solid fa-clone', 'label' => 'jmv-duplicar'],
        ];
        foreach ($botones as $boton) {
            $this->addButton($viewName, $boton);
        }
    }

    private function correoMuestra(JosrafsCuentaEmail $cuenta): NewMail
    {
        $mail = new NewMail();
        $mail->usarCuentaJosrafs($cuenta);
        $mail->fromNick = $this->user->nick;
        $mail->subject(Tools::trans('jmv-muestra-asunto', ['%cuenta%' => Tools::fixHtml($cuenta->nombre)]))
            ->body(Tools::trans('jmv-muestra-texto'));
        $mail->addMainBlock(new ButtonBlock(Tools::trans('jmv-muestra-boton'), Tools::siteUrl()));

        return $mail;
    }

    /**
     * Guarda la ficha antes de probar, para que se pruebe lo que se ve en pantalla.
     */
    private function guardarFormulario(): ?JosrafsCuentaEmail
    {
        if (false === $this->editAction()) {
            return null;
        }

        $this->views[$this->active]->model->clear();
        return $this->cuentaActual();
    }

    private function cuentaActual(): ?JosrafsCuentaEmail
    {
        $codigo = (string)$this->request->queryOrInput('code', '');
        $cuenta = new JosrafsCuentaEmail();
        if (empty($codigo) || false === $cuenta->load($codigo)) {
            Tools::log()->warning('record-not-found');
            return null;
        }

        return $cuenta;
    }
}
