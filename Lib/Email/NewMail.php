<?php
/**
 * josrafsmultienvio
 * Copyright (C) 2026 Josra
 */

namespace FacturaScripts\Plugins\josrafsmultienvio\Lib\Email;

use FacturaScripts\Core\Html;
use FacturaScripts\Core\Lib\Email\NewMail as CoreNewMail;
use FacturaScripts\Core\Model\User;
use FacturaScripts\Core\Tools;
use FacturaScripts\Dinamic\Model\AttachedFile;
use FacturaScripts\Dinamic\Model\FormatoDocumento;
use FacturaScripts\Plugins\josrafsmultienvio\Lib\Josrafs\Cuentas;
use FacturaScripts\Plugins\josrafsmultienvio\Lib\Josrafs\Diagnostico;
use FacturaScripts\Plugins\josrafsmultienvio\Model\JosrafsCuentaEmail;
use Throwable;

/**
 * Añade al correo de FacturaScripts las cuentas de salida del multienvío: propone la más
 * adecuada, las ofrece en el desplegable "Desde" y manda el correo con el servidor, el
 * remitente, la firma, las copias y el diseño de la elegida.
 *
 * @author Josra
 */
class NewMail extends CoreNewMail
{
    const PLANTILLA_NATIVA = 'NewTemplate.html.twig';
    const PLANTILLA_JMV = 'Email/JosrafsTemplate.html.twig';

    /** @var array Configuración de la instalación, para volver a ella al cambiar de cuenta. */
    protected $baseJmv = [];

    /** @var JosrafsCuentaEmail|null */
    protected $cuentaJmv = null;

    /** @var int|null */
    protected $empresaDocJmv = null;

    /** @var string|null Dirección con la que ya se escribió a este cliente. */
    protected $recordadaJmv = null;

    /** @var User|null */
    protected $usuarioJmv = null;

    public function __construct()
    {
        parent::__construct();

        $this->baseJmv = [
            'fromEmail' => $this->fromEmail,
            'fromName' => $this->fromName,
            'lowsecure' => $this->lowsecure,
            'signature' => $this->signature,
            'mail' => [
                'AuthType' => $this->mail->AuthType,
                'Host' => $this->mail->Host,
                'Mailer' => $this->mail->Mailer,
                'Password' => $this->mail->Password,
                'Port' => $this->mail->Port,
                'SMTPAuth' => $this->mail->SMTPAuth,
                'SMTPSecure' => $this->mail->SMTPSecure,
                'Username' => $this->mail->Username,
            ],
        ];

        // los avisos automáticos no eligen cuenta: salen por la que diga la configuración
        try {
            $idcuenta = Tools::settings('josrafsmultienvio', 'cuentaavisos');
            $cuenta = new JosrafsCuentaEmail();
            if ($idcuenta && $cuenta->load($idcuenta) && $cuenta->activa) {
                $this->usarCuentaJosrafs($cuenta);
            }
        } catch (Throwable $exception) {
            Tools::log()->warning($exception->getMessage());
        }
    }

    public function canSendMail(): bool
    {
        // mail y sendmail usan el propio servidor, no llevan host ni contraseña
        if ($this->cuentaJmv && $this->cuentaJmv->mailer !== 'smtp') {
            return false === empty($this->fromEmail);
        }

        return parent::canSendMail();
    }

    /**
     * Cuenta del multienvío que se está usando, o null si se envía con la cuenta de la instalación.
     */
    public function cuentaJosrafs(): ?JosrafsCuentaEmail
    {
        return $this->cuentaJmv;
    }

    /**
     * Indica de qué empresa es el documento y con qué dirección se escribió antes al cliente.
     */
    public function documentoJosrafs(?int $idempresa, ?string $recordada): void
    {
        $this->empresaDocJmv = $idempresa;
        $this->recordadaJmv = $recordada;
    }

