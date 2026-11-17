<?php

namespace App\Enums;

enum AttendanceChannel: string
{
    case AppBiometric = 'app_biometric';
    case AppPin = 'app_pin';
    case KioskQr = 'kiosk_qr';
    case KioskPin = 'kiosk_pin';
    case AppKioskQr = 'app_kiosk_qr';
    case AppKioskPin = 'app_kiosk_pin';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::AppBiometric => 'App (biometría)',
            self::AppPin => 'App (PIN)',
            self::KioskQr => 'Kiosko (QR)',
            self::KioskPin => 'Kiosko (PIN)',
            self::AppKioskQr => 'Kiosko en app (QR)',
            self::AppKioskPin => 'Kiosko en app (PIN)',
            self::Manual => 'Manual',
        };
    }
}
