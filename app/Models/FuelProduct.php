<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;

class FuelProduct extends Model
{
    use Auditable;

    protected $fillable = ['name', 'product_type'];

    public function tanks()
    {
        return $this->hasMany(FuelTank::class);
    }
}
