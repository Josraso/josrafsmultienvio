<?php
/**
 * josrafsmultienvio
 * Copyright (C) 2026 Josra
 */

namespace FacturaScripts\Plugins\josrafsmultienvio\Lib\Josrafs;

use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\EmailSent;
use FacturaScripts\Dinamic\Model\Empresa;
use FacturaScripts\Dinamic\Model\RoleUser;
use FacturaScripts\Dinamic\Model\User;
use FacturaScripts\Plugins\josrafsmultienvio\Model\JosrafsAsignacion;
use FacturaScripts\Plugins\josrafsmultienvio\Model\JosrafsCuentaEmail;

/**
 * Decide qué cuentas puede usar cada usuario y en qué orden se le proponen.
 *
 * @author Josra
 */
class Cuentas
{
    const NIVEL_USUARIO = 0;
    const NIVEL_GRUPO = 1;
    const NIVEL_EMPRESA = 2;
    const NIVEL_PREDETERMINADA = 3;
    const NIVEL_RESTO = 4;

    /**
     * Cuentas activas que puede usar el usuario, la más adecuada primero: las suyas, las de
     * sus grupos, las de la empresa, la predeterminada y las demás.
     *
     * @param User|null $user null cuando envía el propio programa
     * @param int|null $idempresa empresa del documento que se envía, si se conoce
     *
     * @return JosrafsCuentaEmail[]
     */
    public static function disponibles($user = null, ?int $idempresa = null): array
    {
        $asignaciones = [];
        foreach (JosrafsAsignacion::all([], [], 0, 0) as $asignacion) {
            $asignaciones[$asignacion->idcuenta][] = $asignacion;
        }

        $grupos = self::grupos($user);
        $empresaUsuario = $user && $user->idempresa ? (int)$user->idempresa : null;

        $niveles = [];
        foreach (JosrafsCuentaEmail::activas() as $cuenta) {
            // una cuenta de otra empresa no se ofrece para este documento
            if ($cuenta->idempresa && $idempresa && (int)$cuenta->idempresa !== $idempresa) {
                continue;
            }

            $nivel = self::nivelAsignado($asignaciones[$cuenta->id] ?? [], $user, $grupos);
            if (null === $nivel && isset($asignaciones[$cuenta->id]) && $user && false === (bool)$user->admin) {
                continue;
            }

            if (null === $nivel) {
                if ($cuenta->idempresa && (int)$cuenta->idempresa === ($idempresa ?? $empresaUsuario)) {
                    $nivel = self::NIVEL_EMPRESA;
                } else {
                    $nivel = $cuenta->predeterminada ? self::NIVEL_PREDETERMINADA : self::NIVEL_RESTO;
                }
            }

            $niveles[$nivel][] = $cuenta;
        }

        ksort($niveles);
        return empty($niveles) ? [] : array_merge(...array_values($niveles));
    }

    /**
     * Correos distintos enviados desde una dirección en la última hora.
     */
    public static function enviadosUltimaHora(string $email): int
    {
        $where = [
            Where::eq('email_from', $email),
            Where::gte('date', Tools::dateTime('-1 hour'))
        ];

        // se guarda una fila por destinatario, todas con el mismo uuid
        $uuids = [];
        foreach (EmailSent::all($where, [], 0, 0) as $enviado) {
            $uuids[$enviado->uuid ?: 'id' . $enviado->id] = true;
        }

        return count($uuids);
    }

