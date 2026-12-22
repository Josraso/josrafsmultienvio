<?php
/**
 * josrafsmultienvio
 * Copyright (C) 2026 Josra
 */

namespace FacturaScripts\Plugins\josrafsmultienvio\Model;

use FacturaScripts\Core\Template\ModelClass;
use FacturaScripts\Core\Template\ModelTrait;
use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Validator;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\AttachedFile;
use FacturaScripts\Dinamic\Model\Empresa;
use FacturaScripts\Dinamic\Model\FormatoDocumento;
use FacturaScripts\Plugins\josrafsmultienvio\Lib\Josrafs\Secretos;

/**
 * Cuenta de correo de salida: su servidor SMTP y el formato de documento que usa.
 *
 * @author Josra
 */
class JosrafsCuentaEmail extends ModelClass
{
    use ModelTrait;

    const COLOR = '#3D67AC';

    const REDES = [
        'urlweb' => 'Web',
        'urlfacebook' => 'Facebook',
        'urlinstagram' => 'Instagram',
        'urltiktok' => 'TikTok',
        'urlyoutube' => 'YouTube',
        'urlx' => 'X',
        'urllinkedin' => 'LinkedIn',
    ];

    /** @var bool */
    public $activa;

    /** @var int Altura del logo en el correo, en píxeles. */
    public $altologo;

    /** @var string */
    public $authtype;

    /** @var string Color de la cabecera y de los botones del correo. */
    public $color;

    /** @var string */
    public $email;

    /** @var string */
    public $emailbcc;

    /** @var string */
    public $emailcc;

    /** @var string */
    public $enc;

    /** @var string */
    public $firma;

    /** @var string */
    public $host;

    /** @var int */
    public $id;

    /** @var int */
    public $idempresa;

    /** @var int */
    public $idformato;

    /** @var int Formato que mantiene el propio plugin cuando solo se elige un logo. */
    public $idformatoauto;

    /** @var int */
    public $idlogo;

    /** @var int Correos por hora; 0 es sin límite. */
    public $limitehora;

    /** @var bool */
    public $lowsecure;

    /** @var string */
    public $mailer;

    /** @var string */
    public $nombre;

    /** @var int */
    public $orden;

    /** @var string */
    public $password;

    /** @var bool */
    public $predeterminada;

    /** @var int */
    public $puerto;

    /** @var string */
    public $remitente;

    /** @var string */
    public $replyto;

    /** @var string */
    public $testfecha;

    /** @var string */
    public $testmotivo;

    /** @var bool */
    public $testok;

    /** @var string */
    public $urlfacebook;

    /** @var string */
    public $urlinstagram;

    /** @var string */
    public $urllinkedin;

    /** @var string */
    public $urltiktok;

    /** @var string */
    public $urlweb;

    /** @var string */
    public $urlx;

    /** @var string */
    public $urlyoutube;

    /** @var string */
    public $usuario;

    /**
     * Devuelve las cuentas activas, la predeterminada primero.
     *
     * @return static[]
     */
    public static function activas(): array
    {
        return static::all(
            [Where::eq('activa', true)],
            ['predeterminada' => 'DESC', 'orden' => 'ASC', 'email' => 'ASC'],
            0,
            0
        );
    }

    public function clear(): void
    {
        parent::clear();
        $this->activa = true;
        $this->altologo = 80;
        $this->color = static::COLOR;
        $this->enc = 'ssl';
        $this->limitehora = 0;
        $this->lowsecure = false;
        $this->mailer = 'smtp';
        $this->orden = 100;
        $this->predeterminada = false;
        $this->puerto = 465;
    }

    public function delete(): bool
    {
        if (false === parent::delete()) {
            return false;
        }

        // el formato que creó el plugin se va con la cuenta, salvo que algún documento lo recuerde
        $formato = new FormatoDocumento();
        if ($this->idformatoauto && $formato->load($this->idformatoauto)
            && 0 === JosrafsEnvioDoc::count([Where::eq('idformato', $this->idformatoauto)])) {
            $formato->delete();
        }

        // si era la predeterminada, pasa a serlo la siguiente
        if ($this->predeterminada) {
            foreach (static::activas() as $otra) {
                $otra->predeterminada = true;
                $otra->save();
                break;
            }
        }

        return true;
    }

