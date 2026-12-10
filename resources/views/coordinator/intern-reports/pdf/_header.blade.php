{{-- Title block: HEI name, report title, school year and stage --}}
@if (filled($hei))
    <div class="center muted" style="font-size: 8.5px; text-transform: uppercase; letter-spacing: .5px;">{{ $hei }}</div>
@endif
<h1>{{ $title }}</h1>
<p class="meta">
    School Year {{ $schoolYear }}
    @if ($usesFilters)
        &nbsp;&middot;&nbsp; {{ $stage === 'All' ? 'Field Study and Internship' : $stage }}
    @endif
</p>
