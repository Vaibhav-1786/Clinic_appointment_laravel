<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAlert;
use App\Services\Admin\AlertService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Admin alert center (Phase 13). */
class AlertController extends Controller
{
    public function __construct(private readonly AlertService $alerts) {}

    public function index(Request $request): View
    {
        $f = $request->validate(['severity' => 'nullable|in:URGENT,ATTENTION,INFORMATION', 'resolved' => 'nullable|boolean', 'search' => 'nullable|string|max:200']);

        $alerts = AdminAlert::query()
            ->when(! empty($f['severity']), fn ($q) => $q->where('severity', $f['severity']))
            ->when(isset($f['resolved']), fn ($q) => $q->where('is_resolved', (bool) $f['resolved']))
            ->when(! empty($f['search']), fn ($q) => $q->where('title', 'like', '%'.$f['search'].'%'))
            ->orderByDesc('is_resolved')->orderByRaw("FIELD(severity,'URGENT','ATTENTION','INFORMATION')")->orderByDesc('id')
            ->paginate(25)->withQueryString();

        $unreadCount = AdminAlert::where('is_read', false)->where('is_resolved', false)->count();

        return view('admin.alerts.index', ['alerts' => $alerts, 'f' => $f, 'unreadCount' => $unreadCount]);
    }

    public function markRead(AdminAlert $alert): RedirectResponse
    {
        $this->alerts->markRead($alert);

        return back();
    }

    public function resolve(Request $request, AdminAlert $alert): RedirectResponse
    {
        $this->alerts->resolve($alert, $request->user());

        return back()->with('status', 'Alert resolved.');
    }

    public function generate(Request $request): RedirectResponse
    {
        $count = $this->alerts->generateOperationalAlerts();

        return back()->with('status', "{$count} new alert(s) generated.");
    }
}
