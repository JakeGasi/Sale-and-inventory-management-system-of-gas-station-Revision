<?php
namespace App\Models;

use App\Enums\VarianceType;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;

class Variance extends Model
{
    use Auditable;

    protected $fillable = [
        'shift_id','variance_type','fuel_tank_id','lubricant_product_id',
        'expected_value','actual_value','variance_value','threshold',
        'is_flagged','status','approved_by','approved_at','notes',
    ];
    protected $casts = [
        'variance_type'  => VarianceType::class,
        'expected_value' => 'decimal:2',
        'actual_value'   => 'decimal:2',
        'variance_value' => 'decimal:2',
        'threshold'      => 'decimal:2',
        'is_flagged'     => 'boolean',
        'approved_at'    => 'datetime',
    ];

    public function shift()    { return $this->belongsTo(Shift::class); }
    public function tank()     { return $this->belongsTo(FuelTank::class, 'fuel_tank_id'); }
    public function product()  { return $this->belongsTo(LubricantProduct::class, 'lubricant_product_id'); }
    public function approver() { return $this->belongsTo(User::class, 'approved_by'); }
    public function reversal() { return $this->hasOne(VarianceReversal::class); }
    public function precedingReversal() { return $this->hasOne(VarianceReversal::class, 'replacement_id'); }
}
