<?php

namespace App\Http\Controllers;

use App\Services\ExpertInvitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class InvitationController extends Controller
{
    public function show(string $token, ExpertInvitation $invitation): Response
    {
        try {
            $invitation->open($token);
        } catch (NotFoundHttpException) {
            return $this->unavailable();
        }

        return response()->view('auth.invitation', ['token' => $token])
            ->header('Cache-Control', 'no-store')
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function store(Request $request, string $token, ExpertInvitation $invitation): RedirectResponse|Response
    {
        $data = $request->validate([
            'password' => ['required', 'string', 'confirmed', Password::min(8), 'max:72'],
        ], [
            'password.required' => 'رمز عبور را وارد کنید.',
            'password.confirmed' => 'رمز عبور و تکرار آن یکسان نیستند.',
            'password.min' => 'رمز عبور باید حداقل ۸ نویسه باشد.',
            'password.max' => 'رمز عبور بیش از حد بلند است.',
        ]);

        try {
            $invitation->accept($token, $data['password']);
        } catch (NotFoundHttpException) {
            return $this->unavailable();
        }

        return redirect()->route('login')->with('status', 'حساب فعال شد. با شماره موبایل و رمز خود وارد شوید.');
    }

    private function unavailable(): Response
    {
        return response()->view('auth.invitation', ['token' => null], 404)
            ->header('Cache-Control', 'no-store')
            ->header('Referrer-Policy', 'no-referrer');
    }
}
