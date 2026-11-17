<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Office extends Model{
    use Auditable, BelongsToCompany;

    protected $connection = 'tenant';
    protected $table = 'offices';
    protected $fillable = [
        'name',
        'address',
        'latitude',
        'longitude',
        'geofence_radius',
        'timezone',
        'is_default',
    ];
    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'geofence_radius' => 'integer',
        'is_default' => 'boolean',
    ];

    public function shifts(): HasMany{
        return $this->hasMany(Shift::class, 'office_id');
    }

    public function employees(): HasMany{
        return $this->hasMany(Employee::class, 'office_id');
    }

    public function hasLocation(): bool{
        return $this->latitude !== null && $this->longitude !== null;
    }
}
