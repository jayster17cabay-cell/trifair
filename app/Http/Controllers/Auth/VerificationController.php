<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class VerificationController extends Controller
{
    public function notice()
    {
        return view('auth.verify-email');
    }

    public function verifyCode(Request $request)
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return redirect()->intended('/');
        }

        $request->validate([
            'code' => ['required', 'string', 'size:6'],
        ]);

        if (!$user->verifyEmailCode($request->input('code'))) {
            return back()->withErrors(['code' => 'The verification code is invalid or has expired.']);
        }

        $user = $request->user()->fresh();

        if ($user->role === 'operator') {
            $operator = $user->operator;
            if ($operator && $operator->status === 'active') {
                return redirect()->route('operator.dashboard');
            }
            return redirect()->route('operator.pending');
        }

        if ($user->role === 'tfrb_officer' || $user->role === 'superadmin') {
            return redirect()->route('tfrb-officer.dashboard');
        }

        if ($user->role === 'operator_president') {
            return redirect()->route('dashboard');
        }

        return redirect('/');
    }

    public function verifyLink(EmailVerificationRequest $request)
    {
        $request->fulfill();
        $user = $request->user();

        if ($user->role === 'operator') {
            $operator = $user->operator;
            if ($operator && $operator->status === 'active') {
                return redirect()->route('operator.dashboard');
            }
            return redirect()->route('operator.pending');
        }

        if ($user->role === 'tfrb_officer' || $user->role === 'superadmin') {
            return redirect()->route('tfrb-officer.dashboard');
        }

        if ($user->role === 'operator_president') {
            return redirect()->route('dashboard');
        }

        return redirect('/');
    }

    public function resend(Request $request)
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return back()->with('message', 'Your email address is already verified.');
        }

        try {
            $user->sendEmailVerificationNotification();
        } catch (\Throwable $e) {
            Log::error('Email verification resend failed: ' . get_class($e) . ': ' . $e->getMessage());

            return back()->withErrors([
                'email' => 'We could not send the verification email right now. Please try again in a few minutes.',
            ]);
        }

        return back()->with('message', 'Verification code sent!');
    }
}
