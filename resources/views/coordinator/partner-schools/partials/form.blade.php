{{-- Shared by create.blade.php and edit.blade.php. $partnerSchool is null on create. --}}
@php
    $partnerSchool = $partnerSchool ?? null;

    $typeSelect = old('school_type', $partnerSchool?->school_type);

    $hasMoaFile = filled($partnerSchool?->moa_file);

    // Divisions already used by other schools, offered as suggestions while typing
    $divisionSuggestions = \App\Models\PartnerSchool::query()
        ->whereNotNull('moa_division')
        ->where('moa_division', '!=', '')
        ->distinct()
        ->orderBy('moa_division')
        ->pluck('moa_division');

    $input = 'w-full px-3.5 py-2.5 rounded-xl border-2 bg-white text-sm text-slate-700 outline-none transition-all focus:ring-2 focus:ring-blue-300 focus:border-blue-400';
@endphp

{{-- ══════════════ 1. FIND THE SCHOOL ══════════════ --}}
<div class="space-y-4">
    <div>
        <h2 class="text-sm font-bold uppercase tracking-wider text-slate-400">1. Find the school on the map</h2>
        <p class="text-xs text-slate-500 mt-0.5">
            Search for the school with the search bar on the map, then adjust the pin if needed.
            The name, address and coordinates fill in automatically. You can still edit the name and address.
        </p>
    </div>

    <div id="school-map" class="h-80 w-full rounded-2xl border-2 border-slate-200 relative z-0"></div>

    <div>
        <label for="school_name" class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1.5">School Name <span class="text-red-500">*</span></label>
        <input type="text" name="school_name" id="school_name" required
               value="{{ old('school_name', $partnerSchool?->school_name) }}"
               placeholder="Search the map or type the school name"
               class="{{ $input }} @error('school_name') border-red-300 @else border-slate-200 @enderror" />
    </div>

    <div>
        <label for="address" class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1.5">Address <span class="text-red-500">*</span></label>
        <input type="text" name="address" id="address" required
               value="{{ old('address', $partnerSchool?->address) }}"
               placeholder="Filled in from the map"
               class="{{ $input }} @error('address') border-red-300 @else border-slate-200 @enderror" />
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 bg-slate-50 p-4 rounded-xl border border-slate-200/80">
        <div>
            <label for="latitude" class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">Latitude <span class="text-red-500">*</span></label>
            <input type="text" name="latitude" id="latitude" readonly
                   value="{{ old('latitude', $partnerSchool?->latitude) }}" placeholder="Pick on the map"
                   class="w-full px-3 py-2 bg-slate-100 border border-slate-300 rounded-lg text-xs font-mono text-slate-700 cursor-not-allowed" />
        </div>
        <div>
            <label for="longitude" class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">Longitude <span class="text-red-500">*</span></label>
            <input type="text" name="longitude" id="longitude" readonly
                   value="{{ old('longitude', $partnerSchool?->longitude) }}" placeholder="Pick on the map"
                   class="w-full px-3 py-2 bg-slate-100 border border-slate-300 rounded-lg text-xs font-mono text-slate-700 cursor-not-allowed" />
        </div>
        <div>
            <label for="radius_meters" class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">Check-in Radius (meters) <span class="text-red-500">*</span></label>
            <input type="number" name="radius_meters" id="radius_meters" min="10" max="1000" required
                   value="{{ old('radius_meters', $partnerSchool?->radius_meters ?? 100) }}"
                   class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs font-mono text-slate-700 focus:ring-2 focus:ring-blue-300" />
            <p class="text-[10px] text-slate-400 mt-1">Used later to check students are at the school when they Time In and Out.</p>
        </div>
    </div>
    @error('latitude')
        <p class="text-xs font-medium text-red-600">{{ $message }}</p>
    @enderror
</div>

<hr class="border-slate-100" />