    public function getAvailableMailboxes(): array
    {
        $nativa = empty($this->baseJmv['fromEmail']) ? [] : [$this->baseJmv['fromEmail']];

        try {
            $lista = [];
            $hayPreferida = false;
            foreach (Cuentas::disponibles($this->usuarioJmv, $this->empresaDocJmv) as $cuenta) {
                $lista[] = $cuenta->email;
                $hayPreferida = $hayPreferida || $cuenta->predeterminada || $cuenta->idempresa;
            }

            // si la dirección de la instalación también es una cuenta, manda lo que diga la cuenta
            foreach ($nativa as $email) {
                if (false === JosrafsCuentaEmail::existeEmail($email)) {
                    $hayPreferida ? array_push($lista, $email) : array_unshift($lista, $email);
                }
            }
        } catch (Throwable $exception) {
            // si las tablas no están listas, el correo de la instalación sigue funcionando
            Tools::log()->warning($exception->getMessage());
            return $nativa;
        }

        if (empty($lista)) {
            return $nativa;
        }

        if ($this->recordadaJmv && in_array($this->recordadaJmv, $lista, true)) {
            $lista = array_values(array_diff($lista, [$this->recordadaJmv]));
            array_unshift($lista, $this->recordadaJmv);
        }

        return $lista;
    }

    /**
     * Devuelve el HTML del correo sin enviarlo.
     */
    public function previsualizarJosrafs(): string
    {
        $this->renderHTML();
        return (string)$this->html;
    }

    /**
     * Prueba la conexión y devuelve el motivo del fallo, o una cadena vacía si todo va bien.
     */
    public function probarJosrafs(): string
    {
        $registro = '';
        $this->mail->Debugoutput = function ($texto) use (&$registro) {
            $registro .= trim((string)$texto) . "\n";
        };
        // el nivel 3 incluye los avisos de certificado y cifrado; la contraseña no sale hasta el 4
        $this->mail->SMTPDebug = 3;
        $this->mail->Timeout = 15;

        try {
            $correcto = $this->mail->smtpConnect($this->smtpOptions());
        } catch (Throwable $exception) {
            $correcto = false;
            $registro .= $exception->getMessage();
        }

        $this->mail->smtpClose();
        $this->mail->SMTPDebug = 0;

        return $correcto ? '' : Diagnostico::explicar($registro, (string)$this->mail->Host, $this->mail->Port);
    }

    /**
     * Deja puesta la cuenta más adecuada, para que salga ya elegida en "Desde".
     */
    public function proponerJosrafs(): void
    {
        $lista = $this->getAvailableMailboxes();
        if (false === empty($lista)) {
            $this->setMailbox($lista[0]);
        }
    }

    /**
     * Lo que enseña la pantalla de envío de cada cuenta del desplegable.
     */
    public function resumenJosrafs(): array
    {
        $resumen = [];
        foreach ($this->getAvailableMailboxes() as $email) {
            $cuenta = JosrafsCuentaEmail::porEmail($email);
            $formato = new FormatoDocumento();
            $idformato = $cuenta ? $cuenta->formatoEfectivo() : null;

            $resumen[] = [
                'email' => $email,
                'remitente' => Tools::fixHtml($cuenta ? $cuenta->remitente : $this->baseJmv['fromName']),
                'firma' => Tools::fixHtml($cuenta && $cuenta->firma ? $cuenta->firma : $this->baseJmv['signature']),
                'formato' => $idformato && $formato->load($idformato) ? Tools::fixHtml($formato->nombre) : '',
                'logo' => $this->urlLogoJosrafs($cuenta ? $cuenta->logoEfectivo() : null),
                'recordada' => $email === $this->recordadaJmv,
            ];
        }

        return $resumen;
    }

    public function send(): bool
    {
        if ($this->cuentaJmv && false === $this->prepararEnvioJosrafs($this->cuentaJmv)) {
            return false;
        }

        if (parent::send()) {
            return true;
        }

        // FacturaScripts solo dice que ha fallado: añadimos el motivo, si es del servidor
        if ($this->cuentaJmv && $this->cuentaJmv->mailer === 'smtp') {
            $motivo = $this->probarJosrafs();
            if ('' !== $motivo) {
                Tools::log()->error($motivo);
            }
        }

        return false;
    }

    public function setMailbox(string $emailFrom): CoreNewMail
    {
        // se parte siempre de la instalación, para no arrastrar nada de la cuenta anterior
        $this->cuentaJmv = null;
        $this->fromName = $this->baseJmv['fromName'];
        $this->lowsecure = $this->baseJmv['lowsecure'];
        $this->signature = $this->baseJmv['signature'];
        foreach ($this->baseJmv['mail'] as $campo => $valor) {
            $this->mail->{$campo} = $valor;
        }

        parent::setMailbox($emailFrom);

        try {
            $cuenta = JosrafsCuentaEmail::porEmail($emailFrom);
            if ($cuenta) {
                $this->usarCuentaJosrafs($cuenta);
            }
        } catch (Throwable $exception) {
            Tools::log()->warning($exception->getMessage());
        }

        return $this;
    }

