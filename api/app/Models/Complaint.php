<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Complaint extends Model
{
    protected $fillable = ['complainant_id', 'accused_id', 'type', 'description', 'status', 'resolution_notes'];

    public function complainant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'complainant_id');
    }

    public function accused(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accused_id');
    }

    public function warnings(): HasMany
    {
        return $this->hasMany(Warning::class);
    }
}
