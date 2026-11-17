<?php

namespace App\Filament\Auth;

use Filament\Auth\Pages\Login;
use Filament\Schemas\Schema;

/**
 * Login del Super Admin sin "recuérdame": la sesión expira con
 * SESSION_LIFETIME y nunca deja una cookie persistente de años.
 */
class SuperAdminLogin extends Login
{
    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->getEmailFormComponent(),
                $this->getPasswordFormComponent(),
            ]);
    }
}
