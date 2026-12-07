<?php

namespace App\Models;

use App\Enums\AudienceType;
use App\Traits\Auditable;
use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Announcement extends Model{
    use Auditable, BelongsToCompany;

    protected $connection = 'tenant';
    protected $table = 'announcements';
    protected $fillable = [
        'author_user_id',
        'title',
        'body',
        'link_url',
        'image_path',
        'audience_type',
        'audience_ids',
        'show_on_kiosk',
        'kiosk_until',
        'publish_at',
    ];
    protected $casts = [
        'audience_type' => AudienceType::class,
        'audience_ids' => 'array',
        'show_on_kiosk' => 'boolean',
        'kiosk_until' => 'date:Y-m-d',
        'publish_at' => 'datetime',
        'sent_at' => 'datetime',
    ];
    protected array $auditEvents = ['created'];

    public function recipients(): BelongsToMany{
        return $this->belongsToMany(Employee::class, 'announcement_employee', 'announcement_id', 'employee_id')->withPivot('read_at');
    }
}
