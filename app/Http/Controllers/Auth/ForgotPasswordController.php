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
use Throwable;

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

    use SendsPasswordResetEmails;

    public function __construct()
    {
        $this->middleware('throttle:6,1,password-email')->only('sendResetLinkEmail');
    }

    /**
     * The response depends only on the submitted email and its own rate limit,
     * never on the broker's answer, so it does not reveal who has an account.
     */
    public function sendResetLinkEmail(Request $request): RedirectResponse|JsonResponse
    {
        $this->validateEmail($request);

        $key = 'password-reset:'.hash('sha256', Str::lower($request->input('email')));

        if (RateLimiter::hit($key, config('auth.passwords.users.throttle')) > 1) {
            return $this->sendResetLinkFailedResponse($request, Password::RESET_THROTTLED);
        }

        try {
            $this->broker()->sendResetLink($this->credentials($request));
        } catch (Throwable $exception) {
            report($exception);
        }

        return $this->sendResetLinkResponse($request, Password::RESET_LINK_SENT);
    }

    protected function sendResetLinkResponse(Request $request, string $response): RedirectResponse|JsonResponse
    {
        $message = 'If that email has an account, a reset link is on its way.';

        return $request->wantsJson()
            ? new JsonResponse(['message' => $message], 200)
            : back()->with('success', $message);
    }
}
