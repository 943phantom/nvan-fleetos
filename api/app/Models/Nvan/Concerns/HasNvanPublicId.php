<?php

namespace App\Models\Nvan\Concerns;

use Illuminate\Support\Str;

trait HasNvanPublicId
{
    /**
     * Boot UUID and public_id auto-generation for NVAN models.
     */
    protected static function bootHasNvanPublicId(): void
    {
        static::creating(function ($model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }

            if (empty($model->public_id)) {
                $prefix = property_exists($model, 'publicIdPrefix') ? $model->publicIdPrefix : 'nvan';
                $model->public_id = $prefix . '_' . Str::lower(Str::random(12));
            }
        });
    }
}
