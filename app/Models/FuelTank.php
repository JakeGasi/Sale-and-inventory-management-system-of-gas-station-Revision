<?php
namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;

class FuelTank extends Model
{
    use Auditable;

    protected $fillable = [
        'code','name','product_type','capacity_liters','current_liters',
        'low_stock_threshold','price_per_liter','is_active',
    ];
    protected $casts = [
        'capacity_liters'     => 'decimal:2',
        'current_liters'      => 'decimal:2',
        'low_stock_threshold' => 'decimal:2',
        'price_per_liter'     => 'decimal:4',
        'is_active'           => 'boolean',
    ];

    public function fuelProduct() { return $this->belongsTo(FuelProduct::class); }
    public function charts()      { return $this->hasMany(TankChart::class); }
    public function dipReadings() { return $this->hasMany(DipReading::class); }
    public function latestDip() { return $this->hasOne(DipReading::class)->ofMany(['recorded_at' => 'max', 'id' => 'max']); }
    public function deliveries()  { return $this->hasMany(Delivery::class); }
    public function saleItems()   { return $this->hasMany(SaleItem::class); }

    public function isLowStock(): bool {
        return (float) $this->current_liters <= (float) $this->low_stock_threshold;
    }
}
