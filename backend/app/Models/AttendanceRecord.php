<?php

namespace App\Models;

use App\Enums\AttendanceChannel;
use App\Enums\AttendanceStatus;
use App\Enums\AttendanceType;
use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceRecord extends Model{
    use BelongsToCompany;

    protected $connection = 'tenant';
    protected $table = 'attendance_records';
    protected $fillable = [
        'employee_id',
        'office_id',
        'shift_id',
        'work_date',
        'type',
        'recorded_at',
        'channel',
        'status',
        'minutes_late',
        'minutes_early',
        'overtime_minutes',
        'latitude',
        'longitude',
        'accuracy_meters',
        'distance_meters',
        'geofence_skipped',
        'photo_path',
        'device_id',
        'kiosk_id',
        'client_uuid',
        'is_justified',
    ];
    protected $casts = [
        'work_date' => 'date',
        'recorded_at' => 'datetime',
        'type' => AttendanceType::class,
        'channel' => AttendanceChannel::class,
        'status' => AttendanceStatus::class,
        'latitude' => 'float',
        'longitude' => 'float',
        'accuracy_meters' => 'float',
        'distance_meters' => 'float',
        'geofence_skipped' => 'boolean',
        'is_justified' => 'boolean',
        'overtime_minutes' => 'integer',
    ];

    public function employee(): BelongsTo{
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function office(): BelongsTo{
        return $this->belongsTo(Office::class, 'office_id');
    }

    public function shift(): BelongsTo{
        return $this->belongsTo(Shift::class, 'shift_id');
    }
}
