<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SettingRequest;
use App\Services\SettingService;
use Exception;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    protected $settingService;
    public function __construct(SettingService $settingService)
    {
        $this->settingService = $settingService;
    }
    public function personalization(SettingRequest $request)
    {
        try {
            $result = $this->settingService->personalization($request->validated());

            if (!$result['success']) {
                return $this->sendError($result['message'] ?? 'Something went wrong', [], $result['code'] ?? 500);
            }

            return $this->sendResponse(
                ['user' => $result['data']],
                'Your profile updated successfully'
            );
        } catch (Exception $e) {
            return $this->sendError($e->getMessage(), [], 500);
        }
    }
}
