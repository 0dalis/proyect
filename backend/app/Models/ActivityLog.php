<?php

namespace App\Models;

use App\Traits\BelongsToCompany;
use App\Traits\functions;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class ActivityLog extends Model{
    use BelongsToCompany;

    public const UPDATED_AT = null;

    protected $connection = 'tenant';
    protected $table = 'activity_logs';
    protected $fillable = [
        'user_id',
        'user_name',
        'action',
        'subject_type',
        'subject_id',
        'subject_label',
        'employee_id',
        'description',
        'changes',
        'user_agent',
    ];
    protected $appends = ['employee_public_id'];
    protected $casts = [
        'changes' => 'array',
        'created_at' => 'datetime',
    ];

    // Token cifrado del empleado para enlazarlo sin exponer su id
    protected function employeePublicId(): Attribute{
        return Attribute::make(
            get: fn (): ?string => $this->employee_id ? (new class { use functions; })->encryptedIdEncode((string) $this->employee_id) : null,
        );
    }
}
