<?php
namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;

class CashDeposit extends Model
{
    use Auditable;

    protected $fillable = ['shift_id','bank_name','reference_no','amount','deposited_by','deposited_at'];
    protected $casts  = ['amount' => 'decimal:2', 'deposited_at' => 'datetime'];

    public function shift()     { return $this->belongsTo(Shift::class); }
    public function depositedBy(){ return $this->belongsTo(User::class, 'deposited_by'); }
}
