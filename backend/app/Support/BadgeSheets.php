<?php

namespace App\Support;

use App\Enums\EmploymentType;
use App\Models\Company;
use App\Models\Employee;
use App\Traits\functions;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;

/**
 * Hojas Carta de credenciales: una por empleado, con frente y reverso unidos para recortar y doblar.
 * Mismo diseño que la tarjeta del panel (credential-card): la masiva, "Perdió su credencial"
 * y el respaldo del visor salen de aquí. El visor normal pega las capturas del navegador.
 */
class BadgeSheets
{
    use functions;

    public const ORIENTATIONS = ['horizontal', 'vertical'];

    public static function orientation(?string $value): string
    {
        return in_array($value, self::ORIENTATIONS, true) ? $value : 'horizontal';
    }

    public static function qr(string $content, int $size = 300): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd));

        return 'data:image/svg+xml;base64,'.base64_encode($writer->writeString($content));
    }

    /** @param  iterable<Employee>  $employees  ya con badge vigente y area/office cargados */
    public function pdf(iterable $employees, Company $company, ?string $orientation): DomPdf
    {
        $image = function (?string $path): ?string {
            $absolute = $this->imageAbsolutePath($path);

            return $absolute && file_exists($absolute) ? $absolute : null;
        };
        $logo = $image($company->logo_path);

        $sheets = [];
        foreach ($employees as $employee) {
            $sheets[] = ['employee' => $employee, 'card' => $this->card($employee, $logo, $image($employee->photo_path))];
        }

        return Pdf::loadView('pdf.badge-capture', [
            'sheets' => $sheets,
            'orientation' => self::orientation($orientation),
            'company' => $company,
        ])->setPaper('letter');
    }

    /** Lo mismo que calcula credential-card.component.ts. */
    public function card(Employee $employee, ?string $logo, ?string $photo): array
    {
        $date = fn ($value) => $value?->format('d/m/Y') ?? '';
        $temporary = $employee->employment_type === EmploymentType::Temporary;
        $issued = $date($employee->badge_issued_at?->copy()->setTimezone($employee->office?->timezone ?? config('app.timezone')));
        $expires = $date($employee->badge_expires_on);
        $words = preg_split('/\s+/', trim($employee->first_name.' '.$employee->last_name)) ?: [];

        return [
            'name' => trim($employee->first_name.' '.$employee->last_name),
            'initials' => mb_strtoupper(mb_substr($words[0] ?? '', 0, 1).mb_substr($words[1] ?? '', 0, 1)),
            'position' => $employee->position ?: 'Colaborador',
            'where' => collect([$employee->area?->name, $employee->office?->name])->filter()->implode(' · '),
            'temporary' => $temporary,
            'expires' => $expires,
            'issued' => $issued,
            'dates' => collect([$issued ? "Emitida {$issued}" : null, $expires ? "Vigencia {$expires}" : null])->filter()->implode(' · '),
            'code' => $employee->employee_code,
            'qr' => self::qr($employee->badge_token ?? ''),
            'photo' => $photo,
            'logo' => $logo,
            'monogram' => resource_path('images/badge-monogram.png'),
        ];
    }
}
