<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Auth\RegistersUsers;
use Illuminate\Support\Facades\Hash;
use Rahul900day\Captcha\Facades\Captcha;
use Rahul900day\Captcha\Rules\Captcha as CaptchaRule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;
use Laravel\Pennant\Feature;

class RegisterController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Register Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles the registration of new users as well as their
    | validation and creation. By default this controller uses a trait to
    | provide this functionality without requiring any additional code.
    |
    */

    use RegistersUsers;

    /**
     * Where to redirect users after registration.
     *
     * @var string
     */
    protected $redirectTo = AppServiceProvider::HOME;

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('guest');
        $this->middleware('throttle:5,1')->only('register');
    }

    /**
     * Show the registration form, reporting a misconfigured captcha.
     */
    public function showRegistrationForm()
    {
        if (Feature::active('captcha') && (! config('captcha.sitekey') || ! config('captcha.secret'))) {
            Log::error('Registration captcha is enabled but CAPTCHA_SITE_KEY or CAPTCHA_SECRET_KEY is empty; sign-ups will fail.');
        }

        return view('auth.register');
    }

    /**
     * Get a validator for an incoming registration request.
     */
    protected function validator(array $data): \Illuminate\Contracts\Validation\Validator
    {
        $validationRules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email:rfc,dns,strict,spoof,filter', 'max:255', 'unique:users'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            // Honeypot: hidden field that real users never fill in.
            'website_url' => ['prohibited'],
        ];

        if (Feature::active('captcha')) {
            $validationRules[Captcha::getResponseName()] = [
                'required',
                new CaptchaRule(),
            ];
        }

        return Validator::make($data, $validationRules, [
            'website_url.prohibited' => 'We could not process your registration. Please try again.',
        ]);
    }

    /**
     * Create a new user instance after a valid registration.
     */
    protected function create(array $data): User
    {
        return User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'showTutorial' => 1,
        ]);
    }
}
