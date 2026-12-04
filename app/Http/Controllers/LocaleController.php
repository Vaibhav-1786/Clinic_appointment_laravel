<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LocaleController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['locale' => app()->getLocale(), 'supported' => config('clinicconnect.locales')]);
    }

    public function update(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate(['locale' => ['required', 'string', Rule::in(SetLocale::supported())]]);
        $request->session()->put('locale', $data['locale']);

        $user = $request->user();
        if ($user && $user->preferred_language !== $data['locale']) {
            $user->preferred_language = $data['locale'];   // not mass-assignable on purpose: set directly
            $user->save();
            $audit->log($user->id, $user->role, 'LANGUAGE_CHANGED', 'locale='.$data['locale']);
        }
        app()->setLocale($data['locale']);

        return redirect()->back(fallback: route('home'));
    }
}
