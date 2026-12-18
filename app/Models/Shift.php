<?php
namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;

class Shift extends Model
{
    use Auditable;

    public const ACTIVE_SHIFT_MESSAGE = 'An active shift already exists. Please close it before opening a new shift.';

    protected $fillable = [
        'shift_code','shift_date','slot','opened_by','closed_by',
        'opened_at','closed_at','opening_cash','expected_cash',
        'physical_cash','cash_variance','status','notes',
    ];
    protected $casts = [
        'shift_date'    => 'date',
        'opened_at'     => 'datetime',
        'closed_at'     => 'datetime',
        'opening_cash'  => 'decimal:2',
        'expected_cash' => 'decimal:2',
        'physical_cash' => 'decimal:2',
        'cash_variance' => 'decimal:2',
    ];

    public function opener()     { return $this->belongsTo(User::class, 'opened_by'); }
    public function closer()     { return $this->belongsTo(User::class, 'closed_by'); }
    public function sales()      { return $this->hasMany(Sale::class); }
    public function dipReadings(){ return $this->hasMany(DipReading::class); }
    public function deliveries() { return $this->hasMany(Delivery::class); }
    public function variances()  { return $this->hasMany(Variance::class); }
    public function deposits()   { return $this->hasMany(CashDeposit::class); }

    public function scopeOpen($q) { return $q->where('status', 'open'); }

    public function recordClosing(array $values): void
    {
        $before = $this->getRawOriginal();
        $this->fill($values)->saveQuietly();
        self::writeAudit($this, 'closed', $before, $this->getChanges());
    }

    public static function current(): ?self {
        return static::where('status', 'open')->latest('opened_at')->first();
    }
}
