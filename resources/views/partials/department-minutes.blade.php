<div class="content-section">
<h2 style="margin:0 0 12px">Notulen {{ $meeting->started_at->timezone(config('app.timezone'))->format('d.m.Y') }}</h2>
@foreach($meeting->notes['departments'] as $group)
<h3 style="margin:14px 0 4px;page-break-after:avoid">{{ $group['name'] }}</h3>
<ul style="list-style-type:square;margin:0 0 8px 18px;padding:0">
@foreach($group['points'] as $point)
<li style="margin-bottom:4px;page-break-inside:avoid">{{ $point }}</li>
@endforeach
</ul>
@endforeach
</div>
