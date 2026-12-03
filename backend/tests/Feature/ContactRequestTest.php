<?php

namespace Tests\Feature;

use App\Filament\Resources\ContactRequests\Pages\ListContactRequests;
use App\Mail\notificacion\mailNuevoContacto;
use App\Models\ContactRequest;
use App\Models\SuperAdmin;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Formulario "¿Tienes dudas?" de la landing y su seguimiento desde el panel
 * del Super Admin.
 */
class ContactRequestTest extends TestCase
{
    public function test_visitor_leaves_their_details_from_the_landing(): void
    {
        Mail::fake();

        $this->postJson('/api/contact', [
            'name' => 'Ana Torres',
            'phone' => '55 1234 5678',
            'email' => 'ana@logistica.mx',
            'company' => 'Logística Norte',
            'employees' => 650,
            'offices' => 4,
            'message' => 'Necesitamos un plan a la medida.',
        ])->assertCreated()->assertJsonPath('message', 'Gracias por escribirnos. Te contactamos en menos de 24 horas hábiles.');

        $this->assertDatabaseHas('contact_requests', [
            'name' => 'Ana Torres',
            'employees' => 650,
            'status' => ContactRequest::NEW,
            'source' => 'asistcontrol',
        ], 'central');

        // Aviso a soporte; al responder le llega al visitante
        Mail::assertSent(mailNuevoContacto::class, fn ($mail) => $mail->hasTo(config('legal.support_email'))
            && $mail->hasReplyTo('ana@logistica.mx'));
    }

    public function test_jaly_system_site_leaves_contacts_tagged_with_its_source(): void
    {
        Mail::fake();

        $this->postJson('/api/contact', ['source' => 'jaly', 'name' => 'Luis Gómez', 'phone' => '5512345678', 'message' => 'Me interesa: Desarrollo'])
            ->assertCreated();
        $this->assertDatabaseHas('contact_requests', ['name' => 'Luis Gómez', 'source' => 'jaly'], 'central');

        $this->postJson('/api/contact', ['source' => 'otro', 'name' => 'X', 'phone' => '5512345678'])
            ->assertUnprocessable()->assertJsonValidationErrors(['source']);
    }

    public function test_name_and_a_valid_phone_are_required(): void
    {
        $this->postJson('/api/contact', ['phone' => 'abc'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'phone']);

        $this->assertDatabaseCount('contact_requests', 0, 'central');
    }

    public function test_bots_that_fill_the_hidden_field_are_ignored_silently(): void
    {
        $this->postJson('/api/contact', ['name' => 'Bot', 'phone' => '5512345678', 'website' => 'http://spam.test'])
            ->assertCreated();

        $this->assertDatabaseCount('contact_requests', 0, 'central');
    }

    public function test_public_config_exposes_the_whatsapp_number_as_digits(): void
    {
        config(['legal.whatsapp_number' => '+52 1 55 1234 5678']);
        $this->getJson('/api/config')->assertJsonPath('whatsapp_number', '5215512345678');

        config(['legal.whatsapp_number' => null]);
        $this->getJson('/api/config')->assertJsonPath('whatsapp_number', null);
    }

    public function test_super_admin_marks_a_contact_as_attended(): void
    {
        $contact = ContactRequest::query()->create(['name' => 'Ana Torres', 'phone' => '5512345678']);
        $this->assertSame('https://wa.me/525512345678', $contact->whatsappUrl());

        $this->actingAs(SuperAdmin::query()->firstOrFail(), 'super_admin');

        Livewire::test(ListContactRequests::class)
            ->assertSee('Ana Torres')
            ->callAction(TestAction::make('attend')->table($contact));

        $this->assertSame(ContactRequest::ATTENDED, $contact->fresh()->status);
        $this->assertDatabaseHas('super_admin_audit_logs', ['action' => 'contact.attended'], 'central');
    }
}
