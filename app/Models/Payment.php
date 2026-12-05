<?php
namespace App\Models;

use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    protected $fillable = ['sale_id','method','amount','tendered','change_amount','reference_no'];
    protected $casts = [
        'method'        => PaymentMethod::class,
        'amount'        => 'decimal:2',
        'tendered'      => 'decimal:2',
        'change_amount' => 'decimal:2',
    ];

    public function sale() { return $this->belongsTo(Sale::class); }
}