    /**
     * Da de alta como cuenta de envío la que ya estaba configurada en FacturaScripts,
     * para que todas se gestionen en el mismo sitio. Solo se hace una vez.
     */
    public static function importarNativa(): void
    {
        $email = strtolower(trim((string)Tools::settings('email', 'email', '')));
        if (empty($email) || empty(Tools::settings('email', 'password'))
            || Tools::settings('josrafsmultienvio', 'huellanativa')) {
            return;
        }

        if (0 === JosrafsCuentaEmail::count([Where::eq('email', $email)])) {
            $empresa = new Empresa();
            $empresa->load(Tools::settings('default', 'idempresa'));

            $cuenta = new JosrafsCuentaEmail();
            $cuenta->email = $email;
            $cuenta->nombre = mb_substr((string)Tools::fixHtml($empresa->nombrecorto ?: $email), 0, 50);
            $cuenta->remitente = $cuenta->nombre;
            $cuenta->firma = Tools::fixHtml((string)Tools::settings('email', 'signature', ''));
            $cuenta->predeterminada = 0 === JosrafsCuentaEmail::count([Where::eq('predeterminada', true)]);
            self::copiarServidor($cuenta);
            if (false === $cuenta->save()) {
                return;
            }
        }

        self::apuntarNativa();
    }

    /**
     * Si se cambia la contraseña o el servidor en la pestaña Email de FacturaScripts,
     * la cuenta de envío con esa misma dirección se pone al día.
     */
    public static function sincronizarNativa(): void
    {
        // solo si el servidor o la contraseña son otros: así no se pisa lo ajustado en la cuenta
        if (self::huellaNativa() === Tools::settings('josrafsmultienvio', 'huellanativa')) {
            return;
        }

        $cuenta = JosrafsCuentaEmail::porEmail((string)Tools::settings('email', 'email', ''));
        if (null === $cuenta || empty(Tools::settings('email', 'password'))) {
            return;
        }

        self::copiarServidor($cuenta);
        if ($cuenta->save()) {
            Tools::log()->notice('jmv-sincronizada', ['%email%' => $cuenta->email]);
            self::apuntarNativa();
        }
    }

    private static function apuntarNativa(): void
    {
        Tools::settingsSet('josrafsmultienvio', 'huellanativa', self::huellaNativa());
        Tools::settingsSave();
    }

    private static function copiarServidor(JosrafsCuentaEmail $cuenta): void
    {
        $cuenta->authtype = Tools::settings('email', 'authtype');
        $cuenta->enc = Tools::settings('email', 'enc');
        $cuenta->host = Tools::settings('email', 'host');
        $cuenta->lowsecure = (bool)Tools::settings('email', 'lowsecure');
        $cuenta->mailer = strtolower((string)Tools::settings('email', 'mailer', 'smtp')) ?: 'smtp';
        $cuenta->password = Tools::settings('email', 'password');
        $cuenta->puerto = Tools::settings('email', 'port');
        $cuenta->usuario = Tools::settings('email', 'user');
    }

    /**
     * Resumen del servidor configurado en la pestaña Email, para saber si ha cambiado.
     */
    private static function huellaNativa(): string
    {
        $valores = [];
        foreach (['email', 'authtype', 'enc', 'host', 'lowsecure', 'mailer', 'password', 'port', 'user'] as $campo) {
            $valores[] = (string)Tools::settings('email', $campo);
        }

        return hash_hmac('sha256', implode('|', $valores), (string)Tools::config('db_name'));
    }

    private static function grupos($user): array
    {
        if (null === $user || empty($user->nick)) {
            return [];
        }

        $grupos = [];
        foreach (RoleUser::all([Where::eq('nick', $user->nick)], [], 0, 0) as $rol) {
            $grupos[] = $rol->codrole;
        }

        return $grupos;
    }

    /**
     * @param JosrafsAsignacion[] $asignaciones
     */
    private static function nivelAsignado(array $asignaciones, $user, array $grupos): ?int
    {
        $nivel = null;
        foreach ($asignaciones as $asignacion) {
            if ($user && $asignacion->nick && $asignacion->nick === $user->nick) {
                return self::NIVEL_USUARIO;
            }

            if ($asignacion->codrole && in_array($asignacion->codrole, $grupos, true)) {
                $nivel = self::NIVEL_GRUPO;
            }
        }

        return $nivel;
    }
}
