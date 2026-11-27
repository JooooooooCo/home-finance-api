# Prompt: Implement Notification Interceptor Endpoint & Token Authorizer

Copy and paste the prompt below into your backend AI assistant or use it as a specification to implement the endpoint in your Laravel backend (`home-finance-api`).

---

```markdown
You are working on the Laravel backend API (`home-finance-api`).
We need to implement a new endpoint that receives incoming push notifications intercepted by our companion Android app ("Notify Redirect") and stores/processes them under the authenticated user.

## 1. Endpoint Specification

- **Method**: `POST`
- **Route Path**: `/api/cashflow/notifications`
- **Full URL**: `http://168.75.101.135:8080/api/cashflow/notifications`
- **Authentication**: `Authorization: Bearer <USER_TOKEN>`
- **Content-Type**: `application/json`
- **Headers**:
  ```http
  Authorization: Bearer <USER_TOKEN>
  Content-Type: application/json
  Accept: application/json
  ```

### Expected Request Payload (JSON)
The Android app transmits the following schema (the user token is NOT in the body, only in the Authorization header):
```json
{
  "packageName": "com.nu.bank",
  "appName": "Nubank",
  "title": "Pix recebido",
  "text": "Você recebeu uma transferência de R$ 50,00 de João Silva",
  "bigText": "Você recebeu uma transferência de R$ 50,00 de João Silva",
  "subText": null,
  "timestamp": 1728148800000,
  "postTimeIso": "2026-10-05T21:30:00.000Z",
  "notificationKey": "0|com.nu.bank|101|null|10001"
}
```

---

## 2. Token Authorizer Requirements

Because this endpoint is called continuously from a mobile background service, we need a reliable, long-lived token authorizer that:
1. Accepts the Bearer token from the `Authorization` header.
2. Identifies the corresponding `User` (and resolves their active `cost_center_id` / tenant).
3. Authenticates the request without requiring session cookies or manual `X-Tenant-ID` headers.

### Implementation Options:
Implement **Option A** (or **Option B** if Passport personal tokens are preferred):

#### Option A (Recommended): Dedicated API Integration Token
1. **Database Migration**:
   - Add a nullable `notification_token` column (string, unique, indexed) to the `users` table, OR create a `notification_tokens` table.
   ```php
   Schema::table('users', function (Blueprint $table) {
       $table->string('notification_token', 80)->nullable()->unique()->after('email');
   });
   ```
2. **Middleware `AuthorizeNotificationToken`**:
   - Location: `app/Http/Middleware/AuthorizeNotificationToken.php`.
   - Extracts token using `$request->bearerToken()`.
   - If missing or empty: returns `response()->json(['message' => 'Unauthenticated: Missing Bearer Token'], 401)`.
   - Finds user: `$user = User::where('notification_token', $token)->first()`.
     - *Fallback (support Passport)*: If not found and token is a Passport token, allow `auth('api')->user()`.
   - If user not found: returns `response()->json(['message' => 'Unauthorized: Invalid token'], 401)`.
   - Sets authenticated user: `Auth::setUser($user)`.
   - Resolves tenant:
     ```php
     $tenantId = $user->current_cost_center_id ?? $user->costCenters()->first()?->id;
     $user->tenant_id = $tenantId;
     ```
   - Register alias in `app/Http/Kernel.php` (e.g. `'auth.notification' => \App\Http\Middleware\AuthorizeNotificationToken::class`).
3. **Artisan Command / User Helper**:
   - Create a command (e.g. `php artisan user:generate-notification-token {userId}`) or add a method on `User` to generate a secure random 64-character token:
     ```php
     $user->update(['notification_token' => Str::random(60)]);
     ```

#### Option B: Laravel Passport Personal Access Token
- Use standard `auth:api` guard.
- Wrap with a middleware that automatically populates `tenant_id` from `$user->current_cost_center_id` so requests from the mobile app don't fail `VerifyTenantHeader`.

