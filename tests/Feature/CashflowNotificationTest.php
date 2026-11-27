<?php

namespace Tests\Feature;

use App\Models\CostCenter;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class CashflowNotificationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_cannot_post_notification_without_token()
    {
        $response = $this->postJson('/api/cashflow/notifications', [
            'packageName' => 'com.nu.bank',
            'appName' => 'Nubank',
            'title' => 'Pix recebido',
            'text' => 'R$ 50,00',
            'timestamp' => 1728148800000,
        ]);

        $response->assertStatus(401);
        $response->assertJson([
            'error' => true,
        ]);
    }

    public function test_cannot_post_notification_with_invalid_token()
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer invalid_random_token_123',
        ])->postJson('/api/cashflow/notifications', [
            'packageName' => 'com.nu.bank',
            'appName' => 'Nubank',
            'title' => 'Pix recebido',
            'text' => 'R$ 50,00',
            'timestamp' => 1728148800000,
        ]);

        $response->assertStatus(401);
        $response->assertJson([
            'error' => true,
        ]);
    }

    public function test_validation_fails_when_missing_required_fields()
    {
        $user = User::factory()->create([
            'notification_token' => 'valid_test_token_1234567890',
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $user->notification_token,
        ])->postJson('/api/cashflow/notifications', [
            'title' => 'Pix recebido',
            // Missing packageName, appName, timestamp
        ]);

        $response->assertStatus(422);
        $response->assertJson([
            'error' => true,
        ]);
    }

    public function test_can_post_notification_with_valid_bearer_token()
    {
        $costCenter = CostCenter::create([
            'name' => 'Default Cost Center Test',
        ]);

        $user = User::factory()->create([
            'current_cost_center_id' => $costCenter->id,
            'notification_token' => 'valid_secret_notification_token_abcdef',
        ]);

        $payload = [
            'packageName' => 'com.nu.bank',
            'appName' => 'Nubank',
            'title' => 'Pix recebido',
            'text' => 'Você recebeu uma transferência de R$ 50,00',
            'bigText' => 'Você recebeu uma transferência de R$ 50,00 de Fulano',
            'subText' => 'Pix',
            'timestamp' => 1728148800000,
            'postTimeIso' => '2026-10-05T21:30:00.000Z',
            'notificationKey' => '0|com.nu.bank|101|null|10001',
        ];

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $user->notification_token,
        ])->postJson('/api/cashflow/notifications', $payload);

        $response->assertStatus(200);
        $response->assertJson([
            'error' => false,
            'message' => 'Success, notification recorded',
            'data' => [
                'package_name' => 'com.nu.bank',
                'app_name' => 'Nubank',
                'title' => 'Pix recebido',
                'user_id' => $user->id,
                'status' => 'pending',
            ],
        ]);

        $this->assertDatabaseHas('cashflow_notifications', [
            'user_id' => $user->id,
            'package_name' => 'com.nu.bank',
            'app_name' => 'Nubank',
            'title' => 'Pix recebido',
            'notification_key' => '0|com.nu.bank|101|null|10001',
            'status' => 'pending',
        ]);
    }
}
