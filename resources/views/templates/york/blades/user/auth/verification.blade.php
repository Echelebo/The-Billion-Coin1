@extends('templates.york.blades.layouts.auth')

@section('content')

<div class="verification-container">

    @if ($user->wallet_verification_status === 'approved')

        <h2>Wallet Verified Successfully</h2>

        <p>Your TBC wallet ID has been approved. You can now access your dashboard.</p>

        <a href="{{ route('user.dashboard') }}">
            Go to Dashboard
        </a>

    @elseif ($user->wallet_verification_status === 'pending')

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
            Please review the admin note and submit another wallet ID.
        </p>

        @if($user->wallet_verification_note)
            <p style="color:#d92d20;">
                <strong>Admin Note:</strong>
                {{ $user->wallet_verification_note }}
            </p>
        @endif

        <form method="POST" action="{{ route('user.verification.submit') }}">
            @csrf

            <label for="tbc_wallet_id">Submit Another TBC Wallet ID</label>

            <input type="text"
                id="tbc_wallet_id"
                name="tbc_wallet_id"
                value="{{ old('tbc_wallet_id') }}"
                placeholder="Enter your TBC wallet ID"
                required>

            @error('tbc_wallet_id')
                <p style="color:red;">{{ $message }}</p>
            @enderror

            <button type="submit">Resubmit Wallet ID</button>
        </form>

    @else

        <h2>TBC Wallet Verification</h2>

        <p>
            Your email has been verified.
            Please submit your TBC wallet ID for admin approval.
        </p>

        <form method="POST" action="{{ route('user.verification.submit') }}">
            @csrf

            <label for="tbc_wallet_id">TBC Wallet ID</label>

            <input type="text"
                id="tbc_wallet_id"
                name="tbc_wallet_id"
                value="{{ old('tbc_wallet_id', $user->tbc_wallet_id) }}"
                placeholder="Enter your TBC wallet ID"
                required>

            @error('tbc_wallet_id')
                <p style="color:red;">{{ $message }}</p>
            @enderror

            <button type="submit">Submit Wallet ID</button>
        </form>

    @endif

</div>

@endsection