    /**
     * Indica si hay alguna cuenta, activa o no, con esa dirección.
     */
    public static function existeEmail(string $email): bool
    {
        return static::count([Where::eq('email', strtolower(trim($email)))]) > 0;
    }

    /**
     * Formato con el que sale el PDF de esta cuenta: el elegido a mano o, si solo se ha
     * elegido un logo, el que mantiene el plugin. Null si la cuenta no cambia el PDF.
     */
    public function formatoEfectivo(): ?int
    {
        if (false === empty($this->idformato)) {
            return (int)$this->idformato;
        }

        if (empty($this->idlogo)) {
            return null;
        }

        // si han borrado el formato del plugin, al guardar se vuelve a crear
        if (empty($this->idformatoauto)) {
            $this->save();
        }

        return empty($this->idformatoauto) ? null : (int)$this->idformatoauto;
    }

    /**
     * Logo que lleva esta cuenta: el suyo o el del formato elegido a mano.
     */
    public function logoEfectivo(): ?int
    {
        $formato = new FormatoDocumento();
        if (false === empty($this->idformato) && $formato->load($this->idformato) && $formato->idlogo) {
            return (int)$formato->idlogo;
        }

        return empty($this->idlogo) ? null : (int)$this->idlogo;
    }

    public function install(): string
    {
        // dependencias necesarias para las claves foráneas
        new AttachedFile();
        new Empresa();
        new FormatoDocumento();

        return parent::install();
    }

    /**
     * Devuelve la contraseña en claro, lista para dársela a PHPMailer.
     */
    public function passwordPlano(): string
    {
        return (string)Secretos::descifrar($this->password);
    }

    /**
     * Busca una cuenta activa por su dirección de correo.
     */
    public static function porEmail(?string $email): ?self
    {
        if (empty($email)) {
            return null;
        }

        foreach (static::activas() as $cuenta) {
            if (0 === strcasecmp((string)$cuenta->email, $email)) {
                return $cuenta;
            }
        }

        return null;
    }

    public static function primaryColumn(): string
    {
        return 'id';
    }

    public function primaryDescriptionColumn(): string
    {
        return 'nombre';
    }

    /**
     * Redes y web rellenas, para el pie del correo.
     */
    public function redes(): array
    {
        $redes = [];
        foreach (static::REDES as $campo => $nombre) {
            if (false === empty($this->{$campo})) {
                $redes[$nombre] = Tools::fixHtml($this->{$campo});
            }
        }

        return $redes;
    }

    public function save(): bool
    {
        $this->asegurarFormato();

        if (false === parent::save()) {
            return false;
        }

        // solo puede haber una cuenta predeterminada
        if ($this->predeterminada) {
            foreach (static::all([Where::eq('predeterminada', true)], [], 0, 0) as $otra) {
                if ($otra->id != $this->id) {
                    $otra->predeterminada = false;
                    $otra->save();
                }
            }
        }

        return true;
    }

    public static function tableName(): string
    {
        return 'josrafsmultienvio_cuentas';
    }

