<?php

namespace App\Http\Controllers;

use App\Enums\AudienceType;
use App\Jobs\SendAnnouncementPush;
use App\Models\Announcement;
use App\Models\PanelNotification;
use App\Traits\functions;
use App\Tenancy\TenantManager;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class announcementController extends Controller{
    use functions;

    /** Lista por fecha de creación (?from=&to= en días de la empresa) y KPIs de todos los avisos. */
    public function index(Request $request){
        $request->validate(self::rangeRules());
        $readCount = ['recipients as read_count' => fn ($query) => $query->whereNotNull('announcement_employee.read_at')];

        $page = $this->inRange(Announcement::query(), 'created_at', $request)
            ->withCount(['recipients', ...$readCount])
            ->latest()
            ->paginate(min(100, max(1, $request->integer('per_page', 25))));

        // Los KPIs no dependen del filtro: "Programados" y "este mes" son de toda la empresa
        $tz = $this->companyTimezone();
        $sent = Announcement::query()->where(fn ($q) => $q->whereNull('publish_at')->orWhere('publish_at', '<=', now()));
        $totals = (clone $sent)->withCount(['recipients', ...$readCount])->get(['id']);
        $recipients = $totals->sum('recipients_count');

        return response()->json([...$page->toArray(), 'stats' => [
            'sent_this_month' => (clone $sent)->where('created_at', '>=', now($tz)->startOfMonth()->utc())->count(),
            // Para la tendencia contra el mes pasado
            'sent_last_month' => (clone $sent)->whereBetween('created_at', [now($tz)->subMonthNoOverflow()->startOfMonth()->utc(), now($tz)->startOfMonth()->utc()])->count(),
            'scheduled' => Announcement::query()->where('publish_at', '>', now())->count(),
            'read_rate' => $recipients ? (int) round($totals->sum('read_count') / $recipients * 100) : null,
            // % de lectura de los últimos 8 avisos, del más viejo al más nuevo. Sin los de las
            // últimas 24 h: recién enviados casi nadie los ha abierto y la línea caería sin razón
            'read_trend' => (clone $sent)
                ->whereRaw('COALESCE(publish_at, created_at) <= ?', [now()->subDay()])
                ->has('recipients')
                ->withCount(['recipients', ...$readCount])
                ->orderByRaw('COALESCE(publish_at, created_at) DESC')
                ->limit(8)
                ->get(['id'])
                ->reverse()
                ->map(fn (Announcement $a) => (int) round($a->read_count / $a->recipients_count * 100))
                ->values(),
        ]]);
    }

    public function store(Request $request){
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:5000'],
            'link_url' => ['nullable', 'url', 'max:500'],
            'audience_type' => ['required', Rule::enum(AudienceType::class)],
            'audience_ids' => ['exclude_if:audience_type,all', 'required', 'array', 'min:1'],
            'audience_ids.*' => ['required'],
            'show_on_kiosk' => ['boolean'],
            'publish_at' => ['nullable', 'date', 'after:now'],
        ]);

        // En el kiosko se ve hasta una fecha obligatoria: desde que se publica y máximo 6 meses
        $firstDay = max(now($this->companyTimezone())->toDateString(), substr((string) ($data['publish_at'] ?? ''), 0, 10));
        $data += $request->validate([
            'kiosk_until' => $request->boolean('show_on_kiosk')
                ? ['required', 'date_format:Y-m-d', 'after_or_equal:'.$firstDay, 'before_or_equal:'.Carbon::parse($firstDay)->addMonthsNoOverflow(6)->toDateString()]
                : ['exclude'],
        ], [
            'kiosk_until.required' => 'Elige hasta qué día se muestra en el kiosko.',
            'kiosk_until.after_or_equal' => 'Debe ser a partir del día en que se publica.',
            'kiosk_until.before_or_equal' => 'Máximo 6 meses en el kiosko.',
        ]);

        $announcement = Announcement::query()->create([...$data, 'author_user_id' => $request->user()->id]);

        // Empleados activos que reciben el aviso según su audiencia
        $employeeIds = $this->audienceEmployeeIds($announcement->audience_type, $announcement->audience_ids ?? [], $request->user()->company_id);

        $announcement->recipients()->attach($employeeIds);

        SendAnnouncementPush::dispatch($announcement->company_id, $announcement->id)
            ->delay($announcement->publish_at);

        return response()->json([...$announcement->toArray(), 'recipients_count' => count($employeeIds)], 201);
    }

    // Bandeja de notificaciones del empleado en la app
    public function inbox(Request $request){
        $employee = $request->user()->employee();

        if (! $employee) {
            return response()->json(['data' => []]);
        }

        return response()->json(
            $employee->announcements()
                ->where(fn ($query) => $query->whereNull('publish_at')->orWhere('publish_at', '<=', now()))
                ->latest()
                ->paginate(25)
        );
    }

    /** Un aviso de mi bandeja (al tocar su notificación): solo si me llegó y ya se publicó. */
    public function showMine(Request $request, Announcement $announcement){
        $mine = $request->user()->employee()?->announcements()
            ->whereKey($announcement->id)
            ->where(fn ($query) => $query->whereNull('publish_at')->orWhere('publish_at', '<=', now()))
            ->first(['announcements.id', 'title', 'body', 'link_url', 'publish_at', 'announcements.created_at']);

        abort_unless($mine, 404, 'Este aviso ya no está disponible.');

        return response()->json([...$mine->only(['id', 'title', 'body', 'link_url', 'publish_at', 'created_at']), 'read_at' => $mine->pivot->read_at]);
    }

    public function markRead(Request $request, Announcement $announcement){
        $announcement->recipients()->updateExistingPivot($request->user()->employee_id ?? 0, ['read_at' => now()]);
        // Leído en la app también deja de contar en la campana
        PanelNotification::query()->for($request->user())->unread()
            ->where('subject_type', 'announcement')->where('subject_id', $announcement->id)
            ->update(['read_at' => now()]);

        return response()->json(['message' => 'Leída.']);
    }

    // "Noticias empresa": lo que también se muestra en el kiosko
    public function news(){
        return response()->json(self::newsQuery()->limit(20)->get());
    }

    // También la usa kioskTerminalController@news (con límite 10)
    public static function newsQuery(){
        return Announcement::query()
            ->where('show_on_kiosk', true)
            ->where(fn ($query) => $query->whereNull('publish_at')->orWhere('publish_at', '<=', now()))
            ->whereDate('kiosk_until', '>=', now(app(TenantManager::class)->currentOrFail()->timezone ?: config('app.timezone'))->toDateString())
            ->latest()
            ->select(['id', 'title', 'body', 'link_url', 'image_path', 'kiosk_until', 'created_at']);
    }
}
