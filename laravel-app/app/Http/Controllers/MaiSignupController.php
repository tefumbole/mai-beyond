<?php

namespace App\Http\Controllers;

use App\Services\Cloud\CloudOnboardingService;
use App\Services\Cloud\CloudSignupOtp;
use App\Services\WhatsApp\WhatsAppChatAccess;
use App\Support\CountryDialCodes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/**
 * Whats MAI signup and password sign-in.
 * These accounts open Whats MAI and Announcements only.
 */
class MaiSignupController extends Controller
{
    public function token()
    {
        return response()
            ->json(['csrf' => csrf_token()])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    public function show(Request $request)
    {
        return response()
            ->view('cloud.portal.mai_signup', [
                'countries' => CountryDialCodes::picker(),
                'start' => $request->filled('signup') ? 'phone' : 'choose',
                'lengths' => CountryDialCodes::bounds(),
            ])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    public function code(Request $request)
    {
        if ($this->onBeyond($request)) {
            return $this->fail('Sign in to Whats MAI at mai.beyondtechworld.com.');
        }
        $phone = $this->phone($request);
        if (! preg_match('/^[1-9][0-9]{7,14}$/', $phone)) {
            return $this->fail('Enter the full phone number.');
        }
        $channel = 'whatsapp';
        $existing = app(CloudOnboardingService::class)->accountForPhone($phone);
        if ((string) $request->input('purpose') === 'reset' && ! $existing) {
            return $this->fail('This account does not exist.');
        }
        if ((string) $request->input('purpose') !== 'reset' && $existing) {
            return $this->fail('Account already exists.');
        }
        try {
            $code = app(CloudSignupOtp::class)->sendPin($phone, $channel);
        } catch (\Exception $e) {
            return $this->fail($e->getMessage());
        }
        $body = ['sent' => true, 'channel' => $channel, 'exists' => (bool) $existing];
        if (app()->environment('testing')) {
            $body['testing_code'] = $code;
        }

        return response()->json($body);
    }

    public function verify(Request $request)
    {
        if ($this->onBeyond($request)) {
            return $this->fail('Sign in to Whats MAI at mai.beyondtechworld.com.');
        }
        $phone = $this->phone($request);
        try {
            $phone = app(CloudSignupOtp::class)->verify($phone, $request->input('code'));
        } catch (\Exception $e) {
            return $this->fail($e->getMessage());
        }

        return response()->json(['verified' => true, 'phone' => $phone]);
    }

    public function account(Request $request)
    {
        if ($this->onBeyond($request)) {
            return $this->fail('Sign in to Whats MAI at mai.beyondtechworld.com.');
        }
        $phone = $this->phone($request);
        if (! app(CloudSignupOtp::class)->matches($phone)) {
            return $this->fail('Confirm the code sent to this phone first.');
        }
        $existing = app(CloudOnboardingService::class)->accountForPhone($phone);
        if ($existing) {
            return $this->fail('Account already exists.');
        }
        $data = $request->validate([
            'password' => 'required|string|max:191|confirmed',
            'full_name' => 'required|string|max:120',
        ]);
        $name = trim($data['full_name']);
        $user = app(CloudOnboardingService::class)->ensurePerson($phone, $name);
        $user->name = $name;
        $user->phone = $phone;
        $user->password = Hash::make($data['password']);
        if ($user->company_name === null || $user->company_name === '' || $user->company_name === 'Whats MAI') {
            $user->company_name = $name;
        }
        $user->save();
        $this->enter($request, $user);

        return response()->json(['ready' => true, 'csrf' => csrf_token()]);
    }

    public function keep(Request $request)
    {
        return $this->fail('Account already exists.');
    }

    public function login(Request $request)
    {
        if ($this->onBeyond($request)) {
            return $this->fail('Sign in to Whats MAI at mai.beyondtechworld.com.');
        }
        $phone = $this->phone($request);
        $password = (string) $request->input('password');
        $user = app(CloudOnboardingService::class)->accountForPhone($phone);
        if (! $user) {
            return response()->json(['message' => 'This number is not signed up yet.', 'signup' => true], 422);
        }
        if ($password === '' || ! Hash::check($password, (string) $user->password)) {
            return $this->fail('That phone and password do not match.');
        }
        $this->enter($request, $user);
        $kind = app(\App\Services\Mai\MaiEntry::class)->kind($user->fresh() ?: $user);

        return response()->json([
            'redirect' => ($kind === 'inbox' || $kind === 'reconnect')
                ? route('whatsapp.mai.inbox')
                : route('whatsapp.mai.home'),
        ]);
    }

    public function reset(Request $request)
    {
        if ($this->onBeyond($request)) {
            return $this->fail('Sign in to Whats MAI at mai.beyondtechworld.com.');
        }
        $phone = $this->phone($request);
        if (! app(CloudSignupOtp::class)->matches($phone)) {
            return $this->fail('Confirm the code sent to this phone first.');
        }
        $data = $request->validate([
            'password' => 'required|string|max:191|confirmed',
        ]);
        $user = app(CloudOnboardingService::class)->accountForPhone($phone);
        if (! $user) {
            return $this->fail('This account does not exist.');
        }
        $user->password = Hash::make($data['password']);
        $user->save();
        $this->enter($request, $user);
        $kind = app(\App\Services\Mai\MaiEntry::class)->kind($user->fresh() ?: $user);

        return response()->json([
            'redirect' => ($kind === 'inbox' || $kind === 'reconnect')
                ? route('whatsapp.mai.inbox')
                : route('whatsapp.mai.home'),
        ]);
    }

    protected function onBeyond(Request $request)
    {
        return \App\Support\MaiHost::isMainSite($request);
    }

    protected function enter(Request $request, $user)
    {
        if ($this->onBeyond($request)) {
            return;
        }
        Auth::login($user, true);
        $request->session()->regenerate();
        $access = app(WhatsAppChatAccess::class);
        $access->grant($user->fresh() ?: $user);
        $access->rememberSession();
    }

    protected function phone(Request $request)
    {
        return CountryDialCodes::whatsappDigits($request->input('phone'), $request->input('dial'));
    }

    protected function fail($message)
    {
        return response()->json(['message' => $message], 422);
    }
}
