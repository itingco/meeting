@php
    $hasAudio = $meeting->audio_path && \Illuminate\Support\Facades\Storage::disk('local')->exists($meeting->audio_path);
    $canEditPoint = $canChange && !$revBusy;
    $times = $hasAudio ? \App\Services\PointReview::timeline($meeting) : [];
    $version = \App\Services\PointReview::version($meeting);
    $state = \Illuminate\Support\Facades\Cache::get(\App\Jobs\IndexMeetingAudio::key($meeting->id));
    $indexing = $state && !in_array($state, ['done','failed'], true);
@endphp
<style>
#review3{--ink:#162e48;--edge:#dce4ec;color:var(--ink);margin:22px 0;font-size:14px;line-height:1.55}
#review3 [hidden]{display:none!important}
#review3 h2{font-size:19px;margin:0}
#review3 h3{font-size:14px;letter-spacing:.04em;margin:20px 0 4px;border-left:4px solid #f7a900;padding-left:9px}
#review3 .bar{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
#review3 .title{justify-content:space-between}
#review3 .row3{border-bottom:1px solid var(--edge);padding:10px 0;scroll-margin-top:80px}
#review3 .sentence{flex:1 1 390px;overflow-wrap:anywhere}
#review3 small,#review3 .hint{font-size:12px;color:#50647a}
#review3 button{width:auto;min-height:32px;padding:6px 11px;background:white;border:1px solid #cbd6df;border-radius:8px;font:inherit;font-weight:600;font-size:12px;color:var(--ink);cursor:pointer}
#review3 button:hover,#review3 button:focus-visible{border-color:#bd7900;background:#fff7df}
#review3 .play3{border-color:#f0d28e;background:#fff8e6;font-variant-numeric:tabular-nums}
#review3 .primary3{background:#ffad0a;border-color:#ffad0a;color:#122237;font-weight:bold}
#review3 .pane{background:#f5f8fb;border-radius:10px;padding:14px;margin-top:10px}
#review3 audio{width:100%;height:42px;margin:6px 0}
#review3 textarea,#review3 input{display:block;border:1px solid #c3cfdb;background:white;color:var(--ink);border-radius:7px;font:inherit;box-sizing:border-box;padding:7px}
#review3 textarea{width:100%;min-height:80px;resize:vertical}
#review3 input{width:100%;max-width:240px}
#review3 label{font-size:13px;margin:6px 0;display:block;max-width:100%}
#review3 .clip3 input{width:112px}
#review3 summary{cursor:pointer;font-weight:600;margin:8px 0}
#review3 .clip3{align-items:flex-end}
#review3 .clip3 button{margin-bottom:6px}
#review3 .hit{border-left:3px solid #eaa101;padding-left:10px;margin:6px 0;overflow-wrap:anywhere}
#review3 .num3{color:#677991;font-size:12px;margin-right:8px}
#review3 .edited{font-weight:bold;color:#16705b}
</style>
<section id="review3" data-progress="{{ $canChange && $indexing ? route('meetings.audio-progress',$meeting) : '' }}">
<div class="bar title">
<h2>Notulen {{ $meeting->started_at->timezone(config('app.timezone'))->format('d.m.Y') }}</h2>
@if($hasAudio && !$times && $canChange && config('meeting.whisper_python') && \App\Services\PointReview::files($meeting))
@if($indexing)
<span id="index3">Memproses audio · {{ $state }}</span>
@else
<form method="post" action="{{ route('meetings.index-audio',$meeting) }}" onsubmit="return confirm('Proses segmen lama dengan Whisper lokal? Ini memakai CPU dan antrean processing. Transkrip serta PDF tetap sama.')">
@csrf
<button type="submit">{{ $state==='failed' ? 'Lanjutkan' : 'Buat' }} penanda waktu lokal</button>
</form>
@endif
@endif
</div>
<p class="hint">@if(!$hasAudio)Audio lokal tidak tersedia. Anda tetap bisa meninjau teks.@elseif($times)Waktu saran berasal dari kecocokan kata dengan segmen Whisper. Dengarkan untuk memastikan.@else Waktu perkiraan dihitung dari posisi kata di transkrip. Geser pemutar untuk menemukan bagian yang tepat.@endif</p>
@if($errors->any())
<p role="alert">{{ $errors->first() }}</p>
@endif
@if($hasAudio)
<div id="deck3" class="pane" hidden>
<div class="bar title"><b id="range3"></b><button type="button" id="close3">Tutup audio</button></div>
<p class="hit" id="quote3"></p>
<audio controls preload="none" id="audio3" src="{{ route('meetings.stream',$meeting) }}"></audio>
<div class="bar">
<button type="button" id="back3">−10 detik</button>
<button type="button" id="more3">+10 detik</button>
<button type="button" id="all3">Lanjut tanpa batas</button>
<span class="hint" id="status3" role="status"></span>
</div>
</div>
@endif
@foreach($meeting->notes['departments'] as $g=>$group)
<h3>{{ $group['name'] }}</h3>
@foreach($group['points'] as $i=>$point)
@php
    $review = $meeting->notes['_review'][$g.'-'.$i] ?? [];
    $clip = $review['clip'] ?? [];
