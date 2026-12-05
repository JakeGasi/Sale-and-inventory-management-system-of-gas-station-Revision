<?php
namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;

class Delivery extends Model
{
    use Auditable;

    protected $fillable = [
        'delivery_no','shift_id','fuel_tank_id','supplier','po_number','invoice_number',
        'invoice_liters','pre_dip_mm','post_dip_mm','pre_liters','post_liters',
        'computed_liters','variance_liters','status','approved_by','approved_at',
        'delivered_at','notes',
    ];
    protected $casts = [
        'invoice_liters'   => 'decimal:2',
        'pre_liters'       => 'decimal:2',
        'post_liters'      => 'decimal:2',
        'computed_liters'  => 'decimal:2',
        'variance_liters'  => 'decimal:2',
        'measurement_details' => 'array',
        'approved_at'      => 'datetime',
        'delivered_at'     => 'datetime',
    ];

    public function shift()    { return $this->belongsTo(Shift::class); }
    public function tank()     { return $this->belongsTo(FuelTank::class, 'fuel_tank_id'); }
    public function approver() { return $this->belongsTo(User::class, 'approved_by'); }

    public function receivedLiters(): ?string
    {
        return $this->measurement_details['received_liters'] ?? null;
    }
}
