<?php
/**
 * josrafsmultienvio
 * Copyright (C) 2026 Josra
 */

namespace FacturaScripts\Plugins\josrafsmultienvio\Model;

use FacturaScripts\Core\Template\ModelClass;
use FacturaScripts\Core\Template\ModelTrait;
use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\Role;
use FacturaScripts\Dinamic\Model\User;

/**
 * Usuario o grupo que puede enviar con una cuenta. Una cuenta sin asignaciones es de todos.
 *
 * @author Josra
 */
class JosrafsAsignacion extends ModelClass
{
    use ModelTrait;

    /** @var string */
    public $codrole;

    /** @var int */
    public $id;

    /** @var int */
    public $idcuenta;

    /** @var string */
    public $nick;

    public function install(): string
    {
        // dependencias necesarias para las claves foráneas
        new User();
        new Role();
        new JosrafsCuentaEmail();

        return parent::install();
    }

    public static function primaryColumn(): string
    {
        return 'id';
    }

    public static function tableName(): string
    {
        return 'josrafsmultienvio_asignaciones';
    }

    public function test(): bool
    {
        $this->nick = empty($this->nick) ? null : $this->nick;
        $this->codrole = empty($this->codrole) ? null : $this->codrole;

        if (null === $this->nick && null === $this->codrole) {
            Tools::log()->warning('jmv-asignacion-vacia');
            return false;
        }

        if (null !== $this->nick && null !== $this->codrole) {
            Tools::log()->warning('jmv-asignacion-doble');
            return false;
        }

        foreach (static::all([Where::eq('idcuenta', $this->idcuenta)], [], 0, 0) as $otra) {
            if ($otra->id != $this->id && $otra->nick === $this->nick && $otra->codrole === $this->codrole) {
                Tools::log()->warning('jmv-asignacion-repetida');
                return false;
            }
        }

        return parent::test();
    }

    public function url(string $type = 'auto', string $list = 'ConfigEmail?activetab=List'): string
    {
        return empty($this->idcuenta)
            ? 'ConfigEmail?activetab=ListJosrafsCuentaEmail'
            : 'EditJosrafsCuentaEmail?code=' . $this->idcuenta;
    }
}
