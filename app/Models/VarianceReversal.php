<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VarianceReversal extends Model
{
    protected $primaryKey = 'variance_id';

    public $incrementing = false;

    public const UPDATED_AT = null;

    protected $fillable = ['replacement_id', 'user_id', 'action', 'reason'];

    public function actor() { return $this->belongsTo(User::class, 'user_id'); }
}
