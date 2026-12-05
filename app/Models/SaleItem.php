<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SaleItem extends Model
{
    protected $fillable = [
        'sale_id','item_type','fuel_tank_id','lubricant_product_id',
        'description','qty','unit','unit_price','discount','line_total',
    ];
    protected $casts = [
        'qty'        => 'decimal:2',
        'unit_price' => 'decimal:4',
        'discount'   => 'decimal:2',
        'line_total' => 'decimal:2',
    ];

    public function sale()    { return $this->belongsTo(Sale::class); }
    public function tank()    { return $this->belongsTo(FuelTank::class, 'fuel_tank_id'); }
    public function product() { return $this->belongsTo(LubricantProduct::class, 'lubricant_product_id'); }
}
