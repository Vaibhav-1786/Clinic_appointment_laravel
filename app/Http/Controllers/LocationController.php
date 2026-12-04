<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\City;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Public, read-only geography lookups used by the registration form (states -> cities -> areas). */
class LocationController extends Controller
{
    public function cities(Request $request): JsonResponse
    {
        $stateId = $request->validate(['state_id' => ['required', 'integer']])['state_id'];

        return response()->json(City::query()->where('state_id', $stateId)->orderBy('name')->get(['id', 'name']));
    }

    public function areas(Request $request): JsonResponse
    {
        $cityId = $request->validate(['city_id' => ['required', 'integer']])['city_id'];

        return response()->json(Area::query()->where('city_id', $cityId)->orderBy('name')->get(['id', 'name']));
    }
}
