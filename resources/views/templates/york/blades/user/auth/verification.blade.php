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
            Please review and submit another wallet ID.
        </p>

        @if($user->wallet_verification_note)
            <p style="color:#d92d20;">
                <strong>Admin Note:</strong>
                {{ $user->wallet_verification_note }}
            </p>
        @endif

        <form method="POST" action="{{ route('user.verification.submit') }}">
            @csrf

            <div class="space-y-2 text-center">
                <label for="tbc_wallet_id" class="sr-only">Submit Another TBC Wallet ID</label>
                <div class="relative">
                    <input type="text" name="tbc_wallet_id" id="tbc_wallet_id"
                        class="w-full bg-[#05070d]/90 border border-white/[0.12] rounded-2xl px-4 py-4 text-white placeholder-slate-700 focus:outline-none focus:border-cyan-400 focus:ring-1 focus:ring-cyan-400 transition-all text-center tracking-[0.75em] text-2xl font-mono font-bold shadow-inner"
                        placeholder="Enter your TBC wallet ID" required autofocus value="{{ old('tbc_wallet_id') }}" >
                </div>
                @error('tbc_wallet_id')
                    <p class="text-rose-400 text-xs mt-2 font-mono">{{ $message }}</p>
                @enderror
            </div>

            {{-- Submit Button --}}
            <button type="submit"
                class="w-full bg-gradient-to-r from-cyan-400 via-cyan-500 to-blue-600 hover:from-cyan-300 hover:to-blue-500 text-black font-extrabold py-3.5 px-4 rounded-2xl shadow-[0_0_30px_rgba(0,245,255,0.25)] transition-all duration-300 transform hover:-translate-y-0.5 relative overflow-hidden group cursor-pointer text-sm font-mono tracking-wide">
                <span class="relative z-10 flex items-center justify-center gap-2">
                    <span>Resubmit Wallet ID</span>
                    <svg class="w-4 h-4 transform group-hover:translate-x-1 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3"/>
                    </svg>
                </span>
                <div class="absolute inset-0 bg-white/20 opacity-0 group-hover:opacity-100 transition-opacity"></div>
            </button>
        </form>

        


    @else

        <h2>TBC Wallet Verification</h2>

        <p>
            Your email has been verified.
            Please submit your TBC wallet ID for admin approval.
        </p>

        <form method="POST" action="{{ route('user.verification.submit') }}">
            @csrf

            <div class="space-y-2 text-center">
                <label for="tbc_wallet_id" class="sr-only">TBC Wallet ID</label>
                <div class="relative">
                    <input type="text" name="tbc_wallet_id" id="tbc_wallet_id"
                        class="w-full bg-[#05070d]/90 border border-white/[0.12] rounded-2xl px-4 py-4 text-white placeholder-slate-700 focus:outline-none focus:border-cyan-400 focus:ring-1 focus:ring-cyan-400 transition-all text-center tracking-[0.75em] text-2xl font-mono font-bold shadow-inner"
                        placeholder="Enter your TBC wallet ID" required autofocus value="{{ old('tbc_wallet_id', $user->tbc_wallet_id) }}" >
                </div>
                @error('tbc_wallet_id')
                    <p class="text-rose-400 text-xs mt-2 font-mono">{{ $message }}</p>
                @enderror
            </div>

            {{-- Submit Button --}}
            <button type="submit"
                class="w-full bg-gradient-to-r from-cyan-400 via-cyan-500 to-blue-600 hover:from-cyan-300 hover:to-blue-500 text-black font-extrabold py-3.5 px-4 rounded-2xl shadow-[0_0_30px_rgba(0,245,255,0.25)] transition-all duration-300 transform hover:-translate-y-0.5 relative overflow-hidden group cursor-pointer text-sm font-mono tracking-wide">
                <span class="relative z-10 flex items-center justify-center gap-2">
                    <span>Submit Wallet ID</span>
                    <svg class="w-4 h-4 transform group-hover:translate-x-1 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3"/>
                    </svg>
                </span>
                <div class="absolute inset-0 bg-white/20 opacity-0 group-hover:opacity-100 transition-opacity"></div>
            </button>
        </form>

    @endif

</div>

@endsection
