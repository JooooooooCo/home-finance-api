<?php

namespace App\Models\CashFlow;

use App\Models\CostCenter;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CashFlowNotification extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'cashflow_notifications';

    protected $fillable = [
        'user_id',
        'cost_center_id',
        'payment_type_id',
        'package_name',
        'app_name',
        'title',
        'text',
        'big_text',
        'sub_text',
        'notification_timestamp',
        'post_time_iso',
        'notification_key',
        'raw_payload',
        'status',
    ];

    protected $casts = [
        'raw_payload' => 'array',
        'notification_timestamp' => 'integer',
        'payment_type_id' => 'integer',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function costCenter()
    {
        return $this->belongsTo(CostCenter::class);
    }

    public function paymentType()
    {
        return $this->belongsTo(\App\Models\Settings\PaymentType::class);
    }
}
