<?php

namespace Tests\Feature;

use App\Enums\CompanyStatus;
use App\Filament\Resources\EmailCampaigns\Pages\CreateEmailCampaign;
use App\Jobs\SendCampaignEmail;
use App\Mail\notificacion\mailCampania;
use App\Models\EmailCampaign;
use App\Models\Plan;
use App\Models\SuperAdmin;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Correos masivos del Super Admin: a quién llegan, personalización, envío por
 * cola una sola vez y baja del dueño.
 */
class EmailCampaignTest extends TestCase
{
    private function campaign(array $attributes = []): EmailCampaign
    {
        return EmailCampaign::query()->create([
            'name' => 'Buen Fin',
            'subject' => '{nombre}, 30% en {plan}',
            'html' => '<html><body><h1>Hola {nombre} de {empresa}</h1><p>Usa BUENFIN30</p></body></html>',
            ...$attributes,
        ]);
    }

    public function test_recipients_are_verified_owners_filtered_by_plan_and_status(): void
    {
        $basico = $this->createCompany('basico');
        $plus = $this->createCompany('plus');
        $pastDue = $this->createCompany('basico', ['status' => CompanyStatus::PastDue]);
        $deleting = $this->createCompany('basico', ['status' => CompanyStatus::DeletionPending]);
        $unsubscribed = $this->createCompany('basico');
        $this->ownerOf($unsubscribed)->forceFill(['marketing_unsubscribed_at' => now()])->save();

        $emails = fn (array $plans, array $statuses) => EmailCampaign::recipientsFor($plans, $statuses)->pluck('email')->sort()->values()->all();
        $basicoId = Plan::query()->where('slug', 'basico')->value('id');

        // Sin filtros: todos menos la empresa en eliminación y quien se dio de baja
        $this->assertSame(
            collect([$basico, $plus, $pastDue])->map(fn ($company) => $this->ownerOf($company)->email)->sort()->values()->all(),
            $emails([], []),
        );
        $this->assertSame(
            collect([$basico, $pastDue])->map(fn ($company) => $this->ownerOf($company)->email)->sort()->values()->all(),
            $emails([$basicoId], []),
        );
        $this->assertSame([$this->ownerOf($pastDue)->email], $emails([$basicoId], [CompanyStatus::PastDue->value]));
        $this->assertNotContains($this->ownerOf($deleting)->email, $emails([], []));
    }

    public function test_sending_queues_one_email_per_owner_only_once(): void
    {
        Queue::fake();
        $this->createCompany('basico');
        $this->createCompany('plus');
        $campaign = $this->campaign();

        $this->assertSame(2, $campaign->send());
        Queue::assertPushed(SendCampaignEmail::class, 2);
        $this->assertSame(EmailCampaign::SENT, $campaign->refresh()->status);
        $this->assertSame(2, $campaign->recipients_count);

        // Un segundo "Enviar" no duplica
        $this->assertSame(0, $campaign->send());
        Queue::assertPushed(SendCampaignEmail::class, 2);
    }

    public function test_each_email_is_personalized_escaped_and_has_an_unsubscribe_link(): void
    {
        Mail::fake();
        $company = $this->createCompany('plus', ['name' => 'Pan & Café']);
        $owner = $this->ownerOf($company);
        $campaign = $this->campaign();

        $campaign->send();

        Mail::assertSent(mailCampania::class, function (mailCampania $mail) use ($owner) {
            $html = $mail->object->html;

            return $mail->hasTo($owner->email)
                && $mail->object->subject === 'Dueño, 30% en Plus'
                && str_contains($html, 'Hola Dueño de Pan &amp; Café')
                // El diseño no traía {baja}: se agrega el pie con el enlace firmado
                && str_contains($html, 'Darte de baja')
                && str_contains($html, '/correo/baja/'.$owner->id.'?signature=');
        });
        $this->assertSame(1, $campaign->refresh()->sent_count);
    }

    public function test_owner_unsubscribes_with_the_signed_link_and_stops_receiving(): void
    {
        Mail::fake();
        $owner = $this->ownerOf($this->createCompany());

        $this->get('/correo/baja/'.$owner->id)->assertForbidden();
        $this->get(EmailCampaign::unsubscribeUrl($owner))->assertOk()->assertSee('Ya no recibirás correos');
        $this->assertNotNull($owner->refresh()->marketing_unsubscribed_at);

        // Baja de un clic de Gmail: POST sin token CSRF
        $other = $this->ownerOf($this->createCompany());
        $this->post(URL::signedRoute('correo.baja.clic', ['user' => $other->id]))->assertNoContent();
        $this->assertNotNull($other->refresh()->marketing_unsubscribed_at);

        $this->assertSame(0, $this->campaign()->send());
        Mail::assertNothingSent();
    }

    public function test_super_admin_creates_a_campaign_and_uploads_images(): void
    {
        Storage::fake('public');
        $admin = SuperAdmin::query()->firstOrFail();

        // Sin sesión de Super Admin no se suben imágenes
        $this->post('/correo/img', ['files' => [UploadedFile::fake()->image('promo.png')]], ['Accept' => 'application/json'])->assertUnauthorized();

        $this->actingAs($admin, 'super_admin');
        $this->get('/intern/web/services/1/email-campaigns/create')->assertOk()->assertSee('data-email-designer', false);

        Livewire::test(CreateEmailCampaign::class)
            ->fillForm(['name' => 'Novedades', 'subject' => 'Lo nuevo de noviembre', 'html' => '<p>Hola {nombre}</p>', 'design' => '{}'])
            ->call('create')
            ->assertHasNoFormErrors();
        $campaign = EmailCampaign::query()->where('name', 'Novedades')->firstOrFail();
        $this->assertTrue($campaign->isDraft());
        $this->assertSame($admin->id, $campaign->created_by);

        $url = $this->post('/correo/img', ['files' => [UploadedFile::fake()->image('promo.png')]], ['Accept' => 'application/json'])
            ->assertOk()->json('data.0');
        $this->get(parse_url($url, PHP_URL_PATH))->assertOk();
    }
}
