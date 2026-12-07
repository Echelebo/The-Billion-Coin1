<?php

namespace App\Http\Controllers\User\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Hash;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class RegisterController extends Controller
{
    // Register page index
    public function index()
    {
        $page_title = __('Register');
        $template = config('site.template');

        // Check if referral code exists in the request
        if (request()->has('ref')) {
            $referrer_code = strtoupper(request()->ref);
            session()->put('referrer_code', $referrer_code);
        }

        $throttle = false;

        if (session('register_info')) {
            $otp_id = session('register_info')['otp_id'];

            if (cache()->has('resend_throttle_' . $otp_id)) {
                $throttle = true;
            }
        }

        // Dynamic login methods
        $login_methods = json_decode(getSetting('login_methods'), true) ?? [];

        // Filter out disabled methods
        $login_methods = array_filter($login_methods, function ($method) {
            return isset($method['status']) && $method['status'] === 'enabled';
        });

        // If only email is enabled, show email login form
        $only_email = count($login_methods) === 1 && isset($login_methods['email']);

        return view(
            "templates.$template.blades.user.auth.register",
            compact('page_title', 'throttle', 'login_methods', 'only_email')
        );
    }


    // Validate registration
    public function registerValidate(Request $request)
    {
        // In sandbox only login using Google
        if (config('app.env') == 'sandbox') {
            return response()->json([
                'status' => 'error',
                'message' => __('Registration with email is disabled in sandbox mode. Please register with Google.'),
            ], 401);
        }

        $google_recaptcha = getSetting('google_recaptcha');

        $rules = [
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'username' => 'required|string|min:3|max:50|alpha_dash|unique:users,username',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => validPassword(),
            'referral_code' => 'nullable|string|max:255',
        ];

        if ($google_recaptcha === 'enabled') {
            $rules['g-recaptcha-response'] = 'required|captcha';
        }

        $validated = $request->validate($rules);

        $referrer_id = null;

        $referrar_code = session()->get('referrer_code')
            ?? $request->referral_code
            ?? null;

        // Check referral code and get referrer
        if ($referrar_code) {
            $referrer_code = strtoupper($referrar_code);

            $referrer = User::where('referral_code', $referrer_code)->first();

            if ($referrer) {
                $referrer_id = $referrer->id;
            }
        }

        $validated['referrer_id'] = $referrer_id;
        $validated['balance'] = getSetting('welcome_bonus');

        // Generate unique ID for this registration attempt
        $validated['otp_id'] = str_replace(
            ['.', '@', '+'],
            '_',
            $validated['email']
        );

        session()->put('register_info', $validated);

        // If email verification is disabled, create the user
        // and proceed directly to wallet verification.
        if (getSetting('email_verification') === 'disabled') {

            $this->storeUser($validated);

            return response()->json([
                'status' => 'success',
                'message' => __('Registration successful. Please submit your TBC wallet ID for verification.'),
                'redirect' => route('user.verification'),
            ]);
        }

        // Generate six-digit OTP
        $otp_code = mt_rand(100000, 999999);

        // Store OTP for 15 minutes
        cache()->put(
            'otp_' . $validated['otp_id'],
            $otp_code,
            now()->addMinutes(15)
        );

        // Send verification email
        sendVerificationEmail(
            $validated['first_name'],
            $validated['email'],
            $otp_code
        );

        // Set initial resend throttle for 60 seconds
        cache()->put(
            'resend_throttle_' . $validated['otp_id'],
            true,
            now()->addSeconds(60)
        );

        return response()->json([
            'status' => 'success',
            'message' => __('Registration successful, please verify your email'),
        ]);
    }


    // Generate referral code
    private function generateReferralCode()
    {
        while (true) {
            $code = strtoupper(Str::random(6));

            if (!User::where('referral_code', $code)->exists()) {
                return $code;
            }
        }
    }


    // Store the user
    private function storeUser($validated)
    {
        $locale = Session::get('locale') ?? config('app.locale');

        $user = new User();

        $user->first_name = $validated['first_name'];
        $user->last_name = $validated['last_name'];
        $user->username = strtolower($validated['username']);
        $user->email = $validated['email'];
        $user->password = Hash::make($validated['password']);
        $user->referral_code = $this->generateReferralCode();
        $user->referrer_id = $validated['referrer_id'];
        $user->balance = $validated['balance'];
        $user->lang = $locale;

        // Initialize TBC wallet verification
        $user->tbc_wallet_id = null;
        $user->wallet_verification_status = 'not_submitted';
        $user->wallet_verification_note = null;

        // If email verification is disabled, mark email as verified
        if (getSetting('email_verification') === 'disabled') {
            $user->email_verified_at = now();
        }

        $user->save();

        // Provision multi-chain deposit wallets
        app(\App\Services\UserWalletProvisionerService::class)
            ->provisionWallets($user);


        // Record welcome bonus transaction if bonus is greater than zero
        if ($validated['balance'] > 0) {

            $amount = $validated['balance'];
            $currency = getSetting('currency');
            $converted_amount = $amount;
            $converted_currency = $currency;
            $rate = 1;
            $type = 'credit';
            $status = 'completed';
            $reference = Str::random(12);
            $description = 'Welcome Bonus';
            $new_balance = $amount;

            recordTransaction(
                $user,
                $amount,
                $currency,
                $converted_amount,
                $converted_currency,
                $rate,
                $type,
                $status,
                $reference,
                $description,
                $new_balance
            );

            // Welcome bonus notification
            $title = "Welcome Bonus";
            $body = "You have received a welcome bonus of $amount $currency";

            recordNotificationMessage($user, $title, $body);
        }


        // Send welcome email
        sendWelcomeEmail($user);


        // Remove registration data from session
        session()->forget('register_info');

        // Remove referral code from session
        session()->forget('referrer_code');

        // Automatically log the user in
        Auth::login($user);

        $user->refresh();


        // Get the referrer
        if ($user->referrer_id) {

            $referrer = $user->referrer;

            if ($referrer) {

                $title = 'You have a new referral';

                $body = __(
                    ':user registered with your referral code. Go to your referral page to see complete list',
                    ['user' => $user->first_name],
                    $referrer->lang
                );

                recordNotificationMessage($referrer, $title, $body);

                // Send referral email
                sendNewReferralEmail($user, $referrer);
            }
        }

        return $user;
    }


