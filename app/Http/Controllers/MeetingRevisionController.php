<?php
namespace App\Http\Controllers;

use App\Jobs\ResummarizeMeeting;
use App\Models\Meeting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MeetingRevisionController extends Controller
{
    private function checkAccess(Request $request, Meeting $meeting): void
    {
        abort_unless($request->user()->is_admin || $meeting->user_id === $request->user()->id, 403);
    }

    public function store(Request $request, Meeting $meeting)
    {
        $this->checkAccess($request, $meeting);
        if (config('meeting.demo_ai')) return back()->with('message', 'Nonaktifkan mode demo untuk meringkas ulang.');
        $token = (string) Str::uuid();
        $error = DB::transaction(function () use ($meeting, $token, $request) {
            $m = Meeting::whereKey($meeting->id)->lockForUpdate()->firstOrFail();
            $this->checkAccess($request, $m);
            if ($m->status !== 'completed' || !$m->notes || !trim((string) $m->transcript)) {
                return 'Rapat harus selesai dan memiliki notulen serta transkrip.';
            }
            $notes = $m->notes;
            if (!empty($notes['_review']) && !hash_equals(\App\Services\PointReview::version($m), (string)$request->input('replace_reviewed',''))) {
                return 'Notulen telah dikoreksi. Periksa kembali sebelum merangkum ulang.';
            }
            $rev = $notes['_revision'] ?? [];
            if (ResummarizeMeeting::busy($rev)) return 'Ringkasan ulang masih diproses.';
            $notes['_revision'] = [
                'id' => $token, 'state' => 'queued', 'time' => time(),
                'previous' => $rev['previous'] ?? null, 'updated' => $rev['updated'] ?? null,
            ];
            $m->update(['notes' => $notes]);
            return null;
        });
        if ($error) return back()->with('message', $error);
        $job = new ResummarizeMeeting($meeting->id, $token);
        try {
            dispatch($job)->onQueue('processing');
        } catch (\Throwable $e) {
            $job->failed($e);
            return back()->with('message', 'Gagal memproses ringkasan. Periksa antrean dan log.');
        }
        return back()->with('message', 'Permintaan ringkas ulang diterima.');
    }

    public function status(Request $request, Meeting $meeting)
    {
        $this->checkAccess($request, $meeting);
        $rev = $meeting->notes['_revision'] ?? [];
        return response()->json(['busy' => ResummarizeMeeting::busy($rev), 'state' => $rev['state'] ?? null])
            ->header('Cache-Control', 'no-store');
    }

    public function previous(Request $request, Meeting $meeting)
    {
        $this->checkAccess($request, $meeting);
        $path = $meeting->notes['_revision']['previous'] ?? null;
        abort_unless(is_string($path) && dirname($path) === 'meetings/'.$meeting->uuid
            && str_ends_with($path, '.pdf') && Storage::disk('local')->exists($path), 404);
        return Storage::disk('local')->download($path, 'Notulen-sebelumnya.pdf');
    }
}
