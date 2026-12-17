<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use App\Models\AdminUser;
use App\Services\FirstAdminBootstrap;
use App\Services\LocaleResolver;


class userInfo extends Controller
{
    private const DUMMY_PASSWORD_HASH = '$2y$12$J6fOuR7YC0Jygc.sMWaOsO5xaaL9XfovV4yWMw1erZ4rNkEsP91qW';

    //user login & rge form str
    public function userLogin(){
        return view('userInfo.userLogin', ['firstRunOpen' => FirstAdminBootstrap::firstRunOpen()]);
    }

    public function adminLogin(Request $req){
        $input = $req->validate([
            // One field accepts an email address or a Bangladeshi mobile number.
            'userMail' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);
        $identifier = trim($input['userMail']);
        $mobile = str_contains($identifier, '@') ? null : self::normalizeMobile($identifier);

        if (str_contains($identifier, '@')) {
            $req->validate(['userMail' => ['email']]);
        } elseif ($mobile === null) {
            throw ValidationException::withMessages([
                'userMail' => __('authentication.login_identifier_invalid'),
            ]);
        }

        $ipKey = 'admin-login:ip:'.$req->ip();
        $loginKey = $ipKey.':user:'.($mobile ?? mb_strtolower($identifier));

        if (RateLimiter::tooManyAttempts($ipKey, 20) || RateLimiter::tooManyAttempts($loginKey, 5)) {
            $seconds = max(RateLimiter::availableIn($ipKey), RateLimiter::availableIn($loginKey), 1);

            return response()
                ->view('userInfo.userLogin', [
                    'firstRunOpen' => FirstAdminBootstrap::firstRunOpen(),
                    'throttleSeconds' => $seconds,
                ], 429)
                ->header('Retry-After', (string) $seconds);
        }

        $admin = $mobile === null
            ? AdminUser::query()->where('mail', $identifier)->first()
            : self::findAdminByMobile($mobile);
        $passwordHash = $admin?->password ?? self::DUMMY_PASSWORD_HASH;
        $passwordIsValid = Hash::check($input['password'], $passwordHash);

        if ($admin && $passwordIsValid) {
            // Regenerate session to prevent fixation
            $req->session()->regenerate(true);

            Auth::guard('admin')->login($admin);
            RateLimiter::clear($loginKey);
            // keep legacy session keys for other code paths
            session()->put('pos', $admin->id);
            session()->put('pos_user_id', $admin->id);

            return redirect()->route('dashboard');
        }

        RateLimiter::hit($ipKey, 60);
        RateLimiter::hit($loginKey, 60);

        return back()->with('login_notice', ['type' => 'error', 'key' => 'invalid_credentials']);
        
    }

    /**
     * Normalises a Bangladeshi mobile number to 01XXXXXXXXX (11 digits). Accepts Bangla digits,
     * spaces, dashes and a +880 / 880 / 0088 prefix. Returns null when it is not a mobile number.
     */
    public static function normalizeMobile(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $digits = strtr($value, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
        if (preg_match('/[^0-9+\-\s().]/u', $digits)) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $digits);
        if (str_starts_with($digits, '0088')) {
            $digits = substr($digits, 4);
        } elseif (str_starts_with($digits, '880')) {
            $digits = substr($digits, 2);
        }

        return preg_match('/^01[3-9]\d{8}$/', $digits) ? $digits : null;
    }

    /**
     * Finds the one admin whose contact number is this mobile number. Numbers are stored in
     * free form (dashes, spaces, +880), so each stored number is normalised before comparing. If two
     * accounts share the number, nobody is signed in by number (they must use their email).
     */
    private static function findAdminByMobile(string $mobile): ?AdminUser
    {
        $matches = [];
        $candidates = AdminUser::query()
            ->whereNotNull('contactNumber')
            ->where('contactNumber', '!=', '')
            ->orderBy('id')
            ->cursor();
        foreach ($candidates as $admin) {
            if (self::normalizeMobile($admin->contactNumber) === $mobile) {
                $matches[] = $admin;
                if (count($matches) > 1) {
                    return null;
                }
            }
        }

        return $matches[0] ?? null;
    }

    public function logout(Request $request){
        $guestLocale = app()->getLocale();
        if (!in_array($guestLocale, LocaleResolver::SUPPORTED, true)) {
            $guestLocale = 'en';
        }

        // Keep any separately authenticated web user in this shared browser session.
        Auth::guard('admin')->logout();
        $request->session()->forget(['pos', 'pos_user_id', 'cultivationAdmin', 'url.intended']);
        $request->session()->migrate(true);
        $request->session()->regenerateToken();
        $request->session()->put('locale', $guestLocale);

        return redirect(route('userLogin'))->with('login_notice', ['type' => 'success', 'key' => 'logout_successful']);
    }
    


    
    //user login & rge form end
    
    public function userLockScreen(){
        return view('userInfo.userLockScreen');
    }
    
    public function userRecover(){
        return view('userInfo.userRecover');
    }
    
    public function userRecoverCode(){
        return view('userInfo.recoverCode');
    }
    
    public function userRecoverPassword(){
        return view('userInfo.recoverNewPass');
    }
    
    public function userConfirmMail(){
        return view('userInfo.userConfirmMail');
    }
}
