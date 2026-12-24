<?php

namespace App\Http\Controllers\API\User;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerDeviceToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class NotificationController extends Controller
{
    /* ====== تسجيل توكن الجهاز ====== */
    public function storeDeviceToken(Request $request)
    {
        $v = Validator::make($request->all(), [
            'token'    => 'required|string|max:512',
            'platform' => 'required|in:android,ios',
            'locale'   => 'nullable|in:en,ar',
        ]);

        if ($v->fails()) return response()->json(['errors' => $v->errors()], 422);

        // Upsert by token: a token that belonged to another customer
        // (a shared phone) moves to the current one.
        CustomerDeviceToken::updateOrCreate(
            ['token' => $request->token],
            [
                'customer_id'  => $request->user()->id,
                'platform'     => $request->platform,
                'locale'       => $request->input('locale', 'en'),
                'last_seen_at' => now(),
            ]
        );

        return response()->json(['status' => true]);
    }

    /* ====== حذف توكن الجهاز (تسجيل الخروج) ====== */
    public function deleteDeviceToken(Request $request)
    {
        $v = Validator::make($request->all(), [
            'token' => 'required|string|max:512',
        ]);

        if ($v->fails()) return response()->json(['errors' => $v->errors()], 422);

        CustomerDeviceToken::where('token', $request->token)
            ->where('customer_id', $request->user()->id)
            ->delete();

        return response()->json(['status' => true]);
    }

    /* ====== إعدادات الإشعارات ====== */
    public function getSettings(Request $request)
    {
        return response()->json($request->user()->notificationSettings());
    }

    public function updateSettings(Request $request)
    {
        $v = Validator::make($request->all(), [
            'order_updates'        => 'sometimes|boolean',
            'collection_reminders' => 'sometimes|boolean',
            'new_bundles'          => 'sometimes|boolean',
            'favourite_stores'     => 'sometimes|boolean',
        ]);

        if ($v->fails()) return response()->json(['errors' => $v->errors()], 422);

        $customer = $request->user();

        $settings = array_merge(
            $customer->notificationSettings(),
            array_map(fn ($value) => (bool) $value, $v->validated())
        );

        $customer->forceFill(['notification_settings' => $settings])->save();

        return response()->json($settings);
    }
}
