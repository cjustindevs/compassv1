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

    /** Stored when a key has no row, so an unset rule is not looked up again on every read. */
    private const ABSENT = '__compass_absent__';

    public static function get(string $key, mixed $default = null): mixed
    {
        try {
            // memo() keeps the value for the rest of this request or queued job, so a rule read
            // inside a loop costs one lookup.
            $value = Cache::memo()->rememberForever('system-setting:'.$key, function () use ($key) {
                $stored = Schema::hasTable('system_settings') ? static::query()->whereKey($key)->value('value') : null;

                return $stored ?? self::ABSENT;
            });
        } catch (Throwable $e) {
            report($e);

            return $default;
        }

        return $value === self::ABSENT || $value === null ? $default : $value;
    }

    public static function put(string $key, mixed $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value === null ? null : (string) $value]);
        Cache::memo()->forget('system-setting:'.$key);
    }
}
