<?php

namespace App\Http\Controllers;

use App\Services\MiniAccountLogin;
use App\Services\MiniAgreements;
use App\Services\MiniRegistration;
use Illuminate\Http\Request;

class MiniAuthController extends Controller
{
    public function agreements(MiniAgreements $agreements)
    {
        return response()->json(['data' => $agreements->current()])->header('Cache-Control', 'no-store');
    }

    public function begin(Request $request, MiniAccountLogin $login)
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:512']]);

        return response()->json(['data' => $login->begin($data['code'], $request->only(['accepted', 'agreement_ids']))])->header('Cache-Control', 'no-store');
    }

    public function register(Request $request, MiniRegistration $registration)
    {
        $data = $request->validate(['challenge' => ['required', 'string', 'size:64']]);

        return response()->json(['data' => ['state' => 'authenticated'] + $registration->register($data['challenge'], $request->all())])->header('Cache-Control', 'no-store');
    }

    public function bind(Request $request, MiniAccountLogin $login)
    {
        $data = $request->validate(['challenge' => ['required', 'string', 'size:64']]);

        return response()->json(['data' => $login->bind($data['challenge'], $request->all())])->header('Cache-Control', 'no-store');
    }

    public function me(Request $request, MiniAgreements $agreements)
    {
        return response()->json(['data' => ['user' => ['id' => $request->user()->id, 'name' => $request->user()->name],
            'agreements_current' => $agreements->hasCurrentConsent($request->user())]])->header('Cache-Control', 'no-store');
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent()->header('Cache-Control', 'no-store');
    }

    public function security(Request $request, \App\Services\MiniAccountSecurity $security)
    {
        return response()->json(['data' => $security->summary($request->user())])->header('Cache-Control', 'no-store');
    }

    public function verify(Request $request, \App\Services\MiniAccountSecurity $security)
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:512'], 'purpose' => ['required', 'in:password,unlink']]);
        return response()->json(['data' => $security->verify($request->user(), $data['code'], $data['purpose'])])->header('Cache-Control', 'no-store');
    }

    public function password(Request $request, \App\Services\MiniAccountSecurity $security)
    {
        $security->password($request->user(), $request->all());
        return response()->noContent()->header('Cache-Control', 'no-store');
    }

    public function unlink(Request $request, \App\Services\MiniAccountSecurity $security)
    {
        $security->unlink($request->user(), $request->all());
        return response()->noContent()->header('Cache-Control', 'no-store');
    }
}
