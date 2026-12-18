<?php
namespace App\Http\Controllers;

use App\Jobs\IndexMeetingAudio;
use App\Jobs\ResummarizeMeeting;
use App\Models\Meeting;
use App\Services\PdfMinutesService;
use App\Services\PointReview;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MeetingPointController extends Controller
{
    private function editor(Request $r, Meeting $m): void
    {
        abort_unless($r->user()->is_admin || $m->user_id === $r->user()->id, 403);
    }

    public function stream(Request $request, Meeting $meeting)
    {
        abort_unless($request->user()->can('view-history') || $meeting->user_id === $request->user()->id,403);
        $disk = Storage::disk('local');
        abort_unless($meeting->audio_path && $disk->exists($meeting->audio_path),404);
        return response()->file($disk->path($meeting->audio_path), [
            'Content-Type'=>'audio/mp4','Cache-Control'=>'private, no-store',
            'Content-Disposition'=>'inline','X-Content-Type-Options'=>'nosniff',
        ])->setPrivate();
    }

    public function index(Request $request, Meeting $meeting)
    {
        $this->editor($request,$meeting);
        abort_unless($meeting->status === 'completed' && PointReview::files($meeting)
            && config('meeting.whisper_python'), 422);
        $key = IndexMeetingAudio::key($meeting->id);
        if (in_array(Cache::get($key), ['done','failed'], true)) Cache::forget($key);
        if (Cache::add($key,'queued',3900)) {
            try { IndexMeetingAudio::dispatch($meeting->id); }
            catch (\Throwable $e) { Cache::forget($key); throw $e; }
        }
        return back()->with('message','Penanda waktu masuk antrean processing.');
    }

    public function progress(Request $request, Meeting $meeting)
    {
        $this->editor($request,$meeting);
        return response()->json(['state'=>Cache::get(IndexMeetingAudio::key($meeting->id))])
            ->header('Cache-Control','no-store');
    }

    public function forget(Request $request, Meeting $meeting, int $rule)
    {
        $this->editor($request,$meeting);
        abort_unless($meeting->user_id && ($request->user()->id === $meeting->user_id || $request->user()->is_admin),403);
        DB::table('meeting_point_reviews')->where('owner_id',$meeting->user_id)
            ->where('id',$rule)->update(['active'=>false]);
        return back()->with('message','Istilah dinonaktifkan untuk ringkasan berikutnya.');
    }

    public function save(Request $request, Meeting $meeting, PdfMinutesService $pdf)
    {
        $this->editor($request,$meeting);
        $termRule = ['nullable','string','max:70','regex:/^[\pL\pN .&()\/-]+$/u'];
        $v = $request->validate([
            'version'=>'required|string|size:64','group'=>'required|integer|min:0','point'=>'required|integer|min:0',
            'text'=>'required|string|max:3000','start'=>'nullable|required_with:end|integer|min:0|max:604800',
            'end'=>'nullable|required_with:start|integer|gt:start|max:604800',
            'term'=>[...$termRule,'required_with:preferred'],'preferred'=>[...$termRule,'required_with:term'],
        ]);
        $error = DB::transaction(function () use ($request,$meeting,$pdf,$v) {
            $m = Meeting::whereKey($meeting->id)->lockForUpdate()->firstOrFail();
            $this->editor($request,$m);
            $notes = $m->notes;
            if ($m->status !== 'completed' || ResummarizeMeeting::busy($notes['_revision'] ?? [])
                || !hash_equals(PointReview::version($m), $v['version'])) {
                return 'Notulen berubah atau sedang diproses. Muat ulang sebelum mengedit.';
            }
            $g=(int)$v['group']; $i=(int)$v['point']; $key="$g-$i";
            $old=$notes['departments'][$g]['points'][$i] ?? null;
            abort_unless(is_string($old),422);
            $new=trim($v['text']);
            $clip=isset($v['start']) ? [(int)$v['start'],(int)$v['end']] : null;
            if ($clip && !$m->audio_path) return 'Audio tidak tersedia.';
            $term=trim($v['term'] ?? ''); $preferred=trim($v['preferred'] ?? '');
            if ($term !== '') {
                if (!$m->user_id || $term === $preferred || mb_strlen($term)<2
                    || !preg_match('/\pL/u',$term) || !preg_match('/\pL/u',$preferred)
                    || (mb_stripos($old,$term)===false && mb_stripos((string)$m->transcript,$term)===false)
                    || mb_stripos($new,$preferred)===false) {
                    return 'Istilah asal harus ada di poin atau transkrip dan ejaan baru harus ada di hasil koreksi.';
                }
                DB::table('meeting_point_reviews')->where('owner_id',$m->user_id)
                    ->whereRaw('LOWER(term) = ?', [mb_strtolower($term)])->update(['active'=>false]);
            }
            $prev=$notes['_review'][$key] ?? [];
            if ($new===$old && $term==='' && $clip===($prev['clip'] ?? null)) return 'Belum ada perubahan.';
            DB::table('meeting_point_reviews')->insert([
                'meeting_id'=>$m->id, 'owner_id'=>$m->user_id,'editor_id'=>$request->user()->id,
                'department'=>mb_substr($notes['departments'][$g]['name'],0,250),'before_text'=>$old,'after_text'=>$new,
                'clip_start'=>$clip[0] ?? null,'clip_end'=>$clip[1] ?? null,
                'term'=>$term ?: null,'preferred'=>$preferred ?: null,'active'=>$term!=='','created_at'=>now(),
            ]);
            $notes['_review'][$key]=['source'=>$prev['source'] ?? $old,'clip'=>$clip,'date'=>now()->format('d.m.Y H:i')];
            $notes['departments'][$g]['points'][$i]=$new;
            $m->notes=$notes;
            if ($new !== $old) {
                $path=$pdf->create($m,true);
                $notes['_revision']=array_merge($notes['_revision'] ?? [], [
                    'state'=>'done','previous'=>$m->document_path,'updated'=>now()->format('d.m.Y H:i'),
                ]);
                $m->document_path=$path;
            }
            $m->notes=$notes;
            $m->saveOrFail();
            return null;
        });
        return back()->with('message',$error ?: 'Koreksi berhasil disimpan.');
    }
}
