<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Settings\NotificationAppMapping;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class NotificationAppMappingController extends Controller
{
    /**
     * List all notification app mappings for the active cost center.
     *
     * @return \Illuminate\Http\Response
     */
    public function list()
    {
        $mappings = NotificationAppMapping::with('paymentType')
            ->orderBy('app_name')
            ->get();

        return $this->sendResponse($mappings, 'entities collection');
    }

    /**
     * Create a new notification app mapping.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function create(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'package_name' => 'required|string|max:255',
            'app_name' => 'required|string|max:255',
            'payment_type_id' => 'required|exists:payment_types,id',
            'keywords' => 'nullable|string|max:255',
            'is_active' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return $this->sendError('Validation Error', 422, $validator->errors());
        }

        $data = $request->all();
        $data['user_id'] = Auth::id();
        $data['is_active'] = $request->input('is_active', true);

        $mapping = NotificationAppMapping::create($data);
        $mapping->load('paymentType');

        return $this->sendResponse($mapping, 'Success, entity created');
    }

    /**
     * Get details of a specific mapping.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function get(Request $request, $id)
    {
        $mapping = NotificationAppMapping::with('paymentType')->find($id);

        if (!$mapping) {
            return $this->sendError('Mapping not found', 404);
        }

        return $this->sendResponse($mapping, 'entity details');
    }

    /**
     * Update an existing mapping.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'package_name' => 'sometimes|required|string|max:255',
            'app_name' => 'sometimes|required|string|max:255',
            'payment_type_id' => 'sometimes|required|exists:payment_types,id',
            'keywords' => 'nullable|string|max:255',
            'is_active' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return $this->sendError('Validation Error', 422, $validator->errors());
        }

        $mapping = NotificationAppMapping::find($id);

        if (!$mapping) {
            return $this->sendError('Mapping not found', 404);
        }

        $mapping->update($request->all());
        $mapping->load('paymentType');

        return $this->sendResponse($mapping, 'Success, entity updated');
    }

    /**
     * Delete a mapping.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function delete(Request $request, $id)
    {
        $mapping = NotificationAppMapping::find($id);

        if (!$mapping) {
            return $this->sendError('Mapping not found', 404);
        }

        $mapping->delete();

        return $this->sendResponse([], 'Success, entity deleted');
    }
}
