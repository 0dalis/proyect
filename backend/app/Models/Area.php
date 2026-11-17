<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Area extends Model{
    use Auditable, BelongsToCompany;

    protected $connection = 'tenant';
    protected $table = 'areas';
    protected $fillable = [
        'name',
        'color',
        'description',
    ];

    public function employees(): HasMany{
        return $this->hasMany(Employee::class, 'area_id');
    }

    public function managers(): BelongsToMany{
        return $this->belongsToMany(Employee::class, 'area_manager', 'area_id', 'employee_id');
    }
}
