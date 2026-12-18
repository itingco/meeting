<?php
namespace App\Jobs;

use App\Models\Meeting;
use App\Services\MeetingAiService;
use App\Services\PdfMinutesService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ResummarizeMeeting implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 1;
    public int $timeout = 3300;
    public bool $failOnTimeout = true;

    public function __construct(public int $meetingId, public string $token) {}

    public static function busy(array $rev): bool
    {
        return in_array($rev['state'] ?? '', ['queued','running'], true)
            && ($rev['time'] ?? 0) > time() - 3600;
    }

    private function change(array $allowed, callable $apply): mixed
    {
        return DB::transaction(function () use ($allowed, $apply) {
            $m = Meeting::whereKey($this->meetingId)->lockForUpdate()->first();
            $rev = $m?->notes['_revision'] ?? [];
            if (($rev['id'] ?? null) !== $this->token || !in_array($rev['state'] ?? '', $allowed, true)) return null;
            return $apply($m, $rev);
        });
    }

    public function handle(MeetingAiService $ai, PdfMinutesService $pdf): void
    {
        $meeting = $this->change(['queued'], function ($m, $rev) {
            if (!self::busy($rev) || $m->status !== 'completed' || !trim((string) $m->transcript)
                || config('meeting.demo_ai')) throw new RuntimeException('Rapat tidak siap untuk diringkas ulang.');
            $rev['state'] = 'running';
            $rev['time'] = time();
            $m->update(['notes' => array_merge($m->notes, ['_revision' => $rev])]);
            return $m;
        });
        if (!$meeting) return;
        $notes = $ai->makeNotes($meeting, $meeting->transcript);
        if (empty($notes['departments'])) throw new RuntimeException('Ringkasan departemen kosong.');
        $copy = clone $meeting;
        $copy->notes = $notes;
        $path = $pdf->create($copy, true);
        $saved = $this->change(['running'], function ($m, $rev) use ($meeting, $notes, $path) {
            if ($m->status !== 'completed' || $m->transcript !== $meeting->transcript
                || $m->document_path !== $meeting->document_path) {
                throw new RuntimeException('Data rapat telah berubah.');
            }
            $notes['_revision'] = ['id' => $this->token, 'state' => 'done',
                'previous' => $m->document_path, 'updated' => now()->timezone(config('app.timezone'))->format('d.m.Y H:i')];
            if (!$m->update(['notes' => $notes, 'document_path' => $path])) throw new RuntimeException('Gagal menyimpan notulen.');
            return true;
        });
        if (!$saved) Storage::disk('local')->delete($path);
    }

    public function failed(?Throwable $e): void
    {
        $this->change(['queued','running'], function ($m, $rev) use ($e) {
            $rev['state'] = 'failed';
            $rev['reason'] = match ($e?->getCode()) {
                7101 => 'empty',
                7102 => 'format',
                default => 'other',
            };
            $m->update(['notes' => array_merge($m->notes, ['_revision' => $rev])]);
        });
    }
}
