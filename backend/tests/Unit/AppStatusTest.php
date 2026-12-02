<?php

namespace Tests\Unit;

use App\Models\User;
use Tests\TestCase;

/** La regla que comparten la lista de empleados, su ficha y Usuarios. */
class AppStatusTest extends TestCase
{
    private function user(array $attributes): User
    {
        return (new User)->forceFill($attributes + [
            'app_access' => true, 'blocked_at' => null, 'last_login_at' => null, 'must_change_password' => false,
        ]);
    }

    public function test_app_status_rule(): void
    {
        $this->assertSame('kiosk', User::appStatusOf(null));
        $this->assertSame('kiosk', User::appStatusOf($this->user(['app_access' => false, 'last_login_at' => now()])));
        $this->assertSame('blocked', User::appStatusOf($this->user(['blocked_at' => now()])));
        // Tiene app pero nunca entró, o entró y no cambió su contraseña temporal
        $this->assertSame('pending', User::appStatusOf($this->user([])));
        $this->assertSame('pending', User::appStatusOf($this->user(['last_login_at' => now(), 'must_change_password' => true])));
        $this->assertSame('active', User::appStatusOf($this->user(['last_login_at' => now()])));
    }
}
