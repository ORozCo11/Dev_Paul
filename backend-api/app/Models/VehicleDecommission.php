<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Decommission proposal and decision for one vehicle (3NF split of vehicles). */
class VehicleDecommission extends Model
{
    protected $table = 'vehicle_decommissions';
    protected $primaryKey = 'vehicle_id';
    public $incrementing = false;
    public $timestamps = false;
    protected $guarded = [];
}