    public function test(): bool
    {
        $this->authtype = Tools::noHtml($this->authtype);
        $this->email = strtolower(trim((string)Tools::noHtml($this->email)));
        $this->emailbcc = Tools::noHtml($this->emailbcc);
        $this->emailcc = Tools::noHtml($this->emailcc);
        $this->firma = Tools::noHtml($this->firma);
        $this->host = Tools::noHtml($this->host);
        $this->nombre = Tools::noHtml($this->nombre);
        $this->remitente = Tools::noHtml($this->remitente);
        $this->replyto = Tools::noHtml($this->replyto);
        $this->usuario = Tools::noHtml($this->usuario);

        if (empty($this->nombre)) {
            $this->nombre = $this->email;
        }

        if (false === Validator::email($this->email)) {
            Tools::log()->warning('jmv-email-no-valido', ['%email%' => $this->email]);
            return false;
        }

        if (empty($this->remitente)) {
            $this->remitente = $this->nombre;
        }

        if ($this->mailer === 'smtp' && empty($this->host)) {
            Tools::log()->warning('jmv-falta-host');
            return false;
        }

        if (false === empty($this->replyto) && false === Validator::email((string)$this->replyto)) {
            Tools::log()->warning('jmv-replyto-no-valido', ['%email%' => $this->replyto]);
            return false;
        }

        // PHPMailer rechaza el correo entero si una copia está mal escrita, así que se avisa aquí
        foreach (explode(',', $this->emailcc . ',' . $this->emailbcc) as $copia) {
            if ('' !== trim($copia) && false === Validator::email(trim($copia))) {
                Tools::log()->warning('jmv-copia-no-valida', ['%email%' => trim($copia)]);
                return false;
            }
        }

        foreach (static::REDES as $campo => $nombre) {
            $url = trim((string)Tools::noHtml($this->{$campo}));
            if ('' !== $url && 1 !== preg_match('#^https?://#i', $url)) {
                $url = 'https://' . $url;
            }
            if ('' !== $url && false === filter_var(Tools::fixHtml($url), FILTER_VALIDATE_URL)) {
                Tools::log()->warning('jmv-url-no-valida', ['%red%' => $nombre]);
                return false;
            }
            $this->{$campo} = '' === $url ? null : $url;
        }

        $color = '#' . ltrim((string)$this->color, '#');
        $this->color = 1 === preg_match('/^#[0-9A-Fa-f]{6}$/', $color) ? $color : static::COLOR;
        $this->altologo = max(20, min(200, (int)($this->altologo ?: 80)));
        $this->limitehora = max(0, (int)$this->limitehora);

        // dos cuentas activas con el mismo email dejarían el envío a suertes
        if ($this->activa) {
            foreach (static::all([Where::eq('email', $this->email), Where::eq('activa', true)], [], 0, 0) as $otra) {
                if ($otra->id != $this->id) {
                    Tools::log()->warning('jmv-email-repetido', ['%email%' => $this->email]);
                    return false;
                }
            }
        }

        $this->orden = empty($this->orden) ? 100 : (int)$this->orden;
        $this->puerto = empty($this->puerto) ? 0 : (int)$this->puerto;

        // la ficha no enseña la contraseña: si llega vacía, se conserva la que había
        if (empty($this->password) && false === empty($this->id)) {
            $guardada = new static();
            if ($guardada->load($this->id)) {
                $this->password = $guardada->password;
            }
        }

        // guardamos la contraseña cifrada
        $this->password = Secretos::cifrar($this->password);

        return parent::test();
    }

    public function url(string $type = 'auto', string $list = 'ConfigEmail?activetab=List'): string
    {
        return parent::url($type, $list);
    }

    /**
     * Quien solo elige un logo no tiene que saber qué es un formato de documento: el plugin
     * crea uno con ese logo, sin autoaplicar, para que no afecte a lo que se imprime.
     */
    private function asegurarFormato(): void
    {
        if (empty($this->idlogo) || false === empty($this->idformato)) {
            return;
        }

        $formato = new FormatoDocumento();
        $existe = false === empty($this->idformatoauto) && $formato->load($this->idformatoauto);
        if ($existe && (int)$formato->idlogo === (int)$this->idlogo) {
            return;
        }

        // si ya hay documentos enviados con el logo anterior, su formato no se toca
        if (false === $existe || JosrafsEnvioDoc::count([Where::eq('idformato', $formato->id)]) > 0) {
            $formato = new FormatoDocumento();
        }

        $formato->autoaplicar = false;
        $formato->idlogo = $this->idlogo;
        $formato->nombre = mb_substr(Tools::trans('jmv-formato-auto') . ' ' . Tools::fixHtml($this->nombre ?: $this->email), 0, 30);
        if (false === empty($this->idempresa)) {
            $formato->idempresa = $this->idempresa;
        }

        if ($formato->save()) {
            $this->idformatoauto = $formato->id;
        }
    }
}
