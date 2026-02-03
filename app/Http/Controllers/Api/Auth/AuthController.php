<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\OtpVerifyRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\ResendOtpRequest;
use App\Http\Requests\Auth\UpdatePasswordRequest;
use App\Models\Profile;
use App\Models\User;
use App\Notifications\NewUserRegisterNotification;
use App\Services\Auth\AuthService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Tymon\JWTAuth\Exceptions\JWTException;
use Tymon\JWTAuth\Exceptions\TokenExpiredException;
use Tymon\JWTAuth\Exceptions\TokenInvalidException;
use Tymon\JWTAuth\Facades\JWTAuth;

use App\Traits\ImageUploadTrait;
use Illuminate\Support\Facades\Storage;

class AuthController extends Controller
{
    use ImageUploadTrait;

    protected $authService;

    public function __construct(AuthService $authService)
    {
        $this->authService = $authService;
    }

    public function register(RegisterRequest $request)
    {
        try {
            $user = $this->authService->register($request->validated());
            return $this->sendResponse(
                $user,
                'Register successfully, OTP send you email, please verify your account.',
                true,
                201
            );
        } catch (Exception $e) {
            return $this->sendError('Registration Failed', ['error' => $e->getMessage()]);
        }
    }

    public function login(LoginRequest $request)
    {
        try {
            $data = $request->validated();

            $response = $this->authService->login($data);

            // success কী আছে কি না এবং সেটি false কি না চেক করুন
            if (isset($response['success']) && !$response['success']) {
                return $this->sendError($response['message'], [], $response['code']);
            }

            // is_2fa কী আছে কি না এবং সেটি true কি না চেক করুন
            if (isset($response['is_2fa']) && $response['is_2fa'] === true) {
                return $this->sendResponse([], 'Check your email for OTP.');
            }

            return $this->sendResponse([
                'token' => $response['token'],
                'token_type' => $response['token_type'],
                'expires_in' => $response['expires_in'],
                'user' => $response['user'],
            ], 'Login successful');
        } catch (Exception $e) {
            return $this->sendError($e->getMessage(), 500);
        }
    }

