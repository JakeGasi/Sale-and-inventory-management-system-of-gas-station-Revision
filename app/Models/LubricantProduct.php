<?php
namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;

class LubricantProduct extends Model
{
    use Auditable;

    protected $fillable = [
        'sku','name','brand','category','pack_size','unit_price',
        'cost_price','current_stock','low_stock_threshold','is_active',
    ];
    protected $casts = [
        'unit_price'  => 'decimal:2',
        'cost_price'  => 'decimal:2',
        'current_stock'=> 'integer',
        'low_stock_threshold' => 'integer',
        'is_active'   => 'boolean',
    ];

    public function movements()  { return $this->hasMany(LubricantMovement::class); }
    public function saleItems()  { return $this->hasMany(SaleItem::class); }

    public function isLowStock(): bool {
        return $this->current_stock <= $this->low_stock_threshold;
    }
}
