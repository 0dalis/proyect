<?php

namespace App\Http\Controllers;

use App\Enums\AudienceType;
use App\Enums\Role;
use App\Models\Event;
use App\Models\PanelNotification;
use App\Tenancy\TenantManager;
use App\Traits\functions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Eventos y capacitaciones: RH los crea en el panel (permiso
 * announcements.send) y los invitados confirman desde la app.
 */
class eventController extends Controller{
    use functions;

    // ---------- Panel ----------

    /** ?from=&to= (días de la empresa) filtran por la fecha del evento, no por cuándo se creó. */
    public function index(Request $request): JsonResponse{
        $request->validate(self::rangeRules());
        $events = $this->inRange(Event::query(), 'starts_at', $request)
            ->withCount([
                'invitees',
                'invitees as going_count' => fn ($q) => $q->where('event_employee.response', Event::GOING),
                'invitees as not_going_count' => fn ($q) => $q->where('event_employee.response', Event::NOT_GOING),
            ])
            ->latest('starts_at')
            ->paginate(min(100, max(1, $request->integer('per_page', 25))));

        $events->getCollection()->each(fn (Event $event) => $event->setAttribute('image_url', $this->eventImageUrl($event)));

        return response()->json($events);
    }

    /** Invitados con su respuesta, para ver quién confirmó. */
    public function show(Event $event): JsonResponse{
        $event->load(['invitees' => fn ($q) => $q->select('employees.id', 'first_name', 'last_name', 'employee_code', 'area_id')->orderBy('first_name')]);

        return response()->json([
            ...$event->toArray(),
            'image_url' => $this->eventImageUrl($event),
            'invitees' => $event->invitees->map(fn ($e) => [
                'id' => $e->id,
                'name' => $e->fullName(),
                'employee_code' => $e->employee_code,
                'response' => $e->pivot->response,
                'reason' => $e->pivot->reason,
                'responded_at' => $e->pivot->responded_at,
            ]),
        ]);
    }

    public function store(Request $request): JsonResponse{
        $data = $this->validated($request);
        $companyId = app(TenantManager::class)->currentOrFail()->id;

        unset($data['image']);
        $event = Event::query()->create([...$data, 'author_user_id' => $request->user()->id]);
        if ($request->hasFile('image')) {
            $event->forceFill(['image_path' => $this->storeImage($request->file('image'), $companyId, 'events')])->save();
        }

        $employeeIds = $this->audienceEmployeeIds($event->audience_type, $event->audience_ids ?? [], $request->user()->company_id);
        $event->invitees()->attach($employeeIds);
        $this->notifyEventPublished($event, $employeeIds);

        $this->logActivity('created', $event, "Creó el evento {$event->title}");

        return response()->json([...$event->toArray(), 'invitees_count' => count($employeeIds)], 201);
    }

    /** Edita los datos; la audiencia no cambia para no perder las respuestas. */
    public function update(Request $request, Event $event): JsonResponse{
        $data = $this->validated($request, $event);
        unset($data['image'], $data['audience_type'], $data['audience_ids']);

        $event->update($data);
        if ($request->hasFile('image')) {
            $companyId = app(TenantManager::class)->currentOrFail()->id;
            $event->forceFill(['image_path' => $this->storeImage($request->file('image'), $companyId, 'events', $event->image_path)])->save();
        }

        return response()->json($event);
    }

    public function destroy(Event $event): JsonResponse{
        $this->deleteImage($event->image_path);
        $this->logActivity('deleted', $event, "Eliminó el evento {$event->title}");
        $event->delete();

        return response()->json(status: 204);
    }

    public function image(Event $event){
        return $this->imageResponse($event->image_path) ?? abort(404);
    }

    // ---------- App ----------

