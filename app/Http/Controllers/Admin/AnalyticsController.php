<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AnalyticsService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** Admin analytics dashboard (Phase 9). */
class AnalyticsController extends Controller
{
    public function __construct(private readonly AnalyticsService $analytics) {}

    public function index(Request $request): View
    {
        $f = $request->validate([
            'from' => 'nullable|date',
            'to' => 'nullable|date',
            'clinic_id' => 'nullable|integer',
            'doctor_id' => 'nullable|integer',
        ]);

        $summary = $this->analytics->summary(
            isset($f['from']) ? Carbon::parse($f['from'])->startOfDay() : null,
            isset($f['to']) ? Carbon::parse($f['to'])->endOfDay() : null,
            $f['clinic_id'] ?? null,
            $f['doctor_id'] ?? null,
        );

        return view('admin.analytics.index', ['summary' => $summary, 'f' => $f]);
    }
}