---

## 3. Database Migration for Intercepted Notifications

Create a migration `create_cashflow_notifications_table`:
```php
Schema::create('cashflow_notifications', function (Blueprint $table) {
    $table->id();
    $table->foreignId('user_id')->constrained()->cascadeOnDelete();
    $table->foreignId('cost_center_id')->nullable()->constrained('cost_centers')->nullOnDelete();
    $table->string('package_name');
    $table->string('app_name');
    $table->string('title')->nullable();
    $table->text('text')->nullable();
    $table->text('big_text')->nullable();
    $table->string('sub_text')->nullable();
    $table->bigInteger('notification_timestamp');
    $table->string('notification_key')->nullable()->index();
    $table->json('raw_payload')->nullable();
    $table->string('status')->default('pending'); // pending, processed, ignored
    $table->timestamps();
    $table->softDeletes();
});
```

---

## 4. Controller & Service Implementation

1. **Model `CashFlowNotification`**:
   - Location: `app/Models/CashFlowNotification.php`.
   - BelongsTo `User` and `CostCenter`.
   - Casts: `'raw_payload' => 'array'`.

2. **Controller `App\Http\Controllers\CashFlow\NotificationController`**:
   - Method: `store(Request $request)`
   - Validation:
     ```php
     $validated = $request->validate([
         'packageName' => 'required|string|max:255',
         'appName' => 'required|string|max:255',
         'title' => 'nullable|string',
         'text' => 'nullable|string',
         'bigText' => 'nullable|string',
         'subText' => 'nullable|string',
         'timestamp' => 'required|numeric',
         'notificationKey' => 'nullable|string|max:255',
     ]);
     ```
   - Store record:
     ```php
     $user = Auth::user();
     $notification = CashFlowNotification::create([
         'user_id' => $user->id,
         'cost_center_id' => $user->tenant_id ?? $user->current_cost_center_id,
         'package_name' => $validated['packageName'],
         'appName' => $validated['appName'],
         'title' => $validated['title'] ?? null,
         'text' => $validated['text'] ?? null,
         'big_text' => $validated['bigText'] ?? null,
         'sub_text' => $validated['subText'] ?? null,
         'notification_timestamp' => $validated['timestamp'],
         'notification_key' => $validated['notificationKey'] ?? null,
         'raw_payload' => $request->all(),
         'status' => 'pending',
     ]);

     return response()->json([
         'status' => 'success',
         'message' => 'Notification recorded successfully',
         'data' => [
             'id' => $notification->id,
             'appName' => $notification->appName,
             'status' => $notification->status,
         ],
     ], 201);
     ```

3. **Route Registration**:
   In `routes/api/cashflow.php` (or `routes/api.php`):
   ```php
   Route::post('/cashflow/notifications', [\App\Http\Controllers\CashFlow\NotificationController::class, 'store'])
       ->middleware('auth.notification');
   ```

---

## 5. Verification & Testing

Verify the endpoint with `curl`:
```bash
curl -X POST http://168.75.101.135:8080/api/cashflow/notifications \
  -H "Authorization: Bearer <USER_TOKEN>" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{
    "packageName": "com.nu.bank",
    "appName": "Nubank",
    "title": "Pix recebido",
    "text": "Você recebeu uma transferência de R$ 50,00",
    "bigText": "Você recebeu uma transferência de R$ 50,00 de Fulano",
    "subText": null,
    "timestamp": 1728148800000,
    "postTimeIso": "2026-10-05T21:30:00.000Z",
    "notificationKey": "0|com.nu.bank|101|null|10001"
  }'
```

Expected Response:
- `HTTP 201 Created` with JSON:
  ```json
  {
    "status": "success",
    "message": "Notification recorded successfully",
    "data": {
      "id": 1,
      "appName": "Nubank",
      "status": "pending"
    }
  }
  ```
```
