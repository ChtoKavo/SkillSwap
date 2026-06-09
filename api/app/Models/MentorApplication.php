<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MentorApplication extends Model
{
    protected $fillable = ['user_id', 'diploma_photo', 'categories', 'experience_description', 'status'];

    protected $casts = [
        'categories' => 'array',
    ];

    protected $appends = ['diploma_photo_url'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getDiplomaPhotoUrlAttribute(): ?string
    {
        if (!$this->diploma_photo) {
            return null;
        }

        return str_starts_with($this->diploma_photo, 'http') ? $this->diploma_photo : '/storage/' . ltrim($this->diploma_photo, '/');
    }
}
