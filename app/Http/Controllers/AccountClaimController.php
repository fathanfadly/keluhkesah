<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class AccountClaimController extends Controller
{
    public function show(string $token): Response
    {
        $user = $this->resolveValidTokenUser($token);
        $isPlaceholderEmail = str_ends_with(strtolower($user->email), '@customer.keluhkesah.my.id');

        return Inertia::render('Auth/ClaimAccount', [
            'token' => $token,
            'customer' => [
                'name' => $user->name,
                'email' => $isPlaceholderEmail ? '' : $user->email,
                'placeholder_email' => $isPlaceholderEmail ? $user->email : null,
                'phone' => $user->phone,
                'businesses' => $user->businesses()->pluck('name')->all(),
            ],
        ]);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        $user = $this->resolveValidTokenUser($token);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:191', 'unique:users,email,'.$user->id],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'email.required' => 'Masukkan alamat email aktif Anda untuk login ke dashboard.',
            'email.unique' => 'Email ini sudah digunakan oleh akun lain.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
        ]);

        $user->forceFill([
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'password' => $validated['password'],
            'claim_token' => null,
            'claim_token_expires_at' => null,
            'email_verified_at' => $user->email_verified_at ?: now(),
        ])->save();

        Auth::login($user, true);
        $request->session()->regenerate();

        $brandName = (string) app(\App\Services\SiteConfigService::class)->get('brand_name', config('app.name'));

        return redirect()
            ->route('dashboard')
            ->with('success', "Akun berhasil diaktifkan! Selamat datang di Dashboard {$brandName}.");
    }

    protected function resolveValidTokenUser(string $token): User
    {
        $user = User::query()
            ->where('claim_token', trim($token))
            ->firstOrFail();

        if ($user->claim_token_expires_at && $user->claim_token_expires_at->isPast()) {
            $brandName = (string) app(\App\Services\SiteConfigService::class)->get('brand_name', config('app.name'));
            abort(410, "Tautan aktivasi akun sudah kedaluwarsa. Hubungi Admin {$brandName} untuk tautan baru.");
        }

        return $user;
    }
}
