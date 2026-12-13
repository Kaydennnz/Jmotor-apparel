<?php

namespace App\Http\Controllers;

use App\Models\Address;
use App\Models\User;
use App\Models\VerificationCode;
use App\Services\EmailOtpService;
use App\Services\SmsService;
use App\Support\PhoneHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator as ValidationValidator;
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
            'pendingEmailChange' => $request->session()->get('pending_email_change'),
            'demoEmailChangeCode' => $request->session()->get('demo_email_change_otp_code'),
            'pendingNewPhone' => $request->session()->get('pending_new_phone'),
            'demoPhoneCode' => $request->session()->get('demo_phone_otp_code'),
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $emailInput = $request->input('email');
        $emailWasSubmitted = $request->exists('email');
        $normalizedEmailInput = is_string($emailInput)
            ? (trim($emailInput) !== '' ? strtolower(trim($emailInput)) : null)
            : $emailInput;
        $emailChanged = $emailWasSubmitted && $normalizedEmailInput !== $user->email;

        $rules = [
            'first_name' => ['nullable', 'string', 'max:40'],
            'middle_name' => ['nullable', 'string', 'max:30'],
            'last_name' => ['nullable', 'string', 'max:40'],
            'email' => ['sometimes', 'nullable', 'string', 'email:filter', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
        ];
        if ($emailChanged) {
            $rules['current_password'] = ['required', 'string'];
        }

        $nameParts = array_map(
            fn (string $field): string => is_string($request->input($field))
                ? trim($request->input($field))
                : '',
            ['first_name', 'middle_name', 'last_name']
        );
        $nameWasProvided = collect($nameParts)->contains(fn (string $part): bool => $part !== '');

        $validator = Validator::make($request->all(), $rules);
        $validator->after(function (ValidationValidator $validator) use ($nameParts, $nameWasProvided): void {
            if (! $nameWasProvided) {
                return;
            }

            if ($nameParts[0] === '') {
                $validator->errors()->add('first_name', 'First name is required when changing your name.');
            }
            if ($nameParts[2] === '') {
                $validator->errors()->add('last_name', 'Last name is required when changing your name.');
            }

            if ($nameParts[0] !== '' && $nameParts[2] !== '') {
                $fullName = implode(' ', array_filter($nameParts, fn (string $part): bool => $part !== ''));
                if (mb_strlen($fullName) > 100) {
                    $validator->errors()->add('last_name', 'The combined name must not exceed 100 characters.');
                }
            }
        });
        $validated = $validator->validate();

        if ($emailChanged && (! $user->password_hash || ! Hash::check($validated['current_password'], $user->password_hash))) {
            return back()
                ->withInput($request->except('current_password'))
                ->withErrors(['current_password' => 'Your current password is incorrect.']);
        }

        if ($nameWasProvided) {
            $user->update([
                'first_name' => $nameParts[0],
                'middle_name' => $nameParts[1] !== '' ? $nameParts[1] : null,
                'last_name' => $nameParts[2],
                'display_name' => implode(' ', array_filter($nameParts, fn (string $part): bool => $part !== '')),
            ]);
        }

        if (! $emailChanged) {
            return redirect()->route('account.show')->with('status', 'Profile updated.');
        }

        $email = isset($validated['email']) && trim($validated['email']) !== ''
            ? strtolower(trim($validated['email']))
            : null;

        if ($email === null) {
            $this->clearPendingEmailChange($request, $user);
            $user->update(['email' => null]);

            return redirect()->route('account.show')->with('status', 'Profile updated. Email removed.');
        }

        return $this->sendEmailChangeCode($request, $user, $email);

    }

    public function requestEmailChangeCode(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $pendingEmail = $request->session()->get('pending_email_change');
        if (! is_string($pendingEmail) || $pendingEmail === '') {
            return redirect()->route('account.show')->withErrors([
                'email' => 'Start an email change before requesting another verification code.',
            ]);
        }

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
        ]);
        if (! $user->password_hash || ! Hash::check($validated['current_password'], $user->password_hash)) {
            return back()
                ->withInput($request->except('current_password'))
                ->withErrors(['current_password' => 'Your current password is incorrect.']);
        }

        return $this->sendEmailChangeCode($request, $user, $pendingEmail);
    }

    public function verifyEmailChange(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $pendingEmail = $request->session()->get('pending_email_change');
        if (! is_string($pendingEmail) || $pendingEmail === '') {
            return redirect()->route('account.show')->withErrors([
                'email' => 'Start an email change before verifying a code.',
            ]);
        }

        $validated = $request->validate([
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
        ], [
            'code.regex' => 'Enter a valid six-digit verification code.',
        ]);

        $otpKey = $this->emailChangeOtpKey($user, $pendingEmail);
        $record = Cache::get($otpKey);
        if (! is_array($record) || empty($record['code_hash'])) {
            return back()->withErrors(['code' => 'Verification code is invalid or expired.']);
        }

        if (($record['attempts'] ?? 0) >= 5) {
            return back()->withErrors(['code' => 'Too many verification attempts. Request a new code.']);
        }

        $expiresAt = now()->setTimestamp((int) ($record['expires_at'] ?? 0));
        if (now()->greaterThanOrEqualTo($expiresAt)) {
            Cache::forget($otpKey);

            return back()->withErrors(['code' => 'Verification code is invalid or expired.']);
        }

        if (! Hash::check($validated['code'], $record['code_hash'])) {
            $record['attempts'] = ($record['attempts'] ?? 0) + 1;
            Cache::put($otpKey, $record, $expiresAt);

            return back()->withErrors(['code' => 'Verification code is incorrect.']);
        }

        if (User::query()->where('email', $pendingEmail)->where('id', '!=', $user->id)->exists()) {
            $this->clearPendingEmailChange($request, $user);

            return redirect()->route('account.show')->withErrors([
                'email' => 'Email address is already registered.',
            ]);
        }

        $user->update(['email' => $pendingEmail]);
        $this->clearPendingEmailChange($request, $user);
        Cache::forget($otpKey);

        return redirect()->route('account.show')->with('status', 'Email address updated.');
    }

    private function sendEmailChangeCode(Request $request, User $user, string $email): RedirectResponse
    {
        $emailHash = sha1($email);
        $cooldownKey = "email_change_otp_cooldown:{$user->id}:{$emailHash}";
        if (Cache::has($cooldownKey)) {
            return redirect()->route('account.show')->withErrors([
                'email' => 'Please wait 60 seconds before requesting another verification code.',
            ]);
        }

        $previousPendingEmail = $request->session()->get('pending_email_change');
        if (is_string($previousPendingEmail) && $previousPendingEmail !== $email) {
            Cache::forget($this->emailChangeOtpKey($user, $previousPendingEmail));
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expiresAt = now()->addMinutes(5);
        Cache::put($this->emailChangeOtpKey($user, $email), [
            'code_hash' => Hash::make($code),
            'attempts' => 0,
            'expires_at' => $expiresAt->timestamp,
        ], $expiresAt);
        $request->session()->put('pending_email_change', $email);

        $sent = app(EmailOtpService::class)->sendOtp(
            $email,
            $code,
            'Jmotor Apparel — Email Change Verification Code'
        );

        if ($sent) {
            Cache::put($cooldownKey, true, now()->addSeconds(60));
            $request->session()->forget('demo_email_change_otp_code');

            return redirect()->route('account.show')->with(
                'status',
                'Verification code sent to '.$email.'. Your current email remains unchanged until you verify it.'
            );
        }

        if (config('jmotor.otp_mode') === 'demo') {
            $request->session()->put('demo_email_change_otp_code', $code);
        } else {
            $request->session()->forget('demo_email_change_otp_code');
        }

        return redirect()->route('account.show')->withErrors([
            'email' => 'We could not send a verification code. Please try again.',
        ]);
    }

    private function clearPendingEmailChange(Request $request, User $user): void
    {
        $pendingEmail = $request->session()->get('pending_email_change');
        if (is_string($pendingEmail) && $pendingEmail !== '') {
            Cache::forget($this->emailChangeOtpKey($user, $pendingEmail));
        }

        $request->session()->forget(['pending_email_change', 'demo_email_change_otp_code']);
    }

    private function emailChangeOtpKey(User $user, string $email): string
    {
        return "email_change_otp:{$user->id}:".sha1($email);
    }

    public function requestPhoneChangeCode(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $request->merge([
            'new_phone' => PhoneHelper::normalize((string) $request->input('new_phone', '')),
        ]);

        $validated = $request->validate([
            'new_phone' => ['required', 'string', 'regex:/^09\d{9}$/'],
            'current_password' => ['required', 'string'],
        ], [
            'new_phone.regex' => 'Enter a valid Philippine mobile number (+63 9XXXXXXXXX).',
        ]);

        if (! $user->password_hash || ! Hash::check($validated['current_password'], $user->password_hash)) {
            return back()
                ->withInput($request->except('current_password'))
                ->withErrors(['current_password' => 'Your current password is incorrect.']);
        }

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
            'delivery_note' => ['nullable', 'string', 'max:255'],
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
            'delivery_note' => isset($validated['delivery_note']) && trim($validated['delivery_note']) !== ''
                ? trim($validated['delivery_note'])
                : null,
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
