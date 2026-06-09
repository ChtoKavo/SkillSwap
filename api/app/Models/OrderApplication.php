<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderApplication extends Model
{
    protected $fillable = ['order_id', 'user_id', 'message', 'status'];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
