<?php

namespace App\Http\Controllers;

use App\Enums\CompanyStatus;
use App\Mail\eliminacion\mailSolicitudEliminacion;
use App\Models\CompanyDeletion;
use App\Models\Kiosk;
use App\Models\User;
use App\Tenancy\TenantManager;
use App\Traits\functions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class companyDeletionController extends Controller{
    use functions;

    /*
     * "Eliminar perfil de empresa de AsistControl". Solo el dueño; pide su contraseña, el motivo y
     * escribir "eliminar datos de {empresa}". Registra la baja, cierra el acceso a todos, cancela la
     * suscripción y envía el enlace de exportación (48 horas). A los 30 días companies:purge-deleted borra todo.
     */
    public function store(Request $request){
        $owner = $request->user();
        $company = $owner->company;
        $phrase = 'eliminar datos de '.trim(preg_replace('/\s+/', ' ', $company->name));

        $data = $request->validate([
            'password' => ['required', 'string'],
            'reason' => ['required', 'string', 'min:20', 'max:2000'],
            'confirmation' => ['required', 'string'],
        ], [
            'reason.min' => 'Cuéntanos el motivo con al menos 20 caracteres.',
        ]);

        if (! Hash::check($data['password'], $owner->password)) {
            throw ValidationException::withMessages(['password' => 'La contraseña no es correcta.']);
        }

        if (Str::lower(trim(preg_replace('/\s+/', ' ', $data['confirmation']))) !== Str::lower($phrase)) {
            throw ValidationException::withMessages(['confirmation' => "Escribe exactamente: {$phrase}"]);
        }

        $reason = trim($data['reason']);
        $tenants = app(TenantManager::class);

        $tenants->run($company, fn () => $this->logActivity(
            'company_deletion_requested',
            description: 'Solicitó eliminar los datos de la empresa',
            actor: $owner,
        ));

        DB::connection('central')->beginTransaction();
        try {
            $requestedAt = now();
            $registeredAt = $owner->created_at ?? $company->created_at;

            $deletion = CompanyDeletion::query()->create([
                'company_id' => $company->id,
                'company_name' => $company->name,
                'last_plan' => $company->plan->name,
                'billing_interval' => $company->billing_interval,
                'stripe_customer_id' => $company->stripe_id,
                'registered_at' => $registeredAt,
                'requested_at' => $requestedAt,
                'days_in_system' => (int) $registeredAt->diffInDays($requestedAt),
                'reason' => $reason,
                'purge_after' => $requestedAt->copy()->addDays(CompanyDeletion::RETENTION_DAYS),
                'owner_name' => $owner->name,
                'owner_email' => $owner->email,
            ]);

            $company->forceFill([
                'status' => CompanyStatus::DeletionPending,
                'deletion_requested_at' => $requestedAt,
                'deletion_scheduled_for' => $deletion->purge_after,
            ])->save();
            DB::connection('central')->commit();
        } catch (\Throwable $th) {
            DB::connection('central')->rollBack();
            throw $th;
        }

        // Cierra el acceso a todos: tokens de la app, sesiones y kioskos
        $userIds = User::query()->where('company_id', $company->id)->pluck('id');
        PersonalAccessToken::query()
            ->where('tokenable_type', (new User)->getMorphClass())
            ->whereIn('tokenable_id', $userIds)
            ->delete();
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection') ?? 'central')
                ->table(config('session.table', 'sessions'))
                ->whereIn('user_id', $userIds)
                ->delete();
        }
        // Los kioskos también validan el estado de la empresa; además se desactivan
        $tenants->run($company, fn () => Kiosk::query()->update(['is_active' => false]));

        $this->billingCancelNow($company);

        $deletion->forceFill(['export_path' => $this->exportCompanyData($company)])->save();
        $token = $deletion->issueExportToken();

        Mail::to($owner->email)->send(new mailSolicitudEliminacion((object) [
            'deletion' => $deletion,
            'exportToken' => $token,
            'resent' => false,
            'user' => $owner,
        ]));

        // Cierra también esta sesión (los tokens de la app ya se borraron)
        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json([
            'message' => 'Recibimos tu solicitud. Te enviamos un correo con el enlace para descargar tus datos.',
            'purge_after' => $deletion->purge_after,
        ], 202);
    }

    // Enlace del correo (48 horas). Público: el acceso de la empresa ya está cerrado
    public function download(string $token){
        $deletion = CompanyDeletion::findByExportToken($token);
        $frontend = rtrim(config('app.frontend_url'), '/');

        if (! $deletion || ! $deletion->exportLinkIsValid() || ! $deletion->export_path
            || ! Storage::disk('local')->exists($deletion->export_path)) {
            return redirect("{$frontend}/login?export=expired");
        }

        $deletion->forceFill(['export_downloaded_at' => now()])->save();

        return response()->download(
            Storage::disk('local')->path($deletion->export_path),
            'asistcontrol-'.Str::slug($deletion->company_name).'-datos.zip',
        );
    }
}
