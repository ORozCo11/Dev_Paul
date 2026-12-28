<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VehicleDecommissionPhoto extends Model
{
    protected $fillable = ['vehicle_id', 'file_url'];
}
