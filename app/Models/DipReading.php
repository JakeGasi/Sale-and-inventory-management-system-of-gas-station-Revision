<?php
namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;

class DipReading extends Model
{
    use Auditable;

    protected $fillable = [
        'shift_id','fuel_tank_id','reading_type','dip_mm','liters','recorded_by','recorded_at','notes',
    ];
    protected $casts = [
        'dip_mm'      => 'integer',
        'liters'      => 'decimal:2',
        'recorded_at' => 'datetime',
    ];

    public function shift()    { return $this->belongsTo(Shift::class); }
    public function tank()     { return $this->belongsTo(FuelTank::class, 'fuel_tank_id'); }
    public function recordedBy(){ return $this->belongsTo(User::class, 'recorded_by'); }
}
