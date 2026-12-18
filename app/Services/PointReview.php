<?php
namespace App\Services;

use App\Models\Meeting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PointReview
{
    public static function version(Meeting $m): string
    {
        return hash('sha256', serialize([$m->document_path, $m->notes]));
    }

    public static function vocabulary(Meeting $m)
    {
        return DB::table('meeting_point_reviews')->where('owner_id', $m->user_id)
            ->where('active', true)->orderByDesc('id')->limit(100)->get(['id','term','preferred']);
    }

    public static function apply(string $text, iterable $terms): string
    {
        $map = [];
        foreach ($terms as $term) {
            $key = mb_strtolower($term->term);
            if ($key !== '') $map[$key] ??= $term->preferred;
        }
        if (!$map) return $text;
        $keys = array_keys($map);
        usort($keys, fn($a,$b)=>strlen($b)<=>strlen($a));
        $pattern = '~(?<![\pL\pN])(?:'.implode('|',array_map(fn($k)=>preg_quote($k,'~'),$keys)).')(?![\pL\pN])~iu';
        return preg_replace_callback($pattern, fn($v)=>$map[mb_strtolower($v[0])] ?? $v[0], $text) ?? $text;
    }

    public static function timingFile(string $audio): string
    {
        return $audio.'.time-'.filemtime($audio).'-'.filesize($audio).'.json';
    }

    public static function saveTimes(string $audio, array $rows): void
    {
        $file = self::timingFile($audio);
        $tmp = $file.'.'.bin2hex(random_bytes(6));
        try {
            if (file_put_contents($tmp, json_encode($rows, JSON_THROW_ON_ERROR)) === false ||
                !chmod($tmp, 0600) || !rename($tmp, $file)) throw new \RuntimeException('Gagal menulis penanda audio.');
        } finally {
            if (is_file($tmp)) unlink($tmp);
        }
    }

    public static function files(Meeting $m): array
    {
        if (!$m->audio_path) return [];
        $dir = dirname(Storage::disk('local')->path($m->audio_path));
        $files = glob($dir.'/segments/seg_*.m4a') ?: [];
        natsort($files);
        foreach (array_values($files) as $i=>$file) {
            if (basename($file) !== sprintf('seg_%03d.m4a', $i)) return [];
        }
        return array_values($files);
    }

    public static function timeline(Meeting $m): array
    {
        $files = self::files($m);
        $rows = [];
        foreach ($files as $i=>$file) {
            $path = self::timingFile($file);
            if (!is_readable($path)) return [];
            $times = json_decode(file_get_contents($path), true);
            if (!is_array($times)) return [];
            foreach ($times as [$a,$b,$text]) $rows[] = [$a+600*$i, $b+600*$i, $text];
        }
        return $rows;
    }
}
