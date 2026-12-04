<?php

namespace App\Http\Controllers\Video;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Services\Video\VideoCallException;
use App\Services\Video\VideoCallService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Thin HTTP layer: all rules live in VideoCallService. Responses are never cacheable. */
class VideoCallController extends Controller
{
    private const H = ['Cache-Control' => 'no-store, private'];

    public function __construct(private readonly VideoCallService $svc) {}

    private function run(callable $fn): JsonResponse
    {
        try {
            return response()->json($fn(), 200, self::H);
        } catch (VideoCallException $e) {
            return response()->json(['ok' => false, 'error' => $e->codeName, 'message' => __('video.err_'.$e->codeName)] + $e->extra, $e->http, self::H);
        }
    }

    public function room(Request $request, Appointment $appointment): View
    {
        try {
            $status = $this->svc->status($request->user(), $appointment);
        } catch (VideoCallException $e) {
            abort($e->http);
        }
        $keys = ['st_idle', 'st_checking', 'st_ready', 'st_joining', 'st_waiting', 'st_connecting', 'st_connected', 'st_peer_left', 'st_left', 'st_ended', 'st_failed', 'perm_denied', 'no_media',
            'err_too_early', 'err_too_late', 'err_ended', 'err_forbidden', 'err_not_online', 'err_appointment_not_open'];

        return view('video.room', ['a' => $appointment, 'role' => $status['role'], 'poll' => (int) config('clinicconnect.video.poll_interval_ms', 1000),
            'i18n' => collect($keys)->mapWithKeys(fn ($k) => [$k => __('video.'.$k)])->all()]);
    }

    public function status(Request $request, Appointment $appointment): JsonResponse
    {
        return $this->run(fn () => ['ok' => true] + $this->svc->status($request->user(), $appointment));
    }

    public function join(Request $request, Appointment $appointment): JsonResponse
    {
        return $this->run(function () use ($request, $appointment) {
            $r = $this->svc->join($request->user(), $appointment);

            return ['ok' => true, 'role' => $r['role'], 'cursor' => $r['cursor'], 'ice_servers' => $this->svc->iceServers($request->user())];
        });
    }

    public function signal(Request $request, Appointment $appointment): JsonResponse
    {
        $data = $request->validate(['type' => ['required', 'string', 'in:offer,answer,ice-candidate,leave'], 'payload' => ['required', 'string', 'max:'.(int) config('clinicconnect.video.max_signal_bytes', 16384)]]);

        return $this->run(fn () => ['ok' => true, 'id' => $this->svc->signal($request->user(), $appointment, $data['type'], $data['payload'])->id]);
    }

    public function signals(Request $request, Appointment $appointment): JsonResponse
    {
        $after = (int) $request->query('after', 0);

        return $this->run(fn () => ['ok' => true, 'signals' => $this->svc->poll($request->user(), $appointment, $after)]);
    }

    public function leave(Request $request, Appointment $appointment): JsonResponse
    {
        return $this->run(function () use ($request, $appointment) {
            $this->svc->leave($request->user(), $appointment);

            return ['ok' => true];
        });
    }

    public function end(Request $request, Appointment $appointment): JsonResponse
    {
        return $this->run(function () use ($request, $appointment) {
            $this->svc->end($request->user(), $appointment);

            return ['ok' => true];
        });
    }
}