    public function socialLogin(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'full_name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'google_id' => 'nullable|string',
            'avatar' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg,webp|max:51200' // 50M
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => $validator->errors()
            ], 400);
        }

        $existingUser = User::where('email', $request->email)->first();

        if ($existingUser) {
            $socialMatch = $request->has('google_id') && $existingUser->google_id === $request->google_id;

            if ($socialMatch) {

                Auth::login($existingUser);

                $tokenExpiry = Carbon::now()->addDays(7);
                $customClaims = ['exp' => $tokenExpiry->timestamp];
                $token = JWTAuth::customClaims($customClaims)->fromUser($existingUser);

                return response()->json([
                    'status' => true,
                    'message' => 'Login successful',
                    'token' => $token
                ], 200);
            } elseif (is_null($existingUser->google_id)) {
                return response()->json([
                    'status' => false,
                    'message' => 'User already exists. Please sign in manually.'
                ], 422);
            } else {
                $existingUser->update([
                    'google_id' => $request->google_id ?? $existingUser->google_id,
                ]);

                Auth::login($existingUser);

                $tokenExpiry = Carbon::now()->addDays(7);
                $customClaims = ['exp' => $tokenExpiry->timestamp];
                $token = JWTAuth::customClaims($customClaims)->fromUser($existingUser);

                return response()->json([
                    'status' => true,
                    'message' => 'Login successful',
                    'token' => $token
                ], 200);
            }
        }

        $avatarPath = null;
        if ($request->hasFile('avatar')) {
            $filePath = $this->imageUpload(
                $request->file('avatar'), // $data এর বদলে $request ব্যবহার করা হয়েছে
                'avatar',
                'uploads/avatars',
                null,
                null,
                50,
                false
            );
            $avatarPath = '/storage/' . $filePath;
        }

        $user = User::create([
            'full_name' => $request->full_name,
            'email' => $request->email,
            'password' => Hash::make(Str::random(16)),
            'avatar' => $avatarPath ?? null,
            'role' => 'USER',
            'google_id' => $request->google_id ?? null,
            'status' => 'Active',
        ]);

        Profile::create([
            'user_id' => $user->id,
        ]);

        Auth::login($user);

        $tokenExpiry = Carbon::now()->addDays(7);
        $customClaims = ['exp' => $tokenExpiry->timestamp];
        $token = JWTAuth::customClaims($customClaims)->fromUser($user);

        // admin notification
        User::find(1)->notify(new NewUserRegisterNotification());

        return response()->json([
            'status' => true,
            'message' => 'User registered and logged in successfully.',
            'token' => $token,
            'data' => $user
        ], 200);
    }

    public function verifyOtp(OtpVerifyRequest $request)
    {
        try {
            $otp = $request->validated()['otp'];
            $result = $this->authService->verifyOtp($otp);
            if (!$result['success']) {
                return $this->sendError($result['message'], [], $result['code']);
            }
            $user = $result['user'];
            $tokenExpiry = now()->addDays(7);
            $customClaims = ['exp' => $tokenExpiry->timestamp];
            $token = JWTAuth::customClaims($customClaims)->fromUser($user);
            return $this->sendResponse([
                'token' => $token,
                'token_type' => 'bearer',
                'expires_in' => $tokenExpiry->toDateTimeString(),
                'user' => $user
            ], 'OTP verified successfully.');
        } catch (Exception $e) {
            return $this->sendError('Something went wrong.', ['error' => $e->getMessage()], 500);
        }
    }

    public function resendOtp(ResendOtpRequest $request)
    {
        try {
            $email = $request->validated()['email'];
            $result = $this->authService->resendOtp($email);
            if (!$result['success']) {
                return $this->sendError($result['message'], [], $result['code']);
            }
            return $this->sendResponse([], 'OTP resent to your email.');
        } catch (Exception $e) {
            return $this->sendError($e->getMessage(), 500);
        }
    }

    public function forgotPassword(ResendOtpRequest $request)
    {
        try {
            $email = $request->validated()['email'];
            $result = $this->authService->forgotPassword($email);
            if (!$result['success']) {
                return $this->sendError($result['message'], [], $result['code']);
            }
            return $this->sendResponse([], 'OTP sent to your email.');
        } catch (Exception $e) {
            return $this->sendError($e->getMessage(), 500);
        }
    }

    public function changePassword(ChangePasswordRequest $request)
    {
        try {
            $password = $request->validated()['password'];
            $result = $this->authService->changePassword($password);
            if (!$result['success']) {
                return $this->sendError($result['message'], [], $result['code']);
            }
            return $this->sendResponse([], 'Password changed successfully.');
        } catch (Exception $e) {
            return $this->sendError($e->getMessage(), 500);
        }
    }

    public function updatePassword(UpdatePasswordRequest $request)
    {
        try {
            $current_password = $request->validated()['current_password'];
            $password = $request->validated()['password'];
            $result = $this->authService->updatePassword($current_password, $password);
            if (!$result['success']) {
                return $this->sendError($result['message'], [], $result['code']);
            }
            return $this->sendResponse([], 'Password updated successfully.');
        } catch (Exception $e) {
            return $this->sendError($e->getMessage(), 500);
        }
    }

    public function getProfile(Request $request)
    {
        try {
            $result = $this->authService->getProfile($request->user_id);
            if (!$result['success']) {
                return $this->sendError($result['message'], [], $result['code']);
            }
            return $this->sendResponse(['user' => $result['data'],], 'Your profile');
        } catch (Exception $e) {
            return $this->sendError($e->getMessage(), 500);
        }
    }

    public function logout()
    {
        try {
            $result = $this->authService->logout();
            if (!$result['success']) {
                return $this->sendError($result['message'], [], $result['code'] ?? 500);
            }
            return $this->sendResponse([], $result['message']);
        } catch (Exception $e) {
            return $this->sendError($e->getMessage(), 500);
        }
    }

    public function checkToken(Request $request)
    {
        try {
            $user = JWTAuth::setToken($request->token)->authenticate();

            if (!$user) {
                return response()->json([
                    'status' => false,
                    'message' => 'User not found'
                ], 404);
            }

            return response()->json([
                'status' => true,
                'message' => 'Token is valid',
                'data' => $user
            ]);
        } catch (TokenExpiredException $e) {
            return response()->json(['status' => false, 'message' => 'Token expired'], 401);
        } catch (TokenInvalidException $e) {
            return response()->json(['status' => false, 'message' => 'Invalid token'], 401);
        } catch (JWTException $e) {
            return response()->json(['status' => false, 'message' => 'Token not provided'], 400);
        }
    }

    public function deleteAccount(Request $request)
    {
        Auth::user()->delete();
        JWTAuth::invalidate(JWTAuth::getToken());

        return response()->json([
            'status' => true,
            'message' => 'Account deleted successfully'
        ]);
    }
}