@endphp
<article class="row3" data-origin="{{ $review['source'] ?? $point }}" data-a="{{ $clip[0] ?? '' }}" data-b="{{ $clip[1] ?? '' }}">
<div class="bar">
<div class="sentence"><span class="num3">{{ $i+1 }}</span>{{ $point }}
@if($review)<small class="edited"> · Ditinjau {{ $review['date'] }}</small>@endif
</div>
@if($hasAudio)<button class="play3" type="button">▶ Putar</button>@endif
@if($canEditPoint)<button class="edit3" type="button" aria-expanded="false">Koreksi</button>@endif
</div>
<div class="slot3"></div>
@if($canEditPoint)
<form class="pane form3" hidden method="post" action="{{ route('meetings.points',$meeting) }}">
@csrf
<input type="hidden" name="version" value="{{ $version }}">
<input type="hidden" name="group" value="{{ $g }}">
<input type="hidden" name="point" value="{{ $i }}">
<label>Isi poin<textarea required maxlength="3000" name="text">{{ $point }}</textarea></label>
@if($hasAudio)
<div class="bar clip3">
<label>Mulai (detik)<input type="number" min="0" name="start" value="{{ $clip[0] ?? '' }}"></label>
<button type="button" data-mark="start">Tandai awal</button>
<label>Selesai (detik)<input type="number" min="1" name="end" value="{{ $clip[1] ?? '' }}"></label>
<button type="button" data-mark="end">Tandai akhir</button>
<button type="button" class="test3">▶ Uji rentang</button>
</div>
<small>Klik Putar lalu tandai posisi dari pemutar. Kosongkan kedua waktu untuk kembali ke saran otomatis.</small>
@endif
<details>
<summary>Ingat istilah untuk rapat berikutnya (opsional)</summary>
<div class="bar">
<label>Istilah yang terdengar salah<input name="term" maxlength="70" placeholder="Misalnya Inkok"></label>
<label>Ejaan yang benar<input name="preferred" maxlength="70" placeholder="Misalnya INGCO"></label>
</div>
<small>Gunakan hanya untuk ejaan yang selalu konsisten. Berlaku pada ringkasan baru milik pemilik rapat ini, termasuk saat diringkas ulang. Transkrip asli dipertahankan.</small>
</details>
<div class="bar">
<button class="primary3" type="submit">Simpan koreksi</button>
<button class="cancel3" type="button">Batal</button>
<small>Perubahan teks memperbarui PDF lokal.</small>
</div>
</form>
@endif
</article>
@endforeach
@endforeach
@if($canChange)
@php
    $past = \Illuminate\Support\Facades\DB::table('meeting_point_reviews')->where('meeting_id',$meeting->id)->orderByDesc('id')->limit(50)->get();
    $terms = $meeting->user_id ? \App\Services\PointReview::vocabulary($meeting) : collect();
@endphp
@if($past->count())
<details class="pane"><summary>Riwayat koreksi · hingga 50 terbaru</summary>
@foreach($past as $entry)
<p><small>{{ $entry->created_at }} · {{ $entry->department }} · User #{{ $entry->editor_id }}</small><br>
@if($entry->before_text !== $entry->after_text)<del>{{ $entry->before_text }}</del><br>@endif
{{ $entry->after_text }}
@if(!is_null($entry->clip_start)) · {{ $entry->clip_start }}–{{ $entry->clip_end }} detik @endif
</p>
@endforeach
</details>
@endif
@if($terms->count())
<details class="pane"><summary>Kamus pemilik rapat · {{ $terms->count() }} istilah aktif</summary>
@foreach($terms as $term)
<form class="bar title" method="post" action="{{ route('meetings.forget',[$meeting,$term->id]) }}">
@csrf
<span>{{ $term->term }} → {{ $term->preferred }}</span><button type="submit">Nonaktifkan</button>
</form>
@endforeach
</details>
@endif
@endif
<script type="application/json" id="cues3">{!! json_encode($times, JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) !!}</script>
<script defer src="{{ asset('js/meeting-review-v3.js') }}"></script>
</section>
