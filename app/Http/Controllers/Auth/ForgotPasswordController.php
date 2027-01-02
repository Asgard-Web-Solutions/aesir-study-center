<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\SendsPasswordResetEmails;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class ForgotPasswordController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Password Reset Controller
    |--------------------------------------------------------------------------
    |
    | This controller is responsible for handling password reset emails and
    | includes a trait which assists in sending these notifications from
    | your application to your users. Feel free to explore this trait.
    |
    */

    use SendsPasswordResetEmails {
        sendResetLinkFailedResponse as sendBrokerFailedResponse;
    }

    protected function sendResetLinkResponse(Request $request, string $response): RedirectResponse|JsonResponse
    {
        $message = 'If that email has an account, a reset link is on its way.';

        return $request->wantsJson()
            ? new JsonResponse(['message' => $message], 200)
            : back()->with('success', $message);
    }

    /**
     * An unknown email gets the same responses as a known one, including the
     * throttle, so the form does not reveal which emails have an account.
     */
    protected function sendResetLinkFailedResponse(Request $request, string $response): RedirectResponse|JsonResponse
    {
        if ($response !== Password::INVALID_USER) {
            return $this->sendBrokerFailedResponse($request, $response);
        }

        $firstAttempt = RateLimiter::attempt(
            'password-reset:'.Str::lower($request->input('email')),
            1,
            fn () => true,
            config('auth.passwords.users.throttle'),
        );

        return $firstAttempt
            ? $this->sendResetLinkResponse($request, Password::RESET_LINK_SENT)
            : $this->sendBrokerFailedResponse($request, Password::RESET_THROTTLED);
    }
}
