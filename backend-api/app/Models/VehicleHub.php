<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBarangay;
use App\Models\Concerns\NormalizesColumns;
use Illuminate\Database\Eloquent\Model;

class VehicleHub extends Model
{
    use NormalizesColumns;
    use BelongsToBarangay;

    protected $primaryKey = 'hub_id';

    protected $fillable = [
        'hub_key',
        'name',
        'label',
        'lat',
        'lng',
        'match_names',
        'is_default',
        'is_hidden',
        'created_by',
        'barangay_id',
    ];

    protected $casts = [
        'is_default' => 'boolean',
        'is_hidden' => 'boolean',
        'lat' => 'float',
        'lng' => 'float',
    ];

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected function childTables(): array
    {
        return ['match_names' => ['table' => 'vehicle_hub_aliases', 'fk' => 'hub_id', 'kind' => 'scalar', 'value' => 'alias']];
    }
}
