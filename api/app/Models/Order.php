<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Order extends Model
{
    protected $fillable = ['client_id', 'freelancer_id', 'title', 'description', 'direction', 'budget', 'deadline', 'status', 'attachments', 'is_deleted'];

    protected $casts = [
        'budget' => 'decimal:2',
        'deadline' => 'date',
        'attachments' => 'array',
        'is_deleted' => 'boolean',
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'client_id');
    }

    public function freelancer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'freelancer_id');
    }

    public function applications()
    {
        return $this->hasMany(OrderApplication::class);
    }

    public function selectedApplication()
    {
        return $this->belongsTo(OrderApplication::class, 'selected_application_id');
    }

}

