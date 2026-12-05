@extends('templates.york.blades.layouts.auth')

@section('content')
    @if ($user->wallet_verification_status === 'pending')

    <h2>Verification Pending</h2>

    <p>
        Your TBC wallet ID has been submitted successfully.
        Our administration team is reviewing your submission.
    </p>

    <p><strong>Submitted Wallet ID:</strong></p>

    <input type="text"
        value="{{ $user->tbc_wallet_id }}"
        readonly>

    <p style="color:#b7791f;">
        Please wait for admin confirmation before accessing your dashboard.
    </p>

@elseif ($user->wallet_verification_status === 'rejected')

    <h2>Wallet Verification Rejected</h2>

    <p>
        Your previous wallet submission was not approved.
    </p>

    @if($user->wallet_verification_note)
        <p style="color:#d92d20;">
            Admin Note: {{ $user->wallet_verification_note }}
        </p>
    @endif

    <form method="POST" action="{{ route('verification.submit') }}">
        @csrf

        <label for="tbc_wallet_id">Submit Another TBC Wallet ID</label>

        <input type="text"
            id="tbc_wallet_id"
            name="tbc_wallet_id"
            placeholder="Enter your TBC wallet ID"
            required>

        <button type="submit">Resubmit Wallet ID</button>
    </form>

@else

    <h2>TBC Wallet Verification</h2>

    <p>
        Your email has been verified.
        Please submit your TBC wallet ID for admin approval.
    </p>

    <form method="POST" action="{{ url('user/verification') }}">
        @csrf

        <label for="tbc_wallet_id">TBC Wallet ID</label>

        <input type="text"
            id="tbc_wallet_id"
            name="tbc_wallet_id"
            placeholder="Enter your TBC wallet ID"
            required>

        <button type="submit">Submit Wallet ID</button>
    </form>

@endif
@endsection

@section('scripts')
    {{-- if google Captcha is enabled --}}
    @if (getSetting('google_recaptcha') == 'enabled')
        {!! NoCaptcha::renderJs() !!}
    @endif

    <script>
        $(document).ready(function() {
            let resendBtn = $('#resend-btn');
            let countdownTimer = $('#countdown-timer');
            let timerSeconds = $('#timer-seconds');
            let timeLeft = 60;
            let timerInterval;

            let storedThrottle = localStorage.getItem('login_resend_throttle_expiry');
            let backendThrottle = @json($throttle ?? false);

            if (backendThrottle) {
                if (!storedThrottle || storedThrottle < new Date().getTime()) {
                    let expiry = new Date().getTime() + (60 * 1000);
                    localStorage.setItem('login_resend_throttle_expiry', expiry);
                    storedThrottle = expiry;
                }
            }

            if (storedThrottle) {
                let now = new Date().getTime();
                let distance = storedThrottle - now;

                if (distance > 0) {
                    timeLeft = Math.floor(distance / 1000);
                    startTimer();
                } else {
                    localStorage.removeItem('login_resend_throttle_expiry');
                }
            }

            function startTimer() {
                resendBtn.prop('disabled', true);
                countdownTimer.removeClass('hidden');

                if (timerInterval) clearInterval(timerInterval);

                timerInterval = setInterval(function() {
                    timeLeft--;
                    timerSeconds.text(timeLeft);

                    if (timeLeft <= 0) {
                        clearInterval(timerInterval);
                        resendBtn.prop('disabled', false);
                        countdownTimer.addClass('hidden');
                        timeLeft = 60;
                        localStorage.removeItem('login_resend_throttle_expiry');
                    }
                }, 1000);
            }

            $('form[action="{{ route('user.login.resend-otp') }}"]').on('submit', function() {
                let expiry = new Date().getTime() + (60 * 1000);
                localStorage.setItem('login_resend_throttle_expiry', expiry);
                startTimer();
            });

        });
    </script>
@endsection
