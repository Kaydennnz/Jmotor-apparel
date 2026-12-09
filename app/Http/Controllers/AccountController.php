<?php

namespace App\Http\Controllers;

use App\Models\Address;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function show(): View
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
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $validated = $request->validate([
            'display_name' => ['required', 'string', 'max:100'],
            'email' => ['nullable', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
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

        $validated = $request->validate([
            'recipient_name' => ['required', 'string', 'max:100'],
            'recipient_phone' => ['required', 'string', 'regex:/^09\d{9}$/'],
            'street_address' => ['required', 'string', 'max:255'],
            'barangay' => ['required', 'string', 'max:100'],
            'city' => ['required', 'string', 'max:100'],
            'province' => ['required', 'string', 'max:100'],
            'postal_code' => ['required', 'string', 'max:20'],
        ], [
            'recipient_phone.regex' => 'Enter a valid 11-digit Philippine mobile number (09XXXXXXXXX).',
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
