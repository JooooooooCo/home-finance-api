<?php

namespace App\Models\Settings;

use App\Models\CostCenter;
use App\Models\User;
use App\Traits\TenantAttributeTrait;
use App\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class NotificationAppMapping extends Model
{
    use HasFactory, SoftDeletes, TenantAttributeTrait, TenantScoped;

    protected $table = 'notification_app_mappings';

    protected $fillable = [
        'cost_center_id',
        'user_id',
        'package_name',
        'app_name',
        'payment_type_id',
        'keywords',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'payment_type_id' => 'integer',
        'cost_center_id' => 'integer',
    ];

    public function paymentType()
    {
        return $this->belongsTo(PaymentType::class);
    }

    public function costCenter()
    {
        return $this->belongsTo(CostCenter::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
