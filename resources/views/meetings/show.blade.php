@extends('components.layout')
@section('title',$meeting->title)
@section('content')
<div class="page-head"><div><a class="backlink" href="{{ route('meetings.index') }}">← Dashboard</a><div class="eyebrow">RINCIAN MEETING</div><h1>{{ $meeting->title }}</h1><p class="muted">{{ $meeting->started_at->timezone(config('app.timezone'))->format('d F Y • H:i') }} • {{ $meeting->chunks_count }} bagian audio</p></div><span id="meeting-status" class="state state-{{ $meeting->status }}">{{ strtoupper($meeting->status) }}</span></div>
<div class="panel detail-panel">
<div class="section-heading"><h2>Progres otomatis</h2><div class="button-row">@if($meeting->document_path && str_ends_with(strtolower($meeting->document_path), '.pdf'))<a class="button primary" href="{{ route('meetings.pdf',$meeting) }}">↓ Unduh PDF</a>@endif @if($meeting->audio_path)<a class="button secondary" href="{{ route('meetings.audio',$meeting) }}">↓ Unduh Audio</a>@endif</div></div>
<div class="progress-highlight"><div><div class="eyebrow">TAHAP SAAT INI</div><h3 id="progress-stage">{{ $progress['stage_label'] }}</h3><p id="progress-hint">{{ $progress['hint'] }}</p></div><div class="progress-clock">Terakhir diperbarui: <strong id="progress-time">{{ $progress['stage_updated_at'] ?: 'Belum tersedia' }}</strong></div></div>
<div class="metrics progress-metrics"><div><span>ANTREAN AI</span><strong id="processing-queue">{{ $progress['processing_queue'] }} job</strong></div><div><span>BACKUP DRIVE</span><strong id="drive-progress">{{ $progress['drive_uploaded'] }}/{{ $progress['drive_total'] }} bagian</strong></div><div><span>ANTREAN DRIVE</span><strong id="drive-queue">{{ $progress['drive_queue'] }} job</strong></div></div>
<p class="muted mini" id="drive-hint">{{ $progress['drive_hint'] }}</p>
<div class="progress-steps">
@foreach(['queued','combining','transcribing','summarizing','document','email','completed'] as $key)
<div class="progress-step {{ $progress['stage']===$key ? 'is-current' : '' }}" data-stage="{{ $key }}"><span class="step-dot"></span><span>{{ $progress['steps'][$key] }}</span></div>
@endforeach
</div>
@if($meeting->status==='recording')<div class="alert warning">Rekaman masih berlangsung. Jika browser tertutup, buka kembali dashboard dari perangkat yang sama agar potongan yang tersimpan di browser dapat dipulihkan.</div>@endif
<div id="meeting-error" class="alert error {{ $meeting->error_message ? '' : 'hidden' }}">{{ $meeting->error_message }}</div>
<div id="drive-error" class="alert error {{ $progress['drive_error'] ? '' : 'hidden' }}">{{ $progress['drive_error'] ? 'Google Drive: '.$progress['drive_error'] : '' }}</div>
@if($canChange)
<div class="manual-actions"><div><b>Tindakan manual / pemulihan</b><p class="mini muted">Satu tombol untuk mencoba ulang backup Google Drive dan pembuatan notulen. Tidak menghapus rekaman.</p></div><div class="button-row">
<form method="post" action="{{ route('meetings.repair',$meeting) }}">@csrf<button class="button primary" type="submit" {{ $meeting->status==='recording' ? 'disabled' : '' }}>↻ Sinkronkan Drive &amp; Generate Notulen</button></form>
</div></div>
@endif
<div class="metrics"><div><span>STATUS EMAIL</span><strong id="email-state">{{ $meeting->emailed_at ? 'Terkirim' : (config('meeting.mail_enabled') ? 'Belum terkirim' : 'Nonaktif') }}</strong></div><div><span>STATUS FILE FINAL DRIVE</span><strong id="drive-state">{{ config('meeting.drive_enabled') ? ucfirst($meeting->drive_status) : 'Nonaktif' }}</strong></div><div><span>JUMLAH AUDIO</span><strong>{{ $meeting->chunks_count }}</strong></div></div>
@if($meeting->status === 'completed' && $meeting->notes)
@php
    $rev = $meeting->notes['_revision'] ?? [];
    $revBusy = \App\Jobs\ResummarizeMeeting::busy($rev);
