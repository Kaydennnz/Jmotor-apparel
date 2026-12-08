<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\VerificationCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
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

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'phone' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $user = User::query()->where('phone', $credentials['phone'])->first();

        if (! $user || ! $user->password_hash || ! $user->is_active || ! Hash::check($credentials['password'], $user->password_hash)) {
            return back()
                ->withInput($request->only('phone'))
                ->withErrors(['phone' => 'Invalid phone number or password.']);
        }

        Auth::login($user);
        $request->session()->regenerate();

        return $this->redirectForRole($user->role);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'You have been signed out.');
    }

    public function showRegister(Request $request): View|RedirectResponse
    {
        if (Auth::check()) {
            return $this->redirectForRole(Auth::user()->role);
        }

        $verifiedPhone = $request->session()->get('verified_phone');
        $pendingPhone = $request->session()->get('pending_phone');

        $step = 1;
        if ($verifiedPhone) {
            $step = 3;
        } elseif ($pendingPhone) {
            $step = 2;
        }

        return view('auth.register', [
            'step' => $step,
            'pendingPhone' => $pendingPhone,
            'verifiedPhone' => $verifiedPhone,
            'demoCode' => $request->session()->get('demo_otp_code'),
        ]);
    }

    public function requestCode(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'regex:/^09\d{9}$/'],
        ], [
            'phone.regex' => 'Enter a valid 11-digit Philippine mobile number (09XXXXXXXXX).',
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

        $request->session()->forget('verified_phone');
        $request->session()->put('pending_phone', $phone);

        if (config('jmotor.otp_mode') === 'demo') {
            $request->session()->put('demo_otp_code', $code);
        } else {
            $request->session()->forget('demo_otp_code');
        }

        return redirect()->route('register')->with('status', 'Verification code sent to '.$phone.'.');
    }

    public function verifyCode(Request $request): RedirectResponse
    {
        $phone = $request->input('phone', $request->session()->get('pending_phone'));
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
        $request->session()->forget(['pending_phone', 'verified_phone', 'demo_otp_code']);

        return redirect()->route('register');
    }

    public function register(Request $request): RedirectResponse
    {
        $phone = $request->session()->get('verified_phone');
        if (! $phone) {
            return redirect()->route('register')->withErrors([
                'phone' => 'Verify your phone number first.',
            ]);
        }

        $validated = $request->validate([
            'first_name' => ['required_without:display_name', 'nullable', 'string', 'max:40'],
            'middle_name' => ['nullable', 'string', 'max:30'],
            'last_name' => ['required_without:display_name', 'nullable', 'string', 'max:40'],
            'display_name' => ['nullable', 'string', 'max:100'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $fullName = isset($validated['first_name'])
            ? trim(implode(' ', array_filter([
                trim((string) $validated['first_name']),
                trim((string) ($validated['middle_name'] ?? '')),
                trim((string) ($validated['last_name'] ?? '')),
            ])))
            : trim((string) $validated['display_name']);

        if (User::query()->where('phone', $phone)->exists()) {
            $request->session()->forget('verified_phone');

            return redirect()->route('register')->withErrors([
                'phone' => 'Phone number is already registered.',
            ]);
        }

        $user = User::query()->create([
            'phone' => $phone,
            'password_hash' => $validated['password'],
            'display_name' => mb_substr($fullName, 0, 100),
            'role' => 'customer',
            'phone_verified' => true,
            'is_active' => true,
        ]);

        $request->session()->forget('verified_phone');
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('catalog');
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