    public function setUser(User $user): CoreNewMail
    {
        parent::setUser($user);
        $this->usuarioJmv = $user;
        $this->proponerJosrafs();

        return $this;
    }

    /**
     * Aplica una cuenta concreta, aunque esté desactivada (para poder probarla antes de activarla).
     */
    public function usarCuentaJosrafs(JosrafsCuentaEmail $cuenta): void
    {
        $cuenta->color = $cuenta->color ?: JosrafsCuentaEmail::COLOR;
        $this->cuentaJmv = $cuenta;
        $this->fromEmail = $cuenta->email;
        $this->fromName = Tools::fixHtml($cuenta->remitente ?: $this->baseJmv['fromName']);
        $this->lowsecure = (bool)$cuenta->lowsecure;
        if (false === empty($cuenta->firma)) {
            $this->signature = $cuenta->firma;
        }

        $this->mail->Mailer = $cuenta->mailer ?: 'smtp';
        $this->mail->Host = (string)$cuenta->host;
        $this->mail->Port = (int)$cuenta->puerto;
        $this->mail->Username = (string)Tools::fixHtml($cuenta->usuario ?: $cuenta->email);
        $this->mail->Password = $cuenta->passwordPlano();
        $this->mail->SMTPSecure = (string)$cuenta->enc;

        // solo un relé interno (puerto 25 sin cifrar) va sin identificarse
        $this->mail->SMTPAuth = false === empty($cuenta->enc) || 25 !== (int)$cuenta->puerto;
        $this->mail->AuthType = (string)$cuenta->authtype;
    }

    /**
     * Comprueba que se puede usar la cuenta y añade sus copias. Las copias se ponen aquí y no
     * al elegir la cuenta para que cambiar de cuenta en pantalla no deje las de la anterior.
     */
    protected function prepararEnvioJosrafs(JosrafsCuentaEmail $cuenta): bool
    {
        if ($this->usuarioJmv) {
            $permitidas = array_map(function ($disponible) {
                return (int)$disponible->id;
            }, Cuentas::disponibles($this->usuarioJmv));
            if ($cuenta->activa && false === in_array((int)$cuenta->id, $permitidas, true)) {
                Tools::log()->error('jmv-cuenta-no-permitida', ['%email%' => $cuenta->email]);
                return false;
            }
        }

        if ($cuenta->limitehora > 0) {
            $enviados = Cuentas::enviadosUltimaHora($cuenta->email);
            if ($enviados >= $cuenta->limitehora) {
                Tools::log()->error('jmv-limite-alcanzado', [
                    '%email%' => $cuenta->email,
                    '%enviados%' => $enviados,
                    '%limite%' => $cuenta->limitehora
                ]);
                return false;
            }
        }

        foreach (static::splitEmails((string)$cuenta->emailcc) as $email) {
            $this->cc($email);
        }

        foreach (static::splitEmails((string)$cuenta->emailbcc) as $email) {
            $this->bcc($email);
        }

        // si en la pantalla se ha pedido responder al usuario, manda esa elección
        if (false === empty($cuenta->replyto) && empty($this->mail->getReplyToAddresses())) {
            $this->replyTo((string)$cuenta->replyto);
        }

        return true;
    }

    protected function renderHTML(): void
    {
        // sin cuenta propia, o si otro plugin ha puesto su plantilla, no se toca el diseño
        if (null === $this->cuentaJmv || static::$template !== self::PLANTILLA_NATIVA) {
            parent::renderHTML();
            return;
        }

        $logo = $this->cuentaJmv->logoEfectivo() ?: Tools::settings('email', 'idlogo');
        $this->html = Html::render(self::PLANTILLA_JMV, [
            'company' => $this->empresa,
            'cuenta' => $this->cuentaJmv,
            'footerBlocks' => $this->getFooterBlocks(),
            'logoUrl' => $this->urlLogoJosrafs($logo ? (int)$logo : null, true),
            'mainBlocks' => $this->getMainBlocks(),
            'nombre' => $this->fromName,
            'title' => $this->title
        ]);
    }

    private function urlLogoJosrafs(?int $idlogo, bool $absoluta = false): string
    {
        $archivo = new AttachedFile();
        if (empty($idlogo) || false === $archivo->load($idlogo)) {
            return '';
        }

        return $absoluta
            ? Tools::siteUrl() . '/' . $archivo->url('download-permanent')
            : $archivo->url('download');
    }
}