    // Email verification
    public function emailVerification(Request $request)
    {
        $rules = [
            'email' => 'required|email|max:255',
            'otp_code' => 'required|digits:6',
        ];

        $validated = $request->validate($rules);

        $otp_id = str_replace(
            ['.', '@', '+'],
            '_',
            $validated['email']
        );

        $otp_code = cache()->get('otp_' . $otp_id);

        if (!$otp_code) {
            return response()->json([
                'status' => 'error',
                'message' => __('Invalid or expired OTP code'),
            ]);
        }

        // Check registration session
        $register_info = session()->get('register_info');

        if (!$register_info || $register_info['email'] !== $validated['email']) {
            return response()->json([
                'status' => 'error',
                'message' => __('Registration session expired. Please register again.'),
            ]);
        }

        // Compare OTP
        $validated['otp_code'] = (int) $validated['otp_code'];

        if ((int) $otp_code !== $validated['otp_code']) {
            return response()->json([
                'status' => 'error',
                'message' => __('Invalid OTP code'),
            ]);
        }

        // Create user and automatically log in
        $user = $this->storeUser($register_info);

        // Mark email as verified
        $user->email_verified_at = now();
        $user->save();

        // Remove used OTP and resend throttle
        cache()->forget('otp_' . $otp_id);
        cache()->forget('resend_throttle_' . $otp_id);

        // Redirect to TBC wallet verification instead of dashboard
        return response()->json([
            'status' => 'success',
            'message' => __('Email verified successfully. Please submit your TBC wallet ID.'),
            'redirect' => route('user.verification'),
        ]);
    }


    // Display TBC wallet verification page
    public function verification()
    {
        $user = Auth::user();

        if (!$user) {
            return redirect()->route('login');
        }

        // Already approved users can access dashboard
        if ($user->wallet_verification_status === 'approved') {
            return redirect()->route('user.dashboard');
        }

        $template = config('site.template');

        return view(
            "templates.$template.blades.user.auth.verification",
            compact('user')
        );
    }


    // Submit TBC wallet ID for admin verification
    public function submitVerification(Request $request)
    {
        $user = Auth::user();

        if (!$user) {
            return redirect()->route('login');
        }

        // Approved users do not need to submit again
        if ($user->wallet_verification_status === 'approved') {
            return redirect()->route('user.dashboard');
        }

        // Do not allow another submission while one is pending
        if ($user->wallet_verification_status === 'pending') {
            return redirect()
                ->route('user.verification')
                ->with('info', __('Your TBC wallet ID is already submitted and awaiting admin approval.'));
        }

        // Validate submitted wallet ID
        $validated = $request->validate([
            'tbc_wallet_id' => [
                'required',
                'string',
                'max:255',
                Rule::unique('users', 'tbc_wallet_id')->ignore($user->id),
            ],
        ]);

        // Save wallet ID and set status to pending
        $user->tbc_wallet_id = trim($validated['tbc_wallet_id']);
        $user->wallet_verification_status = 'pending';
        $user->wallet_verification_note = null;

        $user->save();

        return redirect()
            ->route('user.verification')
            ->with('success', __('Your TBC wallet ID has been submitted successfully. Please wait for admin approval.'));
    }


    // Resend verification code
    public function resendVerification(Request $request)
    {
        $register_info = session()->get('register_info');

        if (!$register_info) {
            return response()->json([
                'status' => 'error',
                'message' => __('Session expired, please register again'),
                'action' => 'redirect',
                'redirect_to' => route('user.register'),
            ]);
        }

        // Throttle check
        if (cache()->has('resend_throttle_' . $register_info['otp_id'])) {
            return response()->json([
                'status' => 'error',
                'message' => __('Please wait before requesting a new code'),
            ]);
        }

        // Generate new six-digit OTP
        $otp_code = mt_rand(100000, 999999);

        // Store OTP for 15 minutes
        cache()->put(
            'otp_' . $register_info['otp_id'],
            $otp_code,
            now()->addMinutes(15)
        );

        // Set resend throttle for 60 seconds
        cache()->put(
            'resend_throttle_' . $register_info['otp_id'],
            true,
            now()->addSeconds(60)
        );

        // Send verification email
        sendVerificationEmail(
            $register_info['first_name'],
            $register_info['email'],
            $otp_code
        );

        return response()->json([
            'status' => 'success',
            'message' => __('Verification code resent successfully.'),
        ]);
    }


    // Cancel registration and clear session
    public function registerCancel()
    {
        session()->forget('register_info');

        return response()->json([
            'status' => 'success',
            'message' => __('Registration cancelled'),
            'action' => 'redirect',
            'redirect_to' => route('user.register'),
        ]);
    }
}
