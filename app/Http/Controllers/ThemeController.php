<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Stores the signed-in account's own interface theme. It never touches any other user's row. */
class ThemeController extends Controller
{
    public const CHOICES = ['light', 'dark', 'auto'];

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate(['theme' => ['required', 'string', Rule::in(self::CHOICES)]]);

        /** @var User $user */
        $user = $request->user();
        if ($user->theme_preference !== $data['theme']) {
            $user->theme_preference = $data['theme'];   // not mass-assignable on purpose: set directly
            $user->save();
        }

        return response()->json(['theme' => $user->theme_preference]);
    }
}
