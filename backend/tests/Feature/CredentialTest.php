<?php

namespace Tests\Feature;

use App\Jobs\GenerateBadgeSheets;
use App\Support\BadgeSheets;
use App\Tenancy\TenantManager;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Credencial rediseñada: frente y reverso, vertical u horizontal, y el QR que
 * se previsualiza en la ficha del empleado.
 */
class CredentialTest extends TestCase
{
    private const V1_PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    public function test_employee_detail_returns_the_credential_qr(): void
    {
        $company = $this->createCompany('plus', ['employees_can_use_web' => true]);
        app(TenantManager::class)->connect($company);
        $employee = $this->createEmployee($company);

        $response = $this->as($this->ownerOf($company))->getJson("/api/employees/{$employee->getRouteKey()}");

        $response->assertOk();
        $this->assertStringStartsWith('data:image/svg+xml;base64,', (string) $response->json('badge_qr'));
        $response->assertJsonPath('employee_code', $employee->employee_code);
    }

    public function test_badge_pdf_is_a_letter_sheet_with_the_new_design(): void
    {
        $company = $this->createCompany('plus', ['employees_can_use_web' => true]);
        app(TenantManager::class)->connect($company);
        $employee = $this->createEmployee($company);

        $response = $this->as($this->ownerOf($company))
            ->get("/api/employees/{$employee->getRouteKey()}/badge.pdf?orientation=vertical");

        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertLetterSheets($response->getContent(), 1);
    }

    public function test_the_sheet_draws_the_same_card_as_the_panel(): void
    {
        $company = $this->createCompany('plus', ['employees_can_use_web' => true]);
        app(TenantManager::class)->connect($company);
        $employee = $this->createEmployee($company);
        $employee->issueBadge();

        $card = app(BadgeSheets::class)->card($employee->load('area', 'office'), null, null);
        $this->assertSame($employee->employee_code, $card['code']);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $card['qr']);
        $this->assertFileExists($card['monogram'], 'El degradado del círculo es una imagen.');

        $view = view('pdf.badge-capture', ['sheets' => [['employee' => $employee, 'card' => $card]], 'orientation' => 'vertical', 'company' => $company])->render();
        $this->assertStringContainsString('cred cred-v', $view);
        $this->assertStringContainsString('Uso en el kiosko', $view);
        $this->assertStringContainsString('Hoja 1 de 1', $view);
    }

    public function test_bulk_badges_are_generated_in_the_queue_and_downloaded_once(): void
    {
        Storage::fake('local');
        Queue::fake();
        $company = $this->createCompany('plus', ['employees_can_use_web' => true]);
        app(TenantManager::class)->connect($company);
        $employees = [$this->createEmployee($company), $this->createEmployee($company)];
        $owner = $this->ownerOf($company);

        $token = $this->as($owner)->postJson('/api/badges.pdf', [
            'employee_ids' => array_map(fn ($e) => $e->id, $employees),
            'orientation' => 'vertical',
        ])->assertAccepted()->assertJsonPath('count', 2)->json('token');

        // La petición responde de inmediato: el PDF lo arma la cola
        $this->as($owner)->getJson("/api/badges/{$token}")->assertOk()->assertJsonPath('status', 'pending');
        $this->as($owner)->get("/api/badges/{$token}/download")->assertNotFound();

        Queue::assertPushed(GenerateBadgeSheets::class, function (GenerateBadgeSheets $job) {
            $job->handle(app(TenantManager::class), app(BadgeSheets::class));

            return $job->orientation === 'vertical' && count($job->employeeIds) === 2;
        });
        app(TenantManager::class)->connect($company);

        $this->as($owner)->getJson("/api/badges/{$token}")->assertOk()->assertJsonPath('status', 'ready');
        $download = $this->as($owner)->get("/api/badges/{$token}/download")->assertOk();
        $this->assertLetterSheets(file_get_contents($download->getFile()->getPathname()), 2);
        $download->sendContent();

        // Una sola descarga, y nadie más puede pedirla
        $this->as($owner)->getJson("/api/badges/{$token}")->assertNotFound();
    }

    public function test_bulk_badges_belong_to_whoever_asked_for_them(): void
    {
        Queue::fake();
        $company = $this->createCompany('plus', ['employees_can_use_web' => true]);
        app(TenantManager::class)->connect($company);
        $employee = $this->createEmployee($company);

        $token = $this->as($this->ownerOf($company))->postJson('/api/badges.pdf', ['employee_ids' => [$employee->id]])->json('token');

        $other = $this->createCompany('plus', ['employees_can_use_web' => true]);
        $this->as($this->ownerOf($other))->getJson("/api/badges/{$token}")->assertNotFound();
        $this->as($this->ownerOf($other))->get("/api/badges/{$token}/download")->assertNotFound();
    }

    public function test_credential_is_built_from_the_screen_captures(): void
    {
        $company = $this->createCompany('plus', ['employees_can_use_web' => true]);
        app(TenantManager::class)->connect($company);
        $employee = $this->createEmployee($company);

        $response = $this->as($this->ownerOf($company))->post("/api/employees/{$employee->getRouteKey()}/badge.pdf", [
            'front' => self::V1_PNG,
            'back' => self::V1_PNG,
            'orientation' => 'vertical',
        ]);

        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('credencial-', (string) $response->headers->get('content-disposition'));
        $this->assertLetterSheets($response->getContent(), 1);
    }

    /** Hoja Carta (612 × 792 pt), una por empleado. */
    private function assertLetterSheets(string $pdf, int $pages): void
    {
        $this->assertStringStartsWith('%PDF', $pdf);

        $found = preg_match('/\/MediaBox\s*\[\s*[\d.]+\s+[\d.]+\s+([\d.]+)\s+([\d.]+)\s*\]/', $pdf, $matches);

        $this->assertSame(1, $found, 'El PDF no expone su tamaño de página.');
        $this->assertEqualsWithDelta(612, (float) $matches[1], 1.0, 'Ancho de página distinto.');
        $this->assertEqualsWithDelta(792, (float) $matches[2], 1.0, 'Alto de página distinto.');
        $this->assertSame($pages, preg_match_all('/\/Type\s*\/Page[^s]/', $pdf), 'Debe haber una hoja por empleado.');
    }
}
