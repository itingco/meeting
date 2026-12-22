<?php

namespace App\Support;

final class RecordingFile
{
    // Stored on the first chunk of each additional uploaded file.
    public const FILE_START = ';start=1';

    public static function compatible(string $current, string $incoming): bool
    {
        return $current === $incoming || (self::extension($current) && self::extension($incoming));
    }

    // Canonical extension => MIME, FFmpeg demuxer.
    private const TYPES = [
        'm4a' => ['audio/mp4', 'mov'],
        '3gp' => ['audio/3gpp', 'mov'],
        'aac' => ['audio/aac', 'aac'],
        'amr' => ['audio/amr', 'amr'],
        'mp3' => ['audio/mpeg', 'mp3'],
        'wav' => ['audio/wav', 'wav'],
        'ogg' => ['audio/ogg', 'ogg'],
        'webm' => ['audio/webm', 'matroska'],
        'flac' => ['audio/flac', 'flac'],
    ];

    public static function formats(): array
    {
        return array_map(fn ($type) => $type[0].';source=file', self::TYPES);
    }

    public static function extension(string $mime): ?string
    {
        return array_search($mime, self::formats(), true) ?: null;
    }

    public static function inputOptions(string $extension): array
    {
        return ['-protocol_whitelist', 'file', '-f', self::TYPES[$extension][1]];
    }

    public static function matches(string $extension, string $path): bool
    {
        $head = file_get_contents($path, false, null, 0, 64);
        if (!$head || strlen($head) < 6) return false;

        return match ($extension) {
            'm4a', '3gp' => in_array(substr($head, 4, 4), ['ftyp','moov','mdat','free','wide'], true),
            'amr' => str_starts_with($head, "#!AMR\n") || str_starts_with($head, "#!AMR-WB\n"),
            'wav' => in_array(substr($head, 0, 4), ['RIFF','RF64'], true) && substr($head, 8, 4) === 'WAVE',
            'ogg' => str_starts_with($head, 'OggS'),
            'webm' => str_starts_with($head, "\x1A\x45\xDF\xA3"),
            'flac' => str_starts_with($head, 'fLaC'),
            'aac', 'mp3' => str_starts_with($head, 'ID3') ||
                (ord($head[0]) === 255 && (ord($head[1]) & 224) === 224),
            default => false,
        };
    }
}
