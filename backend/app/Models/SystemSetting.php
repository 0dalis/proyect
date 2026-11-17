<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SystemSetting extends Model{
    protected $connection = 'central';
    protected $table = 'system_settings';
    protected $fillable = [
        'key',
        'value',
    ];
    protected $casts = [
        'value' => 'json',
    ];
    protected $primaryKey = 'key';
    protected $keyType = 'string';
    public $incrementing = false;

    public static function get(string $key, mixed $default = null): mixed{
        return static::query()->find($key)?->value ?? $default;
    }

    public static function put(string $key, mixed $value): void{
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }
}
