<?php

namespace Tests\Feature;

use App\Models\CostCenter;
use App\Models\Settings\PaymentType;
use App\Models\Settings\NotificationAppMapping;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class NotificationAppMappingTest extends TestCase
{
    use DatabaseTransactions;

    private $user;
    private $costCenter;
    private $paymentType;

    protected function setUp(): void
    {
        parent::setUp();

        $this->costCenter = CostCenter::create(['name' => 'Test Cost Center']);
        $this->user = User::factory()->create([
            'current_cost_center_id' => $this->costCenter->id,
            'notification_token' => 'token_mapping_test_123',
        ]);
        $this->user->costCenters()->attach($this->costCenter->id);
        $this->user->tenant_id = $this->costCenter->id;
        \Illuminate\Support\Facades\Auth::setUser($this->user);

        $this->paymentType = PaymentType::create([
            'name' => 'NUBANK CARTÃO',
            'cost_center_id' => $this->costCenter->id,
        ]);
    }

    public function test_can_create_notification_app_mapping()
    {
        $payload = [
            'package_name' => 'com.nu.bank',
            'app_name' => 'Nubank',
            'payment_type_id' => $this->paymentType->id,
            'keywords' => 'crédito,compra aprovada',
            'is_active' => true,
        ];

        $response = $this->actingAs($this->user, 'api')
            ->withHeaders(['X-Tenant-ID' => $this->costCenter->id])
            ->postJson('/api/settings/notification-app-mapping', $payload);

        $response->assertStatus(200);
        $response->assertJson([
            'error' => false,
            'data' => [
                'package_name' => 'com.nu.bank',
                'app_name' => 'Nubank',
                'payment_type_id' => $this->paymentType->id,
            ],
        ]);

        $this->assertDatabaseHas('notification_app_mappings', [
            'package_name' => 'com.nu.bank',
            'payment_type_id' => $this->paymentType->id,
            'cost_center_id' => $this->costCenter->id,
        ]);
    }

    public function test_notification_auto_associates_with_mapped_payment_type()
    {
        // 1. Create mapping
        NotificationAppMapping::create([
            'cost_center_id' => $this->costCenter->id,
            'user_id' => $this->user->id,
            'package_name' => 'com.nu.bank',
            'app_name' => 'Nubank',
            'payment_type_id' => $this->paymentType->id,
            'is_active' => true,
        ]);

        // 2. Send notification from that app
        $payload = [
            'packageName' => 'com.nu.bank',
            'appName' => 'Nubank',
            'title' => 'Compra no cartão Nubank',
            'text' => 'Você realizou uma compra de R$ 75,00',
            'timestamp' => 1728148800000,
        ];

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->notification_token,
        ])->postJson('/api/cashflow/notifications', $payload);

        $response->assertStatus(200);
        $response->assertJson([
            'error' => false,
            'data' => [
                'package_name' => 'com.nu.bank',
                'payment_type_id' => $this->paymentType->id,
            ],
        ]);

        $this->assertDatabaseHas('cashflow_notifications', [
            'user_id' => $this->user->id,
            'package_name' => 'com.nu.bank',
            'payment_type_id' => $this->paymentType->id,
        ]);
    }
}
