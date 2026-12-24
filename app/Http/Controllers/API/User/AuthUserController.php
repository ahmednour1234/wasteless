<?php
// app/Http/Controllers/API/User/AuthUserController.php

namespace App\Http\Controllers\API\User;

use App\Helpers\FileHelper;
use App\Http\Controllers\Controller;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use App\Models\CustomerEmailCode;
use App\Models\OrderDetail;
use App\Services\EmailCodeService;
use App\Services\LoyaltyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class AuthUserController extends Controller
{
    /* ====== تسجيل جديد ====== */
    public function register(Request $request)
    {
        $v = Validator::make($request->all(), [
            'name'     => 'required|string|max:255',
            'email'    => 'required|email|unique:customers,email',
            'phone'    => 'required|string|unique:customers,phone',
            'password' => 'required|string|min:6',
            'img'      => 'nullable|image',
        ]);

        if ($v->fails()) return response()->json(['errors' => $v->errors()], 422);

        $data = $v->validated();

        if ($request->hasFile('img')) {
            $data['img'] = FileHelper::uploadImage($request->file('img'), 'uploads/customers');
        }

        $customer = Customer::create($data);

        try {
            app(EmailCodeService::class)->send($customer->email, CustomerEmailCode::TYPE_VERIFY);
        } catch (\Throwable $e) {
            logger()->error('Verification email error: ' . $e->getMessage());
        }

        return response()->json([
            'message'               => "We sent a 6-digit code to {$customer->email}.",
            'requires_verification' => true,
            'email'                 => $customer->email,
        ], 201);
    }

    /* ====== تفعيل البريد الإلكتروني ====== */
    public function verifyEmail(Request $request, EmailCodeService $codes)
    {
        $v = Validator::make($request->all(), [
            'email' => 'required|email',
            'code'  => 'required|string',
        ]);

        if ($v->fails()) return response()->json(['errors' => $v->errors()], 422);

        $customer = Customer::where('email', $request->email)->first();

        if (! $customer) {
            return $this->codeError('The code is invalid or has expired. Please request a new one.');
        }

        if (! $customer->email_verified_at) {
            if ($error = $codes->verify($customer->email, CustomerEmailCode::TYPE_VERIFY, $request->code)) {
                return $this->codeError($error);
            }

            $customer->forceFill(['email_verified_at' => now()])->save();
        }

        $token = $customer->createToken('user-token')->plainTextToken;

        return response()->json([
            'message'  => 'Email verified.',
            'token'    => $token,
            'customer' => new CustomerResource($customer),
        ]);
    }

    /* ====== إعادة إرسال كود التفعيل ====== */
    public function resendVerification(Request $request, EmailCodeService $codes)
    {
        $v = Validator::make($request->all(), [
            'email' => 'required|email',
        ]);

        if ($v->fails()) return response()->json(['errors' => $v->errors()], 422);

        $customer = Customer::where('email', $request->email)->first();

        // Do not reveal whether the email is registered.
        if ($customer && ! $customer->email_verified_at) {
            if ($limit = $codes->rateLimitMessage($customer->email, CustomerEmailCode::TYPE_VERIFY)) {
                return response()->json(['message' => $limit], 429);
            }

            try {
                $codes->send($customer->email, CustomerEmailCode::TYPE_VERIFY);
            } catch (\Throwable $e) {
                logger()->error('Verification email error: ' . $e->getMessage());
            }
        }

        return response()->json([
            'message' => "If this email needs verification, we sent a 6-digit code.",
        ]);
    }

    /* ====== نسيت كلمة المرور ====== */
    public function forgotPassword(Request $request, EmailCodeService $codes)
    {
        $v = Validator::make($request->all(), [
            'email' => 'required|email',
        ]);

        if ($v->fails()) return response()->json(['errors' => $v->errors()], 422);

        $customer = Customer::where('email', $request->email)->first();

        // Always answer 200 with the same message so this endpoint
        // cannot be used to discover which emails are registered.
        if ($customer) {
            if ($limit = $codes->rateLimitMessage($customer->email, CustomerEmailCode::TYPE_RESET)) {
                return response()->json(['message' => $limit], 429);
            }

            try {
                $codes->send($customer->email, CustomerEmailCode::TYPE_RESET);
            } catch (\Throwable $e) {
                logger()->error('Password reset email error: ' . $e->getMessage());
            }
        }

        return response()->json([
            'message' => 'If this email has an account, we sent a 6-digit code.',
        ]);
    }

    /* ====== إعادة تعيين كلمة المرور ====== */
    public function resetPassword(Request $request, EmailCodeService $codes)
    {
        $v = Validator::make($request->all(), [
            'email'    => 'required|email',
            'code'     => 'required|string',
            'password' => 'required|string|min:8|confirmed',
        ]);

        if ($v->fails()) return response()->json(['errors' => $v->errors()], 422);

        $customer = Customer::where('email', $request->email)->first();

        if (! $customer) {
            return $this->codeError('The code is invalid or has expired. Please request a new one.');
        }

        if ($error = $codes->verify($customer->email, CustomerEmailCode::TYPE_RESET, $request->code)) {
            return $this->codeError($error);
        }

        $customer->password = $request->password; // hashed by the model mutator
        $customer->save();

        // Sign out all devices.
        $customer->tokens()->delete();

        return response()->json(['message' => 'Password updated.']);
    }

    /* ====== تغيير كلمة المرور (مسجل الدخول) ====== */
    public function changePassword(Request $request)
    {
        $customer = $request->user();

        $v = Validator::make($request->all(), [
            'current_password' => 'required|string',
            'password'         => 'required|string|min:8|confirmed',
        ]);

        if ($v->fails()) return response()->json(['errors' => $v->errors()], 422);

        if (! Hash::check($request->current_password, $customer->password)) {
            return response()->json([
                'message' => 'The current password is incorrect.',
                'errors'  => ['current_password' => ['The current password is incorrect.']],
            ], 422);
        }

        if (Hash::check($request->password, $customer->password)) {
            return response()->json([
                'message' => 'The new password must be different from the current password.',
                'errors'  => ['password' => ['The new password must be different from the current password.']],
            ], 422);
        }

        $customer->password = $request->password; // hashed by the model mutator
        $customer->save();

        // Revoke the customer's other tokens; keep this one so the app stays signed in.
        $currentTokenId = $request->user()->currentAccessToken()->id;
        $customer->tokens()->where('id', '!=', $currentTokenId)->delete();

        return response()->json(['message' => 'Password changed.']);
    }

    /* ====== 422 بالشكل الموحّد ====== */
    private function codeError(string $message)
    {
        return response()->json([
            'message' => $message,
            'errors'  => ['code' => [$message]],
        ], 422);
    }

    /* ====== تسجيل الدخول ====== */
    public function login(Request $request)
    {
        $v = Validator::make($request->all(), [
            'email'    => 'required|email',
            'password' => 'required|string',
        ]);

        if ($v->fails()) return response()->json(['errors' => $v->errors()], 422);

        $customer = Customer::where('email', $request->email)->first();

        if (! $customer || ! Hash::check($request->password, $customer->password)) {
            return response()->json(['message' => 'Invalid credentials'], 403);
        }

        if (! $customer->email_verified_at) {
            $codes = app(EmailCodeService::class);

            if (! $codes->rateLimitMessage($customer->email, CustomerEmailCode::TYPE_VERIFY)) {
                try {
                    $codes->send($customer->email, CustomerEmailCode::TYPE_VERIFY);
                } catch (\Throwable $e) {
                    logger()->error('Verification email error: ' . $e->getMessage());
                }
            }

            return response()->json([
                'message'               => "Please verify your email first. We sent a 6-digit code to {$customer->email}.",
                'requires_verification' => true,
                'email'                 => $customer->email,
            ], 403);
        }

        $token = $customer->createToken('user-token')->plainTextToken;

        return response()->json([
            'message'  => 'Logged in.',
            'token'    => $token,
            'customer' => new CustomerResource($customer),
        ]);
    }

    /* ====== بيانات المستخدم الحالي ====== */
    public function me(Request $request)
    {
        return new CustomerResource($request->user());
    }

    /* ====== تحديث بيانات المستخدم ====== */
    public function update(Request $request)
    {
        $customer = $request->user();   // مستخدم مصدَّق

        $v = Validator::make($request->all(), [
            'name'     => 'sometimes|string|max:255',
            'email'    => 'sometimes|email|unique:customers,email,' . $customer->id,
            'phone'    => 'sometimes|string|unique:customers,phone,' . $customer->id,
            'password' => 'sometimes|string|min:6',
            'img'      => 'sometimes|image',
        ]);

        if ($v->fails()) return response()->json(['errors' => $v->errors()], 422);

        $data = $v->validated();

        if ($request->hasFile('img')) {
            $data['img'] = FileHelper::uploadImage($request->file('img'), 'uploads/customers');
        }

        $customer->update($data);

        return response()->json([
            'message'  => 'Profile updated.',
            'customer' => new CustomerResource($customer),
        ]);
    }

    /* ====== تسجيل الخروج ====== */
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();
        return response()->json(['message' => 'Logged out.']);
    }

    /* ====== Account Overview (Profile Screen) ====== */
    public function account(Request $request)
    {
        /** @var Customer $customer */
        $customer = $request->user();

        $loyaltyService = new LoyaltyService();
        $points         = (int) ($customer->loyalty_points ?? 0);
        $tier           = $loyaltyService->getTier($points);
        $nextTier       = $loyaltyService->nextTierInfo($points);

        // Tier progress percentage within the current tier range
        if ($tier === 'silver') {
            $tierProgressPct = min(100, round(($points / LoyaltyService::SILVER_MAX) * 100, 1));
        } elseif ($tier === 'gold') {
            $range           = LoyaltyService::GOLD_MAX - LoyaltyService::SILVER_MAX;
            $tierProgressPct = min(100, round((($points - LoyaltyService::SILVER_MAX) / $range) * 100, 1));
        } else {
            $tierProgressPct = 100.0;
        }

        // Bags saved: total quantity across all orders
        $bagsSaved = (int) OrderDetail::join('orders', 'order_details.order_id', '=', 'orders.id')
            ->where('orders.customer_id', $customer->id)
            ->sum('order_details.quantity');

        // Money saved: SUM(discount * quantity) across all order details
        $moneySaved = (float) OrderDetail::join('orders', 'order_details.order_id', '=', 'orders.id')
            ->where('orders.customer_id', $customer->id)
            ->selectRaw('COALESCE(SUM(order_details.discount * order_details.quantity), 0) as total')
            ->value('total');

        $bonusExpires = $customer->loyalty_bonus_expires_at;

        return response()->json([
            'customer' => [
                'id'    => $customer->id,
                'name'  => $customer->name,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'img'   => $customer->img ? asset($customer->img) : null,
            ],
            'loyalty' => [
                'points'                   => $points,
                'tier'                     => $tier,
                'tier_progress_percent'    => $tierProgressPct,
                'next_tier'                => $nextTier['tier'],
                'points_to_next_tier'      => $nextTier['points_needed'],
                'can_redeem'               => $points >= LoyaltyService::REDEEM_THRESHOLD,
                'bonus_discount_available' => $bonusExpires && now()->lessThan($bonusExpires),
                'bonus_expires_at'         => $bonusExpires?->toIso8601String(),
            ],
            'stats' => [
                'bags_saved'  => $bagsSaved,
                'money_saved' => round($moneySaved, 2),
            ],
            'menu' => [
                ['key' => 'my_profile',       'label' => 'My profile'],
                ['key' => 'orders',            'label' => 'Orders'],
                ['key' => 'settings',          'label' => 'Settings'],
                ['key' => 'help',              'label' => 'Help'],
                ['key' => 'payment_methods',   'label' => 'Payment methods'],
                ['key' => 'refer_a_friend',    'label' => 'Refer a friend'],
            ],
        ]);
    }
}
