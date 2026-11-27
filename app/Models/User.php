<?php

namespace App\Models;

use Laravel\Passport\HasApiTokens;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    use SoftDeletes;
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'current_cost_center_id',
        'notification_token',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
    ];

    /**
     * Get all the Cost Centers that are associated to the user
     */
    public function costCenters()
    {
        return $this->belongsToMany(CostCenter::class);
    }

    public function cashflowNotifications()
    {
        return $this->hasMany(\App\Models\CashFlow\CashFlowNotification::class);
    }

    public function generateNotificationToken(): string
    {
        $this->notification_token = \Illuminate\Support\Str::random(60);
        $this->save();
        return $this->notification_token;
    }
}
