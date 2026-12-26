<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Profile/Edit', [
            'profile' => [
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'role' => $user->role,
                'is_demo' => $user->isDemo(),
                'digital_qr_quota' => (int) $user->digital_qr_quota,
                'digital_qr_quota_total' => (int) $user->digital_qr_quota_total,
                'created_at_formatted' => $user->created_at?->translatedFormat('d F Y'),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->isDemo()) {
            return back()->with('error', 'Akun Demo tidak dapat mengubah profil. Buat akun permanen terlebih dahulu.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9+\-\s()]*$/'],
        ], [
            'name.required' => 'Nama lengkap wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email ini sudah digunakan akun lain.',
            'phone.regex' => 'Format nomor WhatsApp hanya boleh berisi angka, spasi, +, atau tanda hubung.',
        ]);

        $emailChanged = strtolower(trim($validated['email'])) !== strtolower($user->email);

        $user->forceFill([
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'phone' => filled($validated['phone'] ?? null) ? trim((string) $validated['phone']) : null,
            'email_verified_at' => $emailChanged ? null : $user->email_verified_at,
        ])->save();

        return back()->with('success', 'Profil akun berhasil diperbarui.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->isDemo()) {
            return back()->with('error', 'Akun Demo tidak dapat mengubah kata sandi. Buat akun permanen terlebih dahulu.');
        }

        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ], [
            'current_password.required' => 'Kata sandi saat ini wajib diisi.',
            'current_password.current_password' => 'Kata sandi saat ini tidak sesuai.',
            'password.required' => 'Kata sandi baru wajib diisi.',
            'password.confirmed' => 'Konfirmasi kata sandi baru tidak cocok.',
            'password.min' => 'Kata sandi baru minimal 8 karakter.',
        ]);

        $user->forceFill([
            'password' => $validated['password'],
        ])->save();

        return back()->with('success', 'Kata sandi akun berhasil diperbarui.');
    }
}
