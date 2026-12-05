<?php
namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;

class Sale extends Model
{
    use Auditable;

    protected $fillable = [
        'receipt_no','shift_id','cashier_id','subtotal','discount_total','total',
        'payment_status','status','voided_by','voided_at','void_reason','notes',
    ];
    protected $casts = [
        'subtotal'       => 'decimal:2',
        'discount_total' => 'decimal:2',
        'total'          => 'decimal:2',
        'voided_at'      => 'datetime',
    ];

    public function shift()   { return $this->belongsTo(Shift::class); }
    public function cashier() { return $this->belongsTo(User::class, 'cashier_id'); }
    public function items()   { return $this->hasMany(SaleItem::class); }
    public function payments(){ return $this->hasMany(Payment::class); }
    public function voider()  { return $this->belongsTo(User::class, 'voided_by'); }

    public function scopeCompleted($q) { return $q->where('status', 'completed'); }

    public function cashPortion(): float {
        return (float) $this->payments->where('method', 'cash')->sum('amount');
    }
}
