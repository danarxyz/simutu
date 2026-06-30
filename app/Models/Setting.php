<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SettingKey;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

#[Fillable(['key', 'value', 'description', 'updated_by'])]
class Setting extends Model
{
    use LogsActivity;

    protected static function boot(): void
    {
        parent::boot();

        $flush = function (self $setting) {
            $key = SettingKey::tryFrom($setting->key);
            if ($key !== null) {
                cache()->forget($key->cacheKey());
            }
        };

        static::saved($flush);
        static::deleted($flush);
    }

    public static function get(SettingKey $key): mixed
    {
        return cache()->remember($key->cacheKey(), now()->addHour(), function () use ($key) {
            $raw = self::where('key', $key->value)->value('value');

            if ($raw === null) {
                return $key->default();
            }

            return match(true) {
                is_int($key->default())  => (int) $raw,
                is_bool($key->default()) => $raw === '1',
                default                  => $raw,
            };
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('config')->logAll()->logOnlyDirty();
    }

    public function tapActivity(\Spatie\Activitylog\Models\Activity $activity, string $_eventName): void
    {
        $attributes = $activity->properties->get('attributes', []);
        $attributes['kunci_pengaturan'] = $this->key;
        $activity->properties = $activity->properties
            ->put('attributes', $attributes)
            ->put('subject_label', $this->description);
    }
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by')->withTrashed();
    }
}
