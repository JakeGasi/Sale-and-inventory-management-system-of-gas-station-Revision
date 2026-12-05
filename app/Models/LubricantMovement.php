<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LubricantMovement extends Model
{
    protected $fillable = [
        'lubricant_product_id','movement_type','qty','reference_type',
        'reference_id','user_id','notes',
    ];
    protected $casts = ['qty' => 'integer'];

    public function product() { return $this->belongsTo(LubricantProduct::class, 'lubricant_product_id'); }
    public function user()    { return $this->belongsTo(User::class); }
}
