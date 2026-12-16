<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Notifications\VerifyEmailChange;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
            'passkeys' => $request->user()->passkeys()->latest()->get(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();
        $email = $validated['email'];
        unset($validated['email']);

        $user->fill($validated);

        $emailChanged = $email !== $user->email;
        $user->pending_email = $emailChanged ? $email : null;
        $user->save();

        if ($emailChanged) {
            $verificationUrl = URL::temporarySignedRoute(
                'email.change.verify',
                now()->addMinutes(60),
                ['id' => $user->id, 'hash' => sha1($user->pending_email)]
            );

            Notification::route('mail', $user->pending_email)
                ->notify(new VerifyEmailChange($verificationUrl));

            $message = 'アカウント情報を更新しました。新しいメールアドレスに確認リンクを送信しました。リンクを開くまでメールアドレスは変更されません。';
        } else {
            $message = 'アカウント情報を更新しました。投稿情報を作成するには、ナビゲーションリンク↑↑の「新規投稿」をおしてください。';
        }

        return Redirect::route('profile.edit')
            ->with('status', 'profile-updated')
            ->with('feedback.success', $message);
    }

    /**
     * Update the user's specialities.
     */
    public function updateSpecialities(Request $request): RedirectResponse
    {
        $request->validate([
            'specialities' => ['array'],
            'specialities.*' => ['exists:specialities,id'],
        ]);

        $request->user()->specialities()->sync($request->input('specialities', []));

        return Redirect::route('profile.edit')->with('status', 'profile-updated')->with('feedback.success', '専門分野を更新しました。');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
