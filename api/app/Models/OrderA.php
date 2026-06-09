<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

use App\Models\Order;
use App\Models\User;

class OrderA extends Model
{
    protected $table = 'ordersa';
    protected $fillable = ['client_id', 'title', 'description', 'direction', 'budget', 'deadline', 'status', 'attachments'];

    protected $casts = [
        'budget' => 'decimal:2',
        'deadline' => 'date',
        'attachments' => 'array',
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'client_id');
    }

    public function order()
    {
        return $this->hasOne(Order::class, 'ordersa_id');
    }
}
