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
        'delivered_at','notes','reviewed_by_name',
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

    public function reviewerName(): ?string
    {
        return $this->reviewed_by_name ?? $this->approver?->name;
    }

    public function reviewRemarks(): ?string
    {
        if (self::reviewRemarksNeedVerification($this->status, $this->notes)) {
            return 'Review reason requires verification';
        }

        return filled($this->notes) ? $this->notes : ($this->status === 'pending' ? 'Awaiting manager review.' : null);
    }

    public static function reviewRemarksNeedVerification(string $status, ?string $notes): bool
    {
        $remarks = trim($notes ?? '');
        $decisions = [
            'approved' => 'approv(?:e|ed)|accept(?:ed)?|approval(?:\s+(?:granted|confirmed)|(?=\s*[.!:]?\s*$))',
            'rejected' => 'reject(?:ed|ion)?|den(?:y|ied)|(?:not|never)\s+(?:approved|accepted)|approval\s+(?:(?:was|is)\s+)?(?:denied|withheld)',
            'pending' => 'awaiting\s+(?:manager\s+)?review|approval\s+(?:is\s+)?pending|pending(?:\s+(?:manager\s+)?review|(?=\s*[.!:]?\s*$))',
        ];
        // Check decision statements while allowing references to other approvals in a reason.
        $subject = '(?:(?:the|this)\s+)?delivery(?:\s+(?:was|is|has\s+been))?\s+';
        $start = '(?:^|[.!?;]\s*)(?:(?:status|decision)\s*:\s*|i\s+|'.$subject.')?';
        $qualifier = '(?:(?:already|successfully|officially)\s+)?';

        if ($status === 'rejected' && ($remarks === '' || preg_match('/^'.$start.'(?:'.$decisions['rejected'].')[\s[:punct:]]*$/iu', $remarks))) {
            return true;
        }

        foreach ($decisions as $decision => $pattern) {
            if ($status !== $decision && preg_match('/(?:'.$start.'|\b'.$subject.')'.$qualifier.'(?:'.$pattern.')\b/iu', $remarks)) {
                return true;
            }
        }

        return false;
    }
}