{{-- ══════════════ 2. TYPE & SLOTS ══════════════ --}}
<div class="space-y-4">
    <h2 class="text-sm font-bold uppercase tracking-wider text-slate-400">2. School Type &amp; Slots</h2>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
        <div class="sm:col-span-2">
            <label for="school_type" class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1.5">School Type <span class="text-red-500">*</span></label>
            <select name="school_type" id="school_type" required
                    class="{{ $input }} @error('school_type') border-red-300 @else border-slate-200 @enderror">
                <option value="" disabled {{ $typeSelect ? '' : 'selected' }}>Select type...</option>
                @foreach (\App\Models\PartnerSchool::TYPES as $type)
                    <option value="{{ $type }}" @selected($typeSelect === $type)>{{ $type }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="available_slots" class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1.5">Available Slots <span class="text-red-500">*</span></label>
            <input type="number" name="available_slots" id="available_slots" min="0" required
                   value="{{ old('available_slots', $partnerSchool?->available_slots ?? 0) }}"
                   class="{{ $input }} @error('available_slots') border-red-300 @else border-slate-200 @enderror" />
            @if ($partnerSchool && $partnerSchool->deployedCount() > 0)
                <p class="mt-1 text-[11px] text-slate-400">
                    {{ $partnerSchool->deployedCount() }} {{ $partnerSchool->deployedCount() === 1 ? 'student is' : 'students are' }} deployed here.
                    If you go lower, you will be asked to move the students who no longer fit to another school.
                </p>
            @endif
        </div>
    </div>
</div>

<hr class="border-slate-100" />

{{-- ══════════════ 3. PRINCIPAL & CONTACT ══════════════ --}}
<div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
    <div>
        <label for="principal_name" class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1.5">Principal Name <span class="text-red-500">*</span></label>
        <input type="text" name="principal_name" id="principal_name" required
               value="{{ old('principal_name', $partnerSchool?->principal_name) }}"
               class="{{ $input }} @error('principal_name') border-red-300 @else border-slate-200 @enderror" />
    </div>
    <div>
        <label for="contact_number" class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1.5">Contact Number</label>
        <input type="text" name="contact_number" id="contact_number"
               value="{{ old('contact_number', $partnerSchool?->contact_number) }}"
               class="{{ $input }} border-slate-200" />
    </div>
    <div>
        <label for="email" class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1.5">Email Address</label>
        <input type="email" name="email" id="email"
               value="{{ old('email', $partnerSchool?->email) }}"
               class="{{ $input }} @error('email') border-red-300 @else border-slate-200 @enderror" />
    </div>
</div>

<hr class="border-slate-100" />

{{-- ══════════════ 4. MOA (all required) ══════════════ --}}
<div class="space-y-4">
    <h2 class="text-sm font-bold uppercase tracking-wider text-slate-400">4. Memorandum of Agreement (MOA)</h2>

    @if ($partnerSchool && ($partnerSchool->moa_started_at || $partnerSchool->moa_expires_at))
        <div class="p-3 rounded-xl border text-xs font-medium flex flex-wrap items-center gap-x-4 gap-y-1
            {{ $partnerSchool->hasValidMoa() ? 'bg-emerald-50 border-emerald-200 text-emerald-700' : 'bg-amber-50 border-amber-200 text-amber-700' }}">
            <span class="font-bold uppercase tracking-wider text-[10px]">
                {{ $partnerSchool->hasValidMoa() ? 'Active MOA' : 'Inactive / Expired MOA' }}
            </span>
            @if ($partnerSchool->moa_started_at)
                <span>Started: {{ $partnerSchool->moa_started_at->format('M d, Y') }}</span>
            @endif
            @if ($partnerSchool->moa_expires_at)
                <span>Expires: {{ $partnerSchool->moa_expires_at->format('M d, Y') }}</span>
            @endif
        </div>
    @endif

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
        <div>
            <label for="moa_started_at" class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1.5">MOA Start Date <span class="text-red-500">*</span></label>
            <input type="date" name="moa_started_at" id="moa_started_at" required
                   value="{{ old('moa_started_at', $partnerSchool?->moa_started_at?->format('Y-m-d')) }}"
                   class="{{ $input }} @error('moa_started_at') border-red-300 @else border-slate-200 @enderror" />
        </div>
        <div>
            <label for="moa_expires_at" class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1.5">MOA Expiration Date <span class="text-red-500">*</span></label>
            <input type="date" name="moa_expires_at" id="moa_expires_at" required
                   value="{{ old('moa_expires_at', $partnerSchool?->moa_expires_at?->format('Y-m-d')) }}"
                   class="{{ $input }} @error('moa_expires_at') border-red-300 @else border-slate-200 @enderror" />
            <p class="text-[11px] text-slate-400 mt-1">Must be on or after the start date.</p>
        </div>
    </div>

    {{-- Division --}}
    <div>
        <label for="moa_division" class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1.5">
            Division <span class="text-red-500">*</span>
        </label>
        <input type="text" name="moa_division" id="moa_division" required maxlength="255"
               list="division-suggestions" autocomplete="off"
               value="{{ old('moa_division', $partnerSchool?->moa_division) }}"
               placeholder="e.g. Schools Division of Pangasinan I"
               class="{{ $input }} @error('moa_division') border-red-300 @else border-slate-200 @enderror" />
        <datalist id="division-suggestions">
            @foreach ($divisionSuggestions as $suggestion)
                <option value="{{ $suggestion }}"></option>
            @endforeach
        </datalist>
        <p class="text-[11px] text-slate-400 mt-1">The Division this school belongs to, as written in the MOA.</p>
        @error('moa_division')
            <p class="text-xs font-medium text-red-600 mt-1">{{ $message }}</p>
        @enderror
    </div>

    <div>
        <label for="moa_file" class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1.5">
            MOA Document (PDF, max 5MB) @if (! $hasMoaFile)<span class="text-red-500">*</span>@endif
        </label>

        @if ($hasMoaFile)
            <div class="p-3 bg-slate-50 border border-slate-200 rounded-xl flex items-center justify-between gap-3 mb-2">
                <div class="min-w-0">
                    <p class="text-xs font-semibold text-slate-700">Current MOA on file</p>
                    <p class="text-[10px] text-slate-400">Upload a new PDF only if you want to replace it.</p>
                </div>
                <a href="{{ \Illuminate\Support\Facades\Storage::url($partnerSchool->moa_file) }}" target="_blank"
                   class="px-2.5 py-1 text-xs font-medium text-blue-600 hover:bg-blue-50 rounded-lg shrink-0">View PDF</a>
            </div>
        @endif

        <input type="file" name="moa_file" id="moa_file" accept="application/pdf" @if (! $hasMoaFile) required @endif
               class="w-full px-3 py-2 rounded-xl border-2 border-dashed @error('moa_file') border-red-300 @else border-slate-200 @enderror text-xs text-slate-500 file:mr-4 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100" />
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // ── Map ──
    if (typeof maplibregl === 'undefined') {
        console.error('MapLibre GL JS failed to load.');
        return;
    }

    const DEFAULT_LAT = 15.9758;
    const DEFAULT_LNG = 120.5707;

    const nameInput    = document.getElementById('school_name');
    const addressInput = document.getElementById('address');
    const latInput     = document.getElementById('latitude');
    const lngInput     = document.getElementById('longitude');
    const radiusInput  = document.getElementById('radius_meters');

    const hasPoint = latInput.value !== '' && lngInput.value !== '';
    const startLat = hasPoint ? parseFloat(latInput.value) : DEFAULT_LAT;
    const startLng = hasPoint ? parseFloat(lngInput.value) : DEFAULT_LNG;

    let radius   = parseInt(radiusInput.value) || 100;
    let marker   = null;
    let mapReady = false;

    const map = new maplibregl.Map({
        container: 'school-map',
        style: 'https://basemaps.cartocdn.com/gl/voyager-gl-style/style.json',
        center: [startLng, startLat],
        zoom: hasPoint ? 16 : 13
    });

    map.addControl(new maplibregl.NavigationControl(), 'top-right');

    // Geofence circle (Turf.js)
    function drawCircle(lng, lat) {
        if (! mapReady || typeof turf === 'undefined') return;

        const circle = turf.circle([lng, lat], radius / 1000, { steps: 64, units: 'kilometers' });
        const source = map.getSource('geofence');

        if (source) {
            source.setData(circle);
            return;
        }

        map.addSource('geofence', { type: 'geojson', data: circle });
        map.addLayer({ id: 'geofence-fill', type: 'fill', source: 'geofence',
            paint: { 'fill-color': '#3b82f6', 'fill-opacity': 0.25 } });
        map.addLayer({ id: 'geofence-stroke', type: 'line', source: 'geofence',
            paint: { 'line-color': '#2563eb', 'line-width': 2 } });
    }

    // Photon (OpenStreetMap), free, no API key
    function label(props, withName = true) {
        return [withName ? props.name : null, props.street, props.district, props.city || props.town || props.county, props.state, props.country]
            .filter(Boolean).join(', ');
    }

    async function reverseGeocode(lat, lng) {
        try {
            const res  = await fetch(`https://photon.komoot.io/reverse?lon=${lng}&lat=${lat}`);
            const data = await res.json();
            const feature = data.features && data.features[0];
            return feature ? (label(feature.properties, false) || null) : null;
        } catch (e) {
            console.error('Reverse geocoding failed:', e);
            return null;
        }
    }

    async function setLocation(lat, lng, address = null) {
        latInput.value = lat.toFixed(7);
        lngInput.value = lng.toFixed(7);

        if (! marker) {
            marker = new maplibregl.Marker({ draggable: true, color: '#2563eb' })
                .setLngLat([lng, lat])
                .addTo(map);

            marker.on('dragend', function () {
                const p = marker.getLngLat();
                setLocation(p.lat, p.lng);
            });
        } else {
            marker.setLngLat([lng, lat]);
        }

        drawCircle(lng, lat);

        const resolved = address || await reverseGeocode(lat, lng);
        if (resolved) addressInput.value = resolved;
    }

    const geocoderApi = {
        forwardGeocode: async (config) => {
            const features = [];
            try {
                // lat/lon only bias the results toward Urdaneta
                const url  = `https://photon.komoot.io/api/?q=${encodeURIComponent(config.query)}&limit=6&lat=${DEFAULT_LAT}&lon=${DEFAULT_LNG}`;
                const res  = await fetch(url);
                const data = await res.json();

                for (const feature of data.features) {
                    const props = feature.properties;
                    const text  = label(props);

                    features.push({
                        type: 'Feature',
                        geometry: feature.geometry,
                        place_name: text || props.name || 'Unknown location',
                        text: props.name || text,
                        place_type: ['place'],
                        center: feature.geometry.coordinates
                    });
                }
            } catch (e) {
                console.error('Geocoding search failed:', e);
            }
            return { features: features };
        }
    };

    const geocoder = new MaplibreGeocoder(geocoderApi, {
        maplibregl: maplibregl,
        placeholder: 'Search for the school...',
        showResultsWhileTyping: true
    });

    map.addControl(geocoder, 'top-left');

    // A search result fills the name, the address and the coordinates
    geocoder.on('result', function (e) {
        const [lng, lat] = e.result.geometry.coordinates;

        map.flyTo({ center: [lng, lat], zoom: 16 });

        if (e.result.text) nameInput.value = e.result.text;

        setLocation(lat, lng, e.result.place_name);
    });

    map.on('load', function () {
        mapReady = true;

        if (hasPoint) {
            setLocation(startLat, startLng, addressInput.value || null);
        }

        // Clicking the map moves the pin and refreshes the address (not the name)
        map.on('click', function (e) {
            setLocation(e.lngLat.lat, e.lngLat.lng);
        });
    });

    radiusInput.addEventListener('input', function () {
        radius = Math.min(1000, Math.max(10, parseInt(radiusInput.value) || 100));

        if (latInput.value && lngInput.value) {
            drawCircle(parseFloat(lngInput.value), parseFloat(latInput.value));
        }
    });

    // Enter inside the map search must not submit the form
    document.getElementById('school-map').addEventListener('keydown', function (e) {
        if (e.key === 'Enter') e.preventDefault();
    });

    // A location is required
    latInput.closest('form').addEventListener('submit', function (e) {
        if (! latInput.value || ! lngInput.value) {
            e.preventDefault();
            document.getElementById('school-map').scrollIntoView({ behavior: 'smooth', block: 'center' });
            alert('Pick the school location on the map first.');
        }
    });
});
</script>