<?php

namespace App\Models;

use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Traits\Auditable;
use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeRequest extends Model{
    use Auditable, BelongsToCompany;

    protected $connection = 'tenant';
    protected $table = 'employee_requests';
    protected $fillable = [
        'employee_id',
        'type',
        'starts_on',
        'ends_on',
        'expected_time',
        'reason',
        'attendance_record_id',
    ];
    protected $casts = [
        'type' => RequestType::class,
        'status' => RequestStatus::class,
        'starts_on' => 'date:Y-m-d',
        'ends_on' => 'date:Y-m-d',
        'reviewed_at' => 'datetime',
    ];
    protected array $auditEvents = ['created'];

    public function employee(): BelongsTo{
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function attendanceRecord(): BelongsTo{
        return $this->belongsTo(AttendanceRecord::class, 'attendance_record_id');
    }
}
