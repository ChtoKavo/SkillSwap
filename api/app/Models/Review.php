<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Review extends Model
{
    protected $fillable = [
        'reviewer_id',
        'reviewed_user_id',
        'reviewable_type',
        'reviewable_id',
        'rating',
        'comment',
        'moderation_status',
        'moderation_reason',
        'moderated_by_id',
        'moderated_at',
    ];

    protected $casts = [
        'rating' => 'integer',
        'moderated_at' => 'datetime',
    ];

    public function moderatedBy()
    {
        return $this->belongsTo(User::class, 'moderated_by_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function reviewedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_user_id');
    }

    public function reviewable(): MorphTo
    {
        return $this->morphTo();
    }
}
