<?php
namespace App\Jobs;

use App\Models\Meeting;
use App\Services\MeetingAiService;
use App\Services\PointReview;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;

class IndexMeetingAudio implements ShouldQueue
{
    use Dispatchable, Queueable;
    public int $tries = 1;
    public int $timeout = 3300;
    public bool $failOnTimeout = true;
    public function __construct(public int $idMeeting) { $this->onQueue('processing'); }
    public static function key(int $id): string { return 'meeting-index-v3-'.$id; }
    public function handle(MeetingAiService $ai): void
    {
        $files = PointReview::files(Meeting::findOrFail($this->idMeeting));
        if (!$files) throw new \RuntimeException('Segmen audio lokal tidak tersedia.');
        foreach ($files as $i=>$file) {
            Cache::put(self::key($this->idMeeting), ($i+1).' / '.count($files), 3900);
            if (!is_readable(PointReview::timingFile($file))) $ai->indexLocalAudio($file);
        }
        Cache::put(self::key($this->idMeeting), 'done', 3600);
    }
    public function failed(?\Throwable $e): void { Cache::put(self::key($this->idMeeting), 'failed', 3600); }
}
