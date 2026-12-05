<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, HasRoles;

    protected $fillable = [
        'employee_id',
        'name',
        'email',
        'phone',
        'password',
        'shift_slot',
        'is_active',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token'
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'last_login_at'     => 'datetime',
        'is_active'         => 'boolean',
        'password'          => 'hashed',
    ];

    // Relationships
    public function openedShifts()  { return $this->hasMany(Shift::class, 'opened_by'); }
    public function closedShifts()  { return $this->hasMany(Shift::class, 'closed_by'); }
    public function sales()         { return $this->hasMany(Sale::class, 'cashier_id'); }
    public function dipReadings()   { return $this->hasMany(DipReading::class, 'recorded_by'); }
    public function auditLogs()     { return $this->hasMany(AuditLog::class); }
}
