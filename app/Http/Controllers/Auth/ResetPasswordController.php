<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Auth\ResetsPasswords;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;

class ResetPasswordController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Password Reset Controller
    |--------------------------------------------------------------------------
    |
    | This controller is responsible for handling password reset requests
    | and uses a simple trait to include this behavior. You're free to
    | explore this trait and override any methods you wish to tweak.
    |
    */

    use ResetsPasswords {
        sendResetFailedResponse as sendBrokerFailedResponse;
    }

    /**
     * Where to redirect users after resetting their password.
     *
     * @var string
     */
    protected $redirectTo = AppServiceProvider::HOME;

    /**
     * An unknown email is reported as a bad token, so the form does not reveal
     * which emails have an account.
     */
    protected function sendResetFailedResponse(Request $request, string $response): RedirectResponse
    {
        return $this->sendBrokerFailedResponse(
            $request,
            $response === Password::INVALID_USER ? Password::INVALID_TOKEN : $response,
        );
    }
}
