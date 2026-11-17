<?php

namespace App\Models;

use App\Enums\AudienceType;
use App\Traits\Auditable;
use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Evento o capacitación: los invitados confirman si asisten desde la app. */
class Event extends Model{
    use Auditable, BelongsToCompany;

    public const GOING = 'going';

    public const NOT_GOING = 'not_going';

    protected $connection = 'tenant';
    protected $table = 'events';
    protected $fillable = [
        'author_user_id',
        'title',
        'description',
        'image_path',
        'location',
        'starts_at',
        'ends_at',
        'audience_type',
        'audience_ids',
    ];
    protected $casts = [
        'audience_type' => AudienceType::class,
        'audience_ids' => 'array',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    public function invitees(): BelongsToMany{
        return $this->belongsToMany(Employee::class, 'event_employee', 'event_id', 'employee_id')
            ->withPivot('response', 'reason', 'responded_at');
    }
}
