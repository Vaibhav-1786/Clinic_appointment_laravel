<?php

namespace App\Http\Controllers\Shared;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\Notifications\NotificationCentreService as Centre;
use App\Support\ActorContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** In-app notification centre for every role. Ownership and clinic isolation live in NotificationCentreService (queries start from the user's own rows). */
class NotificationCentreController extends Controller
{
    public function __construct(private readonly Centre $centre, private readonly AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $ctx = ActorContext::from($request);
        $f = $request->validate([
            'state' => ['nullable', Rule::in(['active', 'unread', 'read', 'archived'])], 'category' => ['nullable', Rule::in(array_keys(Centre::CATEGORIES))],
            'priority' => ['nullable', Rule::in(['normal', 'high', 'urgent'])], 'q' => ['nullable', 'string', 'max:100'],
        ]);
        $page = $this->centre->filtered($ctx->user, $ctx->clinicId, $f)->paginate(15)->withQueryString();
        $links = $page->getCollection()->mapWithKeys(fn ($n) => [$n->id => $this->centre->linkFor($n, $ctx->user)]);

        return view('notifications.index', ['page' => $page, 'links' => $links, 'f' => $f, 'categories' => Centre::CATEGORIES, 'unread' => $this->centre->unreadCount($ctx->user, $ctx->clinicId)]);
    }

    public function show(Request $request, int $notification): View
    {
        $ctx = ActorContext::from($request);
        $n = $this->centre->find($ctx->user, $ctx->clinicId, $notification);
        if (! $n->is_read) {
            $this->centre->markRead($n, true);
        }

        return view('notifications.show', ['n' => $n->refresh(), 'link' => $this->centre->linkFor($n, $ctx->user), 'categories' => Centre::CATEGORIES]);
    }

    public function read(Request $request, int $notification): RedirectResponse
    {
        $ctx = ActorContext::from($request);
        $this->centre->markRead($this->centre->find($ctx->user, $ctx->clinicId, $notification), true);

        return back();
    }

    public function unread(Request $request, int $notification): RedirectResponse
    {
        $ctx = ActorContext::from($request);
        $this->centre->markRead($this->centre->find($ctx->user, $ctx->clinicId, $notification), false);

        return back();
    }

    public function archive(Request $request, int $notification): RedirectResponse
    {
        $ctx = ActorContext::from($request);
        $this->centre->archive($this->centre->find($ctx->user, $ctx->clinicId, $notification));

        return back()->with('status', 'Notification archived.');
    }

    public function readAll(Request $request): RedirectResponse
    {
        $ctx = ActorContext::from($request);
        $n = $this->centre->markAllRead($ctx->user, $ctx->clinicId);

        return back()->with('status', $n.' notification(s) marked as read.');
    }

    /** Navbar bell: unread count + the latest few (plain strings; the browser inserts them with textContent). */
    public function counts(Request $request): JsonResponse
    {
        $ctx = ActorContext::from($request);
        $items = $this->centre->query($ctx->user, $ctx->clinicId)->where('archived', 0)->orderByDesc('id')->limit(6)->get(['id', 'title', 'priority', 'is_read', 'created_at'])
            ->map(fn ($n) => ['id' => $n->id, 'title' => $n->title, 'priority' => $n->priority, 'read' => (bool) $n->is_read, 'when' => $n->created_at?->diffForHumans(), 'url' => route('notifications.show', $n->id)]);

        return response()->json(['unread' => $this->centre->unreadCount($ctx->user, $ctx->clinicId), 'items' => $items]);
    }

    public function preferences(Request $request): View
    {
        return view('notifications.preferences', [
            'prefs' => $this->centre->preferences($request->user()), 'categories' => Centre::CATEGORIES,
            'leadChoices' => (array) config('clinicconnect.reminders.lead_hour_choices'), 'isPatient' => $request->user()->role === 'patient',
            'defaultLead' => (int) config('clinicconnect.appointments.reminder_hours_before', 24),
        ]);
    }

    public function updatePreferences(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'categories' => ['nullable', 'array'], 'categories.*' => [Rule::in(array_keys(Centre::CATEGORIES))],
            'email_enabled' => ['nullable', 'boolean'],
            'quiet_start' => ['nullable', 'date_format:H:i'], 'quiet_end' => ['nullable', 'date_format:H:i', 'required_with:quiet_start', 'different:quiet_start'],
            'reminder_lead_hours' => ['nullable', 'integer', Rule::in((array) config('clinicconnect.reminders.lead_hour_choices'))],
        ]);
        if (! empty($v['quiet_end']) && empty($v['quiet_start'])) {
            return back()->withInput()->withErrors(['quiet_start' => 'Set both the start and the end of the quiet hours, or leave both empty.']);
        }
        $user = $request->user();
        $this->centre->savePreferences($user, $v['categories'] ?? [], $request->boolean('email_enabled'), $v['quiet_start'] ?? null, $v['quiet_end'] ?? null, $user->role === 'patient' ? ($v['reminder_lead_hours'] ?? null) : null);
        $this->audit->log($user->id, $user->role, 'NOTIFICATION_PREFERENCES_UPDATED', 'Notification preferences changed');

        return redirect()->route('notifications.preferences')->with('status', 'Preferences saved.');
    }
}
