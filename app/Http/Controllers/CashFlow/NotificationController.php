<?php

namespace App\Http\Controllers\CashFlow;

use App\Http\Controllers\Controller;
use App\Models\CashFlow\CashFlowNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class NotificationController extends Controller
{
    /**
     * Store an incoming intercepted notification from the Android companion app.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'packageName' => 'required|string|max:255',
            'appName' => 'required|string|max:255',
            'title' => 'nullable|string',
            'text' => 'nullable|string',
            'bigText' => 'nullable|string',
            'subText' => 'nullable|string',
            'timestamp' => 'required|numeric',
            'postTimeIso' => 'nullable|string',
            'notificationKey' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return $this->sendError('Validation Error', 422, $validator->errors());
        }

        $user = Auth::user();
        $costCenterId = $user->tenant_id ?? $user->current_cost_center_id;

        // Auto-match payment type from configured notification app mappings
        $paymentTypeId = null;
        if ($costCenterId) {
            $mappings = \App\Models\Settings\NotificationAppMapping::withoutGlobalScopes()
                ->where('cost_center_id', $costCenterId)
                ->where('package_name', $request->input('packageName'))
                ->where('is_active', true)
                ->get();

            if ($mappings->isNotEmpty()) {
                $content = mb_strtolower(
                    ($request->input('title') ?? '') . ' ' .
                    ($request->input('text') ?? '') . ' ' .
                    ($request->input('bigText') ?? '')
                );
                $matched = null;

                foreach ($mappings as $mapping) {
                    if (!empty($mapping->keywords)) {
                        $keywords = array_filter(array_map('trim', explode(',', mb_strtolower($mapping->keywords))));
                        foreach ($keywords as $kw) {
                            if ($kw !== '' && str_contains($content, $kw)) {
                                $matched = $mapping;
                                break 2;
                            }
                        }
                    }
                }

                if (!$matched) {
                    $matched = $mappings->first(fn($m) => empty($m->keywords)) ?? $mappings->first();
                }

                if ($matched) {
                    $paymentTypeId = $matched->payment_type_id;
                }
            }
        }

        $notification = CashFlowNotification::create([
            'user_id' => $user->id,
            'cost_center_id' => $costCenterId,
            'payment_type_id' => $paymentTypeId,
            'package_name' => $request->input('packageName'),
            'app_name' => $request->input('appName'),
            'title' => $request->input('title'),
            'text' => $request->input('text'),
            'big_text' => $request->input('bigText'),
            'sub_text' => $request->input('subText'),
            'notification_timestamp' => $request->input('timestamp'),
            'post_time_iso' => $request->input('postTimeIso'),
            'notification_key' => $request->input('notificationKey'),
            'raw_payload' => $request->all(),
            'status' => 'pending',
        ]);

        $notification->load('paymentType');

        return $this->sendResponse($notification, 'Success, notification recorded');
    }

    /**
     * List recorded notifications for the authenticated user and cost center.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function list(Request $request)
    {
        $user = Auth::user();

        $query = CashFlowNotification::with('paymentType')
            ->where('user_id', $user->id);

        if (!empty($user->tenant_id)) {
            $query->where('cost_center_id', $user->tenant_id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        if ($request->filled('packageName')) {
            $query->where('package_name', $request->query('packageName'));
        }

        $perPage = (int) $request->query('per_page', 20);
        $notifications = $query->orderBy('notification_timestamp', 'desc')->paginate($perPage);

        $countsBase = CashFlowNotification::where('user_id', $user->id)
            ->when($user->tenant_id, fn($q) => $q->where('cost_center_id', $user->tenant_id));

        $counts = [
            'pending' => (clone $countsBase)->where('status', 'pending')->count(),
            'processed' => (clone $countsBase)->where('status', 'processed')->count(),
            'ignored' => (clone $countsBase)->where('status', 'ignored')->count(),
            'total' => (clone $countsBase)->count(),
        ];

        return $this->sendResponse([
            'notifications' => $notifications,
            'counts' => $counts,
        ], 'Notifications collection');
    }

    /**
     * Get a specific notification details.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function get(Request $request, $id)
    {
        $user = Auth::user();
        $notification = CashFlowNotification::with('paymentType')
            ->where('user_id', $user->id)
            ->find($id);

        if (!$notification) {
            return $this->sendError('Notification not found', 404);
        }

        return $this->sendResponse($notification, 'Notification details');
    }

    /**
     * Update notification status (e.g. mark as processed or ignored).
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function updateStatus(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'status' => 'required|string|in:pending,processed,ignored',
        ]);

        if ($validator->fails()) {
            return $this->sendError('Validation Error', 422, $validator->errors());
        }

        $user = Auth::user();
        $notification = CashFlowNotification::with('paymentType')
            ->where('user_id', $user->id)
            ->find($id);

        if (!$notification) {
            return $this->sendError('Notification not found', 404);
        }

        $notification->update(['status' => $request->input('status')]);

        return $this->sendResponse($notification, 'Notification status updated');
    }

    /**
     * Delete a notification record.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function delete(Request $request, $id)
    {
        $user = Auth::user();
        $notification = CashFlowNotification::where('user_id', $user->id)->find($id);

        if (!$notification) {
            return $this->sendError('Notification not found', 404);
        }

        $notification->delete();

        return $this->sendResponse([], 'Notification deleted');
    }
}