@endphp
@if(!empty($rev['updated']))
<p class="mini">Notulen diperbarui {{ $rev['updated'] }}. Status email dan Drive di atas mengacu pada pengiriman sebelumnya.</p>
@endif
@if($canChange)
<div class="manual-actions">
<div><b>Ringkas ulang per departemen</b>
<p class="mini muted">Gunakan transkrip tersimpan. PDF baru hanya tersedia di aplikasi. Email dan Drive tidak dikirim ulang.</p>
@if($revBusy)
<p id="rev-status" role="status">{{ $rev['state'] === 'queued' ? 'Menunggu worker processing…' : 'AI sedang merangkum ulang…' }}</p>
<script>
(() => {
 const pollRevision = async () => {
   try {
     const r = await fetch(@json(route('meetings.revision-status',$meeting)), {headers:{Accept:'application/json'},cache:'no-store'});
     if (r.ok) {
       const result = await r.json();
       if (!result.busy) { location.reload(); return; }
       if (result.state === 'running') document.getElementById('rev-status').textContent='AI sedang merangkum ulang…';
     }
   } catch(e) {}
   setTimeout(pollRevision,5000);
 };
 setTimeout(pollRevision,5000);
})();
</script>
@elseif(in_array($rev['state'] ?? '', ['failed','queued','running'], true))
<p class="alert warning">
@if(($rev['reason'] ?? '') === 'empty')
AI belum menemukan poin yang dapat didukung dari transkrip. Buka “Lihat transkrip lengkap” di bawah dan periksa apakah percakapan terbaca.
@elseif(($rev['reason'] ?? '') === 'format')
Format jawaban AI tidak dapat dibaca. Periksa log aplikasi.
@elseif($rev['state'] === 'failed')
Ringkas ulang gagal. Periksa log aplikasi dan worker processing.
@else
Batas waktu status terlewati. Periksa antrean sebelum mencoba lagi.
@endif
Hasil sebelumnya tetap tersedia.</p>
@elseif(!trim((string) $meeting->transcript))
<p>Transkrip tidak tersedia untuk rapat ini.</p>
@elseif(config('meeting.demo_ai'))
<p>Ringkas ulang tidak tersedia dalam mode demo.</p>
@endif
</div>
<div class="button-row">
@if(!$revBusy && trim((string) $meeting->transcript) && !config('meeting.demo_ai'))
<form method="post" action="{{ route('meetings.resummarize',$meeting) }}" onsubmit="if(!confirm('Ringkasan baru mengganti poin dan penanda manual. Riwayat koreksi tetap tersedia. Lanjutkan? Pemakaian AI dapat dikenai biaya.')) return false; this.querySelector('button').disabled=true;">
@csrf
<input type="hidden" name="replace_reviewed" value="{{ \App\Services\PointReview::version($meeting) }}">
<button type="submit" class="button primary">Ringkas Ulang AI</button>
</form>
@endif
@if(!empty($rev['previous']) && str_ends_with($rev['previous'], '.pdf') && \Illuminate\Support\Facades\Storage::disk('local')->exists($rev['previous']))
<a class="button secondary" href="{{ route('meetings.previous-pdf',$meeting) }}">PDF sebelumnya</a>
@endif
</div>
</div>
@endif
@endif
@if($meeting->notes)
@if(!empty($meeting->notes['departments']))
@if($meeting->status === 'completed')
@include('partials.point-review')
@else
@include('partials.department-minutes', ['meeting' => $meeting])
@endif
@else
<div class="content-section"><h3>Ringkasan eksekutif</h3><p>{{ $meeting->notes['executive_summary'] ?? '—' }}</p></div>
<div class="content-section"><h3>Keputusan</h3><ul>@forelse($meeting->notes['decisions'] ?? [] as $line)<li>{{ $line }}</li>@empty<li>Belum disebutkan.</li>@endforelse</ul></div>
<div class="content-section"><h3>Action Items</h3><div class="table-wrap"><table class="data-table"><thead><tr><th>Tugas</th><th>PIC</th><th>Deadline</th></tr></thead><tbody>@forelse($meeting->notes['action_items'] ?? [] as $action)<tr><td>{{ $action['task'] ?? '—' }}</td><td>{{ $action['pic'] ?? '—' }}</td><td>{{ $action['deadline'] ?? '—' }}</td></tr>@empty<tr><td colspan="3">Belum disebutkan.</td></tr>@endforelse</tbody></table></div></div>

@endif
@endif
@if($meeting->transcript)<details class="transcript"><summary>Lihat transkrip lengkap</summary><pre>{{ $meeting->transcript }}</pre></details>@endif
<p class="mini muted">Diagnostik server: <code>storage/logs/worker-processing.log</code>, <code>storage/logs/worker-drive.log</code>, dan <code>storage/logs/laravel.log</code>. Progres halaman ini diperbarui setiap 5 detik.</p>
</div>
<script>
(()=>{
 const url=@json(route('meetings.status',$meeting)); let previousStatus=@json($meeting->status);
 const el=id=>document.getElementById(id);
 let busy=false;
 const poll=async()=>{
   if(busy)return; busy=true;
   try{
     const r=await fetch(url,{credentials:'same-origin',headers:{'Accept':'application/json'}});
     if(!r.ok)return;
     const d=await r.json(), p=d.progress;
     el('meeting-status').textContent=d.status.toUpperCase();
     el('meeting-status').className='state state-'+d.status;
     el('progress-stage').textContent=p.stage_label;
     el('progress-hint').textContent=p.hint;
     el('progress-time').textContent=p.stage_updated_at||'Belum tersedia';
     el('processing-queue').textContent=p.processing_queue+' job';
     el('drive-queue').textContent=p.drive_queue+' job';
     el('drive-progress').textContent=p.drive_uploaded+'/'+p.drive_total+' bagian';
     el('drive-hint').textContent=p.drive_hint;
     el('drive-state').textContent=d.drive_status;
     const err=el('meeting-error'); err.textContent=d.error||''; err.classList.toggle('hidden',!d.error);
     const derr=el('drive-error'); derr.textContent=p.drive_error?'Google Drive: '+p.drive_error:''; derr.classList.toggle('hidden',!p.drive_error);
     document.querySelectorAll('.progress-step').forEach(node=>node.classList.toggle('is-current',node.dataset.stage===p.stage));
     if(d.status==='completed' && previousStatus!=='completed')location.reload();
     previousStatus=d.status;
   }catch(e){}finally{busy=false;}
 };
 setInterval(poll,5000);
})();
</script>
@endsection