    /** Eventos a los que está invitado: próximos primero, luego los pasados recientes. */
    public function mine(Request $request): JsonResponse{
        $employee = $request->user()->employee();
        if (! $employee) {
            return response()->json(['data' => []]);
        }

        $events = $employee->events()
            ->where('starts_at', '>=', now()->subDays(30))
            ->orderBy('starts_at')
            ->get()
            ->map(fn (Event $event) => $this->present($event));

        return response()->json(['data' => $events->sortBy(fn ($e) => [$e['is_past'], $e['is_past'] ? -strtotime($e['starts_at']) : strtotime($e['starts_at'])])->values()]);
    }

    public function respond(Request $request, Event $event): JsonResponse{
        $employee = $request->user()->employee() ?? abort(404);
        $invited = $event->invitees()->whereKey($employee->id)->exists();
        abort_unless($invited, 404);

        $data = $request->validate([
            'response' => ['required', Rule::in([Event::GOING, Event::NOT_GOING])],
            'reason' => ['nullable', 'required_if:response,'.Event::NOT_GOING, 'string', 'max:300'],
        ], [
            'reason.required_if' => 'Cuéntanos por qué no puedes asistir.',
        ]);

        if (($event->ends_at ?? $event->starts_at)->isPast()) {
            throw ValidationException::withMessages(['response' => 'Este evento ya pasó.']);
        }

        $event->invitees()->updateExistingPivot($employee->id, [
            'response' => $data['response'],
            'reason' => $data['response'] === Event::NOT_GOING ? $data['reason'] : null,
            'responded_at' => now(),
        ]);

        return response()->json($this->present($employee->events()->whereKey($event->id)->firstOrFail()));
    }

    // ---------- Ayudas ----------

    private function present(Event $event): array{
        return [
            'id' => $event->id,
            'title' => $event->title,
            'description' => $event->description,
            'location' => $event->location,
            'image_url' => $this->eventImageUrl($event),
            'starts_at' => $event->starts_at->toIso8601String(),
            'ends_at' => $event->ends_at?->toIso8601String(),
            'is_past' => ($event->ends_at ?? $event->starts_at)->isPast(),
            'response' => $event->pivot?->response,
            'reason' => $event->pivot?->reason,
        ];
    }

    private function eventImageUrl(Event $event): ?string{
        return $this->imageUrl('web.eventos.imagen', $event->image_path, ['event' => $event->id]);
    }

    private function validated(Request $request, ?Event $event = null): array{
        $required = $event ? 'sometimes' : 'required';

        return $request->validate([
            'title' => [$required, 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'location' => ['nullable', 'string', 'max:200'],
            'starts_at' => [$required, 'date', $event ? 'nullable' : 'after:now'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'audience_type' => [$event ? 'sometimes' : 'required', Rule::enum(AudienceType::class)],
            'audience_ids' => ['exclude_if:audience_type,all', $event ? 'sometimes' : 'required', 'array', 'min:1'],
            'audience_ids.*' => ['required'],
            'image' => ['nullable', 'image', 'max:4096'],
        ], [
            'starts_at.after' => 'El evento debe ser en el futuro.',
        ]);
    }

    /** Campana de los invitados (empleados y gerentes). */
    private function notifyEventPublished(Event $event, array $employeeIds): void{
        foreach ($this->notifyUsersOf($employeeIds) as $user) {
            if (! in_array($user->primaryRole(), [Role::Manager, Role::Employee], true)) {
                continue;
            }

            $this->notifySend($user, PanelNotification::EVENT, 'Nuevo evento: '.$event->title, [
                'body' => $event->starts_at->setTimezone(app(TenantManager::class)->currentOrFail()->timezone ?? config('app.timezone'))->translatedFormat('d \d\e F, H:i')
                    .($event->location ? ' · '.$event->location : '')
                    .($event->description ? ' · '.Str::limit($event->description, 120) : ''),
                'link' => '/panel/notificaciones',
                'subject_type' => 'event',
                'subject_id' => $event->id,
            ]);
        }
    }
}
