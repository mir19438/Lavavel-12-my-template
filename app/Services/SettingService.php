<?php

namespace App\Services;

use App\Traits\ImageUploadTrait;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class SettingService
{

    use ImageUploadTrait;

    /**
     * Create a new class instance.
     */
    public function __construct()
    {
        //
    }

    public function personalization(array $data): array
    {
        $user = Auth::user();

        $userData = collect($data)->only([
            'full_name',
            'phone_number',
            'address',
        ])->toArray();

        if (isset($data['avatar'])) {
            if ($user->avatar && Storage::disk('public')->exists(str_replace('/storage/', '', $user->avatar))) {
                Storage::disk('public')->delete(str_replace('/storage/', '', $user->avatar));
            }

            $filePath = $this->imageUpload(
                $data['avatar'],
                'avatar',
                'uploads/avatars',
                null,
                null,
                50,
                false
            );

            $userData['avatar'] = '/storage/' . $filePath;
        }

        $profileData = collect($data)->only([
           //
        ])->toArray();

        if (!empty($userData)) {
            $user->update($userData);
        }

        if (!empty($profileData)) {
            $user->profile()->update($profileData);
        }

        return [
            'success' => true,
            'data' => $user->load('profile')
        ];
    }
}
