<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/** Program-wide rules that Administrators can change (key/value, cached). */
class SystemSetting extends Model
{
    protected $table = 'system_settings';

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    public static function get(string $key, mixed $default = null): mixed
    {
        try {
            $value = Cache::rememberForever('system-setting:'.$key, function () use ($key) {
                return Schema::hasTable('system_settings') ? static::query()->whereKey($key)->value('value') : null;
            });
        } catch (Throwable $e) {
            report($e);

            return $default;
        }

        return $value ?? $default;
    }

    public static function put(string $key, mixed $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value === null ? null : (string) $value]);
        Cache::forget('system-setting:'.$key);
    }
}
