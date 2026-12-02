<?php

namespace App\Http\Controllers;

use App\Enums\AudienceType;
use App\Jobs\SendAnnouncementPush;
use App\Models\Announcement;
use App\Traits\functions;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class announcementController extends Controller{
    use functions;

    public function index(Request $request){
        return response()->json(Announcement::query()->withCount([
            'recipients',
            'recipients as read_count' => fn ($query) => $query->whereNotNull('announcement_employee.read_at'),
        ])->latest()->paginate(min(100, max(1, $request->integer('per_page', 25)))));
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

    public function markRead(Request $request, Announcement $announcement){
        $announcement->recipients()->updateExistingPivot($request->user()->employee_id ?? 0, ['read_at' => now()]);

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
            ->where('created_at', '>=', now()->subDays(30))
            ->latest()
            ->select(['id', 'title', 'body', 'link_url', 'image_path', 'created_at']);
    }
}
