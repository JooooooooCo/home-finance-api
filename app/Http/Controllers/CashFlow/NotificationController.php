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

        $notification = CashFlowNotification::create([
            'user_id' => $user->id,
            'cost_center_id' => $user->tenant_id ?? $user->current_cost_center_id,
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

        $query = CashFlowNotification::where('user_id', $user->id);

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

        return $this->sendResponse($notifications, 'Notifications collection');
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
        $notification = CashFlowNotification::where('user_id', $user->id)->find($id);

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
        $notification = CashFlowNotification::where('user_id', $user->id)->find($id);

        if (!$notification) {
            return $this->sendError('Notification not found', 404);
        }

        $notification->update(['status' => $request->input('status')]);

        return $this->sendResponse($notification, 'Notification status updated');
    }
}
