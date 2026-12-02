<?php

namespace App\Models;

use App\Enums\Role;
use App\Mail\auth\mailRestablecerContrasena;
use App\Mail\auth\mailVerificarCorreo;
use App\Traits\functions;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

// Cuenta de acceso (panel web / app). Vive en la BD central para autenticarse antes de saber la base de la empresa
class User extends Authenticatable implements MustVerifyEmail{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    protected $connection = 'central';
    protected $table = 'users';
    protected $fillable = [
        'company_id',
        'employee_id',
        'name',
        'email',
        'password',
        'avatar_path',
        'is_owner',
        'app_access',
        'web_access',
    ];
    protected $hidden = [
        'password',
        'remember_token',
    ];
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'is_owner' => 'boolean',
        'app_access' => 'boolean',
        'web_access' => 'boolean',
        'must_change_password' => 'boolean',
        'blocked_at' => 'datetime',
        'last_login_at' => 'datetime',
        'ad_free_until' => 'datetime',
        'marketing_unsubscribed_at' => 'datetime',
    ];

    /**
     * Plan Free: el empleado (y el gerente) ven publicidad en la app; dueño y
     * RH no. Se apaga mientras tenga días sin anuncios ganados con el video.
     */
    public function seesAds(): bool{
        return $this->company?->plan?->slug === config('ads.plan_slug')
            && ! $this->is_owner
            && ! $this->hasRole(Role::Admin->value)
            && ! $this->ad_free_until?->isFuture();
    }

    public function company(): BelongsTo{
        return $this->belongsTo(Company::class, 'company_id');
    }

    // Empleado ligado (BD de la empresa); requiere que la empresa esté conectada
    public function employee(): ?Employee{
        return $this->employee_id ? Employee::query()->find($this->employee_id) : null;
    }

    public function isBlocked(): bool{
        return $this->blocked_at !== null;
    }

    /**
     * Estado de la app de un empleado, la única regla que usan la lista de empleados, su ficha y Usuarios:
     * kiosk (sin cuenta o sin app) · pending (tiene app, no ha entrado o no cambia su contraseña temporal)
     * · active (ya entró) · blocked.
     */
    public static function appStatusOf(?self $user): string{
        return match (true) {
            $user === null || ! $user->app_access => 'kiosk',
            $user->blocked_at !== null => 'blocked',
            $user->last_login_at === null || $user->must_change_password => 'pending',
            default => 'active',
        };
    }

    // El rol más alto del usuario
    public function primaryRole(): Role{
        if ($this->is_owner) {
            return Role::Owner;
        }

        foreach ([Role::Admin, Role::Manager] as $role) {
            if ($this->hasRole($role->value)) {
                return $role;
            }
        }

        return Role::Employee;
    }

    public function sendEmailVerificationNotification(): void{
        $url = (new class { use functions; })->verificationUrl($this);
        Mail::to($this->email)->send(new mailVerificarCorreo((object) ['user' => $this, 'url' => $url]));
    }

    public function sendPasswordResetNotification($token): void{
        $url = (new class { use functions; })->passwordResetUrl($this, $token);
        Mail::to($this->email)->send(new mailRestablecerContrasena((object) ['token' => $token, 'user' => $this, 'url' => $url]));
    }
}
