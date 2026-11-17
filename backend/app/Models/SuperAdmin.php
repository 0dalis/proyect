<?php

namespace App\Models;

use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use SensitiveParameter;

// Administrador de la plataforma: tabla y guard propios, ninguna empresa puede otorgar este rol. Entra con 2FA
class SuperAdmin extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery{
    use Notifiable;

    protected $connection = 'central';
    protected $table = 'super_admins';
    protected $fillable = [
        'name',
        'email',
        'password',
    ];
    protected $hidden = [
        'password',
        'remember_token',
        'app_authentication_secret',
        'app_authentication_recovery_codes',
    ];
    protected $casts = [
        'password' => 'hashed',
        'app_authentication_secret' => 'encrypted',
        'app_authentication_recovery_codes' => 'encrypted:array',
    ];

    public function canAccessPanel(Panel $panel): bool{
        return true;
    }

    // Sin "recuérdame": ninguna cookie persistente revive la sesión
    public function getRememberToken(){
        return null;
    }

    public function setRememberToken($value): void{}

    public function hasTwoFactor(): bool{
        return filled($this->app_authentication_secret);
    }

    public function getAppAuthenticationSecret(): ?string{
        return $this->app_authentication_secret;
    }

    public function saveAppAuthenticationSecret(#[SensitiveParameter] ?string $secret): void{
        $this->app_authentication_secret = $secret;
        $this->save();

        SuperAdminAuditLog::record(
            $secret ? 'mfa.enabled' : 'mfa.disabled',
            $secret ? 'Activó la verificación en dos pasos' : 'Desactivó la verificación en dos pasos',
            admin: $this,
        );
    }

    public function getAppAuthenticationHolderName(): string{
        return $this->email;
    }

    public function getAppAuthenticationRecoveryCodes(): ?array{
        return $this->app_authentication_recovery_codes;
    }

    public function saveAppAuthenticationRecoveryCodes(#[SensitiveParameter] ?array $codes): void{
        $this->app_authentication_recovery_codes = $codes;
        $this->save();
    }
}
