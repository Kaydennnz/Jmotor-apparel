<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\VerificationCode;
use App\Services\EmailOtpService;
use App\Services\SmsService;
use App\Support\PhoneHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator as ValidationValidator;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return $this->redirectForRole(Auth::user()->role);
        }

        return view('auth.login');
    }

    public function showPanelLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return $this->redirectForRole(Auth::user()->role);
        }

        return view('auth.panel-login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'phone' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $identifier = trim($credentials['phone']);
        if (str_contains($identifier, '@')) {
            $user = User::query()->where('email', strtolower($identifier))->first();
        } else {
            $normalized = PhoneHelper::normalize($identifier);
            $user = User::query()->where('phone', $normalized)->first();
        }

        if (! $user || ! $user->password_hash || ! $user->is_active || ! Hash::check($credentials['password'], $user->password_hash)) {
            return back()
                ->withInput($request->only('phone'))
                ->withErrors(['phone' => 'Invalid phone/email or password.']);
        }

        if ($user->role !== 'customer') {
            return back()
                ->withInput($request->only('phone'))
                ->withErrors(['phone' => 'Staff and Admin accounts must sign in at the Staff & Admin Portal.']);
        }

        Auth::login($user);
        $request->session()->regenerate();

        if ($user->role === 'staff' && $user->must_change_password) {
            return redirect()->route('panel.first-setup');
        }

        return $this->redirectForRole($user->role);
    }

    public function panelLogin(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'identifier' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $identifier = trim($credentials['identifier']);
        if (str_contains($identifier, '@')) {
            $user = User::query()->where('email', strtolower($identifier))->first();
        } else {
            $normalizedPhone = PhoneHelper::normalize($identifier);
            $user = User::query()
                ->where('username', $identifier)
                ->orWhere('phone', $normalizedPhone)
                ->first();
        }

        if (! $user || ! $user->password_hash || ! $user->is_active || ! Hash::check($credentials['password'], $user->password_hash)) {
            return back()
                ->withInput($request->only('identifier'))
                ->withErrors(['identifier' => 'Invalid username, email, or password.']);
        }

        if (! in_array($user->role, ['staff', 'admin'], true)) {
            return back()
                ->withInput($request->only('identifier'))
                ->withErrors(['identifier' => 'This portal is for Staff and Admin accounts only.']);
        }

        Auth::login($user);
        $request->session()->regenerate();

        if ($user->role === 'staff' && $user->must_change_password) {
            return redirect()->route('panel.first-setup');
        }

        return $this->redirectForRole($user->role);
    }

    public function logout(Request $request): RedirectResponse
    {
        $wasPanel = in_array(Auth::user()?->role, ['staff', 'admin'], true);

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route($wasPanel ? 'panel.login' : 'login')
            ->with('status', 'You have been signed out.');
    }

    public function showRegister(Request $request): View|RedirectResponse
    {
        if (Auth::check()) {
            return $this->redirectForRole(Auth::user()->role);
        }

        $verifiedPhone = $request->session()->get('verified_phone');
        $verifiedEmail = $request->session()->get('verified_email');
        $pendingPhone = $request->session()->get('pending_phone');
        $pendingEmail = $request->session()->get('pending_email');

        $step = 1;
        if ($verifiedPhone || $verifiedEmail) {
            $step = 3;
        } elseif ($pendingPhone || $pendingEmail) {
            $step = 2;
        }

        return view('auth.register', [
            'step' => $step,
            'regMethod' => $pendingEmail || $verifiedEmail ? 'email' : 'phone',
            'pendingPhone' => $pendingPhone,
            'pendingEmail' => $pendingEmail,
            'verifiedPhone' => $verifiedPhone,
            'verifiedEmail' => $verifiedEmail,
            'demoCode' => $request->session()->get('demo_otp_code'),
        ]);
    }

    public function requestCode(Request $request): RedirectResponse
    {
        $method = $request->input('method', 'phone') === 'email' ? 'email' : 'phone';

        if ($method === 'email') {
            $validated = $request->validate([
                'email' => ['required', 'string', 'email:filter', 'max:255'],
            ]);

            $email = strtolower(trim($validated['email']));
            if (User::query()->where('email', $email)->exists()) {
                return back()->withInput()->withErrors([
                    'email' => 'Email address is already registered.',
                ]);
            }

            $keyHash = sha1($email);
            if (Cache::has("email_otp_cooldown:{$keyHash}")) {
                return back()->withInput()->withErrors([
                    'email' => 'Please wait 60 seconds before requesting another verification code.',
                ]);
            }

            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            Cache::put("email_otp:{$keyHash}", [
                'code_hash' => Hash::make($code),
                'attempts' => 0,
            ], now()->addMinutes(5));
            $sentReal = app(EmailOtpService::class)->sendOtp(
                $email,
                $code,
                'Jmotor Apparel — Email Verification Code'
            );
            if ($sentReal) {
                Cache::put("email_otp_cooldown:{$keyHash}", true, now()->addSeconds(60));
            }

            $request->session()->forget(['verified_phone', 'verified_email', 'pending_phone']);
            $request->session()->put('pending_email', $email);

            if (! $sentReal && config('jmotor.otp_mode') === 'demo') {
                $request->session()->put('demo_otp_code', $code);
            } else {
                $request->session()->forget('demo_otp_code');
            }

            if ($sentReal) {
                return redirect()->route('register')->with('status', 'Verification code sent to '.$email.'.');
            }

            return redirect()->route('register')->withErrors([
                'email' => 'We could not send a verification code. Please try again.',
            ]);
        }

        $normalizedPhone = PhoneHelper::normalize((string) $request->input('phone', ''));
        $request->merge(['phone' => $normalizedPhone]);

        $validated = $request->validate([
            'phone' => ['required', 'string', 'regex:/^09\d{9}$/'],
        ], [
            'phone.regex' => 'Enter a valid Philippine mobile number (+63 9XXXXXXXXX).',
        ]);

        $phone = $validated['phone'];

        if (User::query()->where('phone', $phone)->exists()) {
            return back()->withInput()->withErrors([
                'phone' => 'Phone number is already registered.',
            ]);
        }

        $recent = VerificationCode::query()
            ->where('phone', $phone)
            ->where('created_at', '>', now()->subSeconds(60))
            ->exists();

        $previousSendFailed = $request->session()->get('registration_sms_failed_phone') === $phone;
        if ($recent && ! $previousSendFailed) {
            return back()->withInput()->withErrors([
                'phone' => 'Please wait 60 seconds before requesting another verification code.',
            ]);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        VerificationCode::query()
            ->where('phone', $phone)
            ->where('used', false)
            ->update(['used' => true]);

        VerificationCode::query()->create([
            'phone' => $phone,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(5),
            'attempts' => 0,
            'used' => false,
            'created_at' => now(),
        ]);

        $request->session()->forget(['verified_phone', 'verified_email', 'pending_email']);
        $request->session()->put('pending_phone', $phone);

        $sms = app(SmsService::class);
        $sentSms = $sms->sendOtp($phone, $code);

        if ($sms->shouldStoreDemoCode($sentSms)) {
            $request->session()->put('demo_otp_code', $code);
        } else {
            $request->session()->forget('demo_otp_code');
        }

        if ($sentSms) {
            $request->session()->forget('registration_sms_failed_phone');

            return redirect()->route('register')->with('status', 'Verification code sent to '.$phone.'.');
        }

        $request->session()->put('registration_sms_failed_phone', $phone);

        if ($request->session()->has('demo_otp_code')) {
            return redirect()->route('register')->with('status', 'SMS failed. A demo code is shown.');
        }

        return redirect()->route('register')->withErrors([
            'phone' => 'SMS could not be sent. Please try again.',
        ]);
    }

    public function verifyCode(Request $request): RedirectResponse
    {
        $pendingEmail = $request->session()->get('pending_email');
        if ($pendingEmail) {
            $validated = $request->validate([
                'code' => ['required', 'string', 'regex:/^\d{6}$/'],
            ], [
                'code.regex' => 'Enter a valid six-digit verification code.',
            ]);

            $keyHash = sha1($pendingEmail);
            $record = Cache::get("email_otp:{$keyHash}");
            if (! is_array($record) || empty($record['code_hash'])) {
                return back()->withErrors(['code' => 'Verification code is invalid or expired.']);
            }

            if (($record['attempts'] ?? 0) >= 5) {
                return back()->withErrors(['code' => 'Too many verification attempts. Request a new code.']);
            }

            if (! Hash::check($validated['code'], $record['code_hash'])) {
                $record['attempts'] = ($record['attempts'] ?? 0) + 1;
                Cache::put("email_otp:{$keyHash}", $record, now()->addMinutes(5));

                return back()->withErrors(['code' => 'Verification code is incorrect.']);
            }

            Cache::forget("email_otp:{$keyHash}");
            $request->session()->forget(['pending_email', 'demo_otp_code']);
            $request->session()->put('verified_email', $pendingEmail);

            return redirect()->route('register')->with('status', 'Email verified. Complete your account details.');
        }

        $phone = PhoneHelper::normalize((string) $request->input('phone', $request->session()->get('pending_phone', '')));
        $request->merge(['phone' => $phone]);

        $validated = $request->validate([
            'phone' => ['required', 'string', 'regex:/^09\d{9}$/'],
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
        ], [
            'code.regex' => 'Enter a valid six-digit verification code.',
        ]);

        $verification = VerificationCode::query()
            ->where('phone', $validated['phone'])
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

        $verification->update(['used' => true]);
        $request->session()->forget(['pending_phone', 'demo_otp_code']);
        $request->session()->put('verified_phone', $validated['phone']);

        return redirect()->route('register')->with('status', 'Phone verified. Complete your account details.');
    }

    public function resetRegistrationPhone(Request $request): RedirectResponse
    {
        $request->session()->forget(['pending_phone', 'pending_email', 'verified_phone', 'verified_email', 'demo_otp_code']);

        return redirect()->route('register');
    }

    public function register(Request $request): RedirectResponse
    {
        $verifiedPhone = $request->session()->get('verified_phone');
        $verifiedEmail = $request->session()->get('verified_email');

        if (! $verifiedPhone && ! $verifiedEmail) {
            return redirect()->route('register')->withErrors([
                'phone' => 'Verify your phone number or email first.',
            ]);
        }

        if ($request->filled('phone')) {
            $request->merge(['phone' => PhoneHelper::normalize((string) $request->input('phone'))]);
        }

        $rules = [
            'first_name' => ['required_without:display_name', 'nullable', 'string', 'max:40'],
            'middle_name' => ['nullable', 'string', 'max:30'],
            'last_name' => ['required_without:display_name', 'nullable', 'string', 'max:40'],
            'display_name' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'regex:/^09\d{9}$/', 'unique:users,phone'],
            'email' => ['nullable', 'string', 'email:filter', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ];
        $validator = Validator::make($request->all(), $rules, [
            'phone.regex' => 'Enter a valid Philippine mobile number (+63 9XXXXXXXXX).',
        ]);
        $validator->after(function (ValidationValidator $validator) use ($request): void {
            $nameParts = array_map(
                fn (string $field): string => is_string($request->input($field))
                    ? trim($request->input($field))
                    : '',
                ['first_name', 'middle_name', 'last_name']
            );
            $hasNameParts = collect($nameParts)->contains(fn (string $part): bool => $part !== '');
            $fullName = $hasNameParts
                ? implode(' ', array_filter($nameParts, fn (string $part): bool => $part !== ''))
                : (is_string($request->input('display_name'))
                    ? trim($request->input('display_name'))
                    : '');

            if ($hasNameParts && $nameParts[0] === '') {
                $validator->errors()->add('first_name', 'First name is required when entering name parts.');
            }
            if ($hasNameParts && $nameParts[2] === '') {
                $validator->errors()->add('last_name', 'Last name is required when entering name parts.');
            }
            if ($fullName === '') {
                $validator->errors()->add('first_name', 'First name is required.');
                $validator->errors()->add('last_name', 'Last name is required.');
            }

            if (mb_strlen($fullName) > 100) {
                $validator->errors()->add('first_name', 'The combined name must not exceed 100 characters.');
            }
        });
        $validated = $validator->validate();

        $nameParts = [
            trim((string) ($validated['first_name'] ?? '')),
            trim((string) ($validated['middle_name'] ?? '')),
            trim((string) ($validated['last_name'] ?? '')),
        ];
        $hasNameParts = collect($nameParts)->contains(fn (string $part): bool => $part !== '');
        $fullName = $hasNameParts
            ? trim(implode(' ', array_filter([
                $nameParts[0],
                $nameParts[1],
                $nameParts[2],
            ], fn (string $part): bool => $part !== '')))
            : trim((string) $validated['display_name']);

        $finalPhone = $verifiedPhone ?: ($validated['phone'] ?? null);
        $finalEmail = $verifiedEmail ?: (
            isset($validated['email']) && trim($validated['email']) !== ''
                ? strtolower(trim($validated['email']))
                : null
        );

        if ($finalPhone && User::query()->where('phone', $finalPhone)->exists()) {
            $request->session()->forget(['verified_phone', 'verified_email']);

            return redirect()->route('register')->withErrors([
                'phone' => 'Phone number is already registered.',
            ]);
        }

        if ($finalEmail && User::query()->where('email', $finalEmail)->exists()) {
            $request->session()->forget(['verified_phone', 'verified_email']);

            return redirect()->route('register')->withErrors([
                'email' => 'Email address is already registered.',
            ]);
        }

        $user = User::query()->create([
            'phone' => $finalPhone,
            'email' => $finalEmail,
            'password_hash' => $validated['password'],
            'first_name' => $hasNameParts ? $nameParts[0] : null,
            'middle_name' => $hasNameParts && $nameParts[1] !== '' ? $nameParts[1] : null,
            'last_name' => $hasNameParts ? $nameParts[2] : null,
            'display_name' => $fullName,
            'role' => 'customer',
            'phone_verified' => (bool) $verifiedPhone,
            'is_active' => true,
        ]);

        $request->session()->forget(['verified_phone', 'verified_email']);
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('catalog');
    }

    public function showForgotPassword(): View|RedirectResponse
    {
        if (Auth::check()) {
            return $this->redirectForRole(Auth::user()->role);
        }

        return view('auth.forgot-password');
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        $email = strtolower(trim($validated['email']));
        $user = User::query()
            ->where('email', $email)
            ->where('is_active', true)
            ->first();

        if (! $user) {
            return back()->with('status', 'If an active account with that email exists, a password reset link has been sent.');
        }

        $plainToken = Str::random(64);
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $email],
            [
                'token' => Hash::make($plainToken),
                'created_at' => now(),
            ]
        );

        $resetUrl = route('password.reset', ['token' => $plainToken, 'email' => $email]);
        $sentRealEmail = false;

        try {
            if (config('mail.default') !== 'log') {
                Mail::raw(
                    "Hello {$user->display_name},\n\nWe received a request to reset your Jmotor Apparel password.\n\nReset your password here:\n{$resetUrl}\n\nThis link expires in 60 minutes. If you did not request this, you can ignore this email.",
                    function ($message) use ($email, $user) {
                        $message->to($email, $user->display_name)
                            ->subject('Reset Your Jmotor Apparel Password');
                    }
                );
                $sentRealEmail = true;
            }
        } catch (\Throwable $e) {
            Log::warning('Password reset email failed; using fallback notice.', [
                'email' => $email,
                'error' => $e->getMessage(),
            ]);
        }

        $redirect = back()->with('status', 'If an active account with that email exists, a password reset link has been sent.');
        if (! $sentRealEmail && config('jmotor.otp_mode') === 'demo') {
            $redirect->with('demo_reset_url', $resetUrl);
        }

        return $redirect;
    }

    public function showResetPassword(Request $request, string $token): View|RedirectResponse
    {
        if (Auth::check()) {
            return $this->redirectForRole(Auth::user()->role);
        }

        return view('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function resetPassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $email = strtolower(trim($validated['email']));
        $record = DB::table('password_reset_tokens')->where('email', $email)->first();

        if (! $record || ! Hash::check($validated['token'], $record->token)) {
            return back()->withInput($request->only('email'))
                ->withErrors(['email' => 'This password reset link is invalid or has expired.']);
        }

        if ($record->created_at && now()->parse($record->created_at)->lt(now()->subMinutes(60))) {
            DB::table('password_reset_tokens')->where('email', $email)->delete();

            return back()->withInput($request->only('email'))
                ->withErrors(['email' => 'This password reset link has expired. Please request a new one.']);
        }

        $user = User::query()->where('email', $email)->where('is_active', true)->first();
        if (! $user) {
            return back()->withErrors(['email' => 'Account not found or inactive.']);
        }

        $user->update(['password_hash' => $validated['password']]);
        DB::table('password_reset_tokens')->where('email', $email)->delete();

        $loginRoute = in_array($user->role, ['staff', 'admin'], true) ? 'panel.login' : 'login';

        return redirect()->route($loginRoute)->with('status', 'Your password has been reset. You can now log in.');
    }

    public function requestPhonePasswordReset(Request $request): RedirectResponse
    {
        $normalizedPhone = PhoneHelper::normalize((string) $request->input('phone', ''));
        $request->merge(['phone' => $normalizedPhone]);

        $validated = $request->validate([
            'phone' => ['required', 'string', 'regex:/^09\d{9}$/'],
        ], [
            'phone.regex' => 'Enter a valid Philippine mobile number (+63 9XXXXXXXXX).',
        ]);

        $phone = $validated['phone'];
        $user = User::query()->where('phone', $phone)->where('is_active', true)->first();
        if (! $user) {
            return back()->withInput()->withErrors([
                'phone' => 'No active account found with that mobile number.',
            ]);
        }

        $recent = VerificationCode::query()
            ->where('phone', $phone)
            ->where('created_at', '>', now()->subSeconds(60))
            ->exists();

        if ($recent) {
            return back()->withInput()->withErrors([
                'phone' => 'Please wait 60 seconds before requesting another verification code.',
            ]);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        VerificationCode::query()
            ->where('phone', $phone)
            ->where('used', false)
            ->update(['used' => true]);

        VerificationCode::query()->create([
            'phone' => $phone,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(5),
            'attempts' => 0,
            'used' => false,
            'created_at' => now(),
        ]);

        $request->session()->put('pending_reset_phone', $phone);

        $sms = app(SmsService::class);
        $sentSms = $sms->sendOtp($phone, $code);

        if ($sms->shouldStoreDemoCode($sentSms)) {
            $request->session()->put('demo_reset_otp_code', $code);
        } else {
            $request->session()->forget('demo_reset_otp_code');
        }

        return redirect()->route('password.request', ['method' => 'phone'])
            ->with('status', 'Verification code sent to '.$phone.'.');
    }

    public function resetPasswordByPhone(Request $request): RedirectResponse
    {
        $phone = $request->session()->get('pending_reset_phone');
        if (! $phone) {
            return redirect()->route('password.request', ['method' => 'phone'])
                ->withErrors(['phone' => 'Request a verification code first.']);
        }

        $validated = $request->validate([
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'code.regex' => 'Enter a valid six-digit verification code.',
        ]);

        $verification = VerificationCode::query()
            ->where('phone', $phone)
            ->where('used', false)
            ->orderByDesc('id')
            ->first();

        if (! $verification || $verification->expires_at->isPast()) {
            return back()->withErrors(['code' => 'Verification code is invalid or expired.']);
        }

        if ($verification->attempts >= 5) {
            return back()->withErrors(['code' => 'Too many verification attempts. Request a new code.']);
        }

        if (! Hash::check($validated['code'], $verification->code_hash)) {
            $verification->increment('attempts');

            return back()->withErrors(['code' => 'Verification code is incorrect.']);
        }

        $user = User::query()->where('phone', $phone)->where('is_active', true)->first();
        if (! $user) {
            return back()->withErrors(['phone' => 'Account not found or inactive.']);
        }

        $verification->update(['used' => true]);
        $user->update(['password_hash' => $validated['password']]);
        $request->session()->forget(['pending_reset_phone', 'demo_reset_otp_code']);

        $loginRoute = in_array($user->role, ['staff', 'admin'], true) ? 'panel.login' : 'login';

        return redirect()->route($loginRoute)->with('status', 'Your password has been reset. You can now log in.');
    }

    public function clearPhonePasswordReset(Request $request): RedirectResponse
    {
        $request->session()->forget(['pending_reset_phone', 'demo_reset_otp_code']);

        return redirect()->route('password.request', ['method' => 'phone']);
    }

    private function redirectForRole(string $role): RedirectResponse
    {
        return match ($role) {
            'admin' => redirect()->route('admin.dashboard'),
            'staff' => redirect()->route('staff.orders'),
            default => redirect()->route('catalog'),
        };
    }
}
