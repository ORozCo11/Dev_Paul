<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VehicleReadinessNote extends Model
{
    protected $fillable = ['vehicle_id', 'user_id', 'note', 'cleared_at'];

    protected $casts = ['cleared_at' => 'datetime'];

    public function author()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
