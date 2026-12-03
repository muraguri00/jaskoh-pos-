<?php

use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\ProfileController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware('auth')->group(function () {

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('settings/profile/avatar', [ProfileController::class, 'uploadAvatar'])->name('profile.avatar.update');
    Route::delete('settings/profile/avatar', [ProfileController::class, 'destroyAvatar'])->name('profile.avatar.destroy');
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('settings/password', [PasswordController::class, 'update'])->name('password.update');

    Route::get('settings/appearance', function () {
        return Inertia::render('settings/Appearance');
    })->name('appearance');

    Route::match(['patch', 'post'], 'settings/appearance', function (Request $request) {
        $validated = $request->validate([
            'color_theme' => ['nullable', 'string'],
            'app_style' => ['nullable', 'string', 'in:vega,nova,maia,lyra,mira'],
            'font_family' => ['nullable', 'string', 'in:instrument-sans,inter,plus-jakarta-sans,space-grotesk,urbanist,syne,outfit,manrope,dm-sans,sora'],
            'appearance' => ['nullable', 'string', 'in:light,dark,system'],
            'custom_gradient' => ['nullable', 'array'],
            'custom_gradient.c1' => ['nullable', 'string', 'max:25'],
            'custom_gradient.c2' => ['nullable', 'string', 'max:25'],
            'custom_gradient.c3' => ['nullable', 'string', 'max:25'],
            'custom_gradient.direction' => ['nullable', 'string', 'max:25'],
        ]);

        $user = $request->user();
        if ($user) {
            $current = is_array($user->theme_preference) ? $user->theme_preference : [];
            $updated = array_merge($current, array_filter($validated, fn ($v) => ! is_null($v)));
            $user->update(['theme_preference' => $updated]);
        }

        return response()->json([
            'success' => true,
            'theme_preference' => $user?->theme_preference,
        ]);
    })->name('appearance.update');
});
