<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    protected $fillable = [
        'user_id','action','model_type','model_id','old_values','new_values','ip_address','user_agent',
    ];
    protected $casts = ['old_values' => 'array', 'new_values' => 'array'];

    public function displayValues(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        foreach ($values as $key => $value) {
            $field = strtolower(str_replace(['_', '-'], '', (string) $key));
            if (preg_match('/password|passwd|token|secret|apikey|authorization|credential|privatekey|cardnumber|cvv|cvc/', $field)) {
                $values[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $values[$key] = $this->displayValues($value);
            }
        }

        return $values;
    }

    public function user() { return $this->belongsTo(User::class); }

    public function scopeForModel($q, string $type, $id) {
        return $q->where('model_type', $type)->where('model_id', $id);
    }
}
