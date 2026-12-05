<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TankChart extends Model
{
    protected $fillable = ['fuel_tank_id','mm','liters'];
    protected $casts  = ['mm' => 'integer', 'liters' => 'decimal:2'];

    public function tank() { return $this->belongsTo(FuelTank::class, 'fuel_tank_id'); }
}
