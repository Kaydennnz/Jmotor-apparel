<?php

namespace App\Http\Controllers;

use App\Models\Address;
use App\Models\User;
use App\Models\VerificationCode;
use App\Services\SmsService;
use App\Support\PhoneHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function show(Request $request): View
    {
        $user = Auth::user();
        $address = Address::query()
            ->where('user_id', $user->id)
            ->orderByDesc('is_default')
            ->orderByDesc('id')
            ->first();

        return view('store.account', [
            'user' => $user,
            'address' => $address,
            'pendingNewPhone' => $request->session()->get('pending_new_phone'),
            'demoPhoneCode' => $request->session()->get('demo_phone_otp_code'),
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $validated = $request->validate([
            'display_name' => ['required', 'string', 'max:100'],
            'email' => ['nullable', 'string', 'email:filter', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
        ]);

        $email = isset($validated['email']) && trim($validated['email']) !== ''
            ? strtolower(trim($validated['email']))
            : null;

        $user->update([
            'display_name' => trim($validated['display_name']),
            'email' => $email,
        ]);

        return redirect()->route('account.show')->with('status', 'Profile updated.');
    }

    public function requestPhoneChangeCode(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $request->merge([
            'new_phone' => PhoneHelper::normalize((string) $request->input('new_phone', '')),
        ]);

        $validated = $request->validate([
            'new_phone' => ['required', 'string', 'regex:/^09\d{9}$/'],
        ], [
            'new_phone.regex' => 'Enter a valid Philippine mobile number (+63 9XXXXXXXXX).',
        ]);

        $newPhone = $validated['new_phone'];
        if ($newPhone === $user->phone) {
            return back()->withErrors(['new_phone' => 'That is already your current login phone number.']);
        }

        if (User::query()->where('phone', $newPhone)->where('id', '!=', $user->id)->exists()) {
            return back()->withErrors(['new_phone' => 'That phone number is already used by another account.']);
        }

        $recent = VerificationCode::query()
            ->where('phone', $newPhone)
            ->where('created_at', '>', now()->subSeconds(60))
            ->exists();

        if ($recent) {
            return back()->withErrors(['new_phone' => 'Please wait 60 seconds before requesting another verification code.']);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        VerificationCode::query()
            ->where('phone', $newPhone)
            ->where('used', false)
            ->update(['used' => true]);

        VerificationCode::query()->create([
            'phone' => $newPhone,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(5),
            'attempts' => 0,
            'used' => false,
            'created_at' => now(),
        ]);

        $request->session()->put('pending_new_phone', $newPhone);

        $sms = app(SmsService::class);
        $sentSms = $sms->sendOtp($newPhone, $code);

        if ($sms->shouldStoreDemoCode($sentSms)) {
            $request->session()->put('demo_phone_otp_code', $code);
        } else {
            $request->session()->forget('demo_phone_otp_code');
        }

        return redirect()->route('account.show')->with('status', 'Verification code sent to '.$newPhone.'.');
    }

    public function verifyPhoneChange(Request $request): RedirectResponse
    {
        $newPhone = $request->session()->get('pending_new_phone');
        if (! $newPhone) {
            return redirect()->route('account.show')->withErrors(['new_phone' => 'Request a verification code for your new phone number first.']);
        }

        $validated = $request->validate([
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
        ], [
            'code.regex' => 'Enter a valid six-digit verification code.',
        ]);

        $verification = VerificationCode::query()
            ->where('phone', $newPhone)
            ->where('used', false)
            ->where('expires_at', '>', now())
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        if (! $verification) {
            return back()->withErrors(['code' => 'Verification code is invalid or expired.']);
        }

        if ($verification->attempts >= 5) {
            return back()->withErrors(['code' => 'Too many verification attempts. Request a new code.']);
        }

        if (! Hash::check($validated['code'], $verification->code_hash)) {
            $verification->increment('attempts');

            return back()->withErrors(['code' => 'Verification code is incorrect.']);
        }

        $user = Auth::user();
        if (User::query()->where('phone', $newPhone)->where('id', '!=', $user->id)->exists()) {
            $request->session()->forget(['pending_new_phone', 'demo_phone_otp_code']);

            return redirect()->route('account.show')->withErrors(['new_phone' => 'That phone number is already used by another account.']);
        }

        $verification->update(['used' => true]);
        $user->update([
            'phone' => $newPhone,
            'phone_verified' => true,
        ]);

        $request->session()->forget(['pending_new_phone', 'demo_phone_otp_code']);

        return redirect()->route('account.show')->with('status', 'Login phone number updated to '.$newPhone.'.');
    }

    public function resetPhoneChange(Request $request): RedirectResponse
    {
        $request->session()->forget(['pending_new_phone', 'demo_phone_otp_code']);

        return redirect()->route('account.show');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = Auth::user();
        if (! $user->password_hash || ! Hash::check($validated['current_password'], $user->password_hash)) {
            return back()->withErrors([
                'current_password' => 'Your current password is incorrect.',
            ]);
        }

        $user->update([
            'password_hash' => $validated['password'],
        ]);

        return redirect()->route('account.show')->with('status', 'Password updated.');
    }

    public function updateAddress(Request $request): RedirectResponse
    {
        if (! $request->filled('street_address') && $request->filled('street_name')) {
            $house = trim((string) $request->input('house_lot', ''));
            $street = trim((string) $request->input('street_name', ''));
            $request->merge(['street_address' => $house !== '' ? "{$house}, {$street}" : $street]);
        }

        if ($request->filled('recipient_phone')) {
            $request->merge(['recipient_phone' => PhoneHelper::normalize((string) $request->input('recipient_phone'))]);
        }

        $validated = $request->validate([
            'recipient_name' => ['required', 'string', 'max:100'],
            'recipient_phone' => ['required', 'string', 'regex:/^09\d{9}$/'],
            'street_address' => ['required', 'string', 'max:255'],
            'barangay' => ['required', 'string', 'max:100'],
            'city' => ['required', 'string', 'max:100'],
            'province' => ['required', 'string', 'max:100'],
            'postal_code' => ['required', 'string', 'max:20'],
        ], [
            'recipient_phone.regex' => 'Enter a valid Philippine mobile number (+63 9XXXXXXXXX).',
        ]);

        $userId = Auth::id();
        $payload = [
            'recipient_name' => trim($validated['recipient_name']),
            'recipient_phone' => trim($validated['recipient_phone']),
            'street_address' => trim($validated['street_address']),
            'barangay' => trim($validated['barangay']),
            'city' => trim($validated['city']),
            'province' => trim($validated['province']),
            'postal_code' => trim($validated['postal_code']),
        ];

        $existing = Address::query()
            ->where('user_id', $userId)
            ->orderByDesc('is_default')
            ->orderByDesc('id')
            ->first();

        if ($existing) {
            $existing->update($payload);
        } else {
            Address::query()->create(array_merge($payload, [
                'user_id' => $userId,
                'is_default' => true,
                'created_at' => now(),
            ]));
        }

        return redirect()->route('account.show')->with('status', 'Saved shipping address updated.');
    }
}
