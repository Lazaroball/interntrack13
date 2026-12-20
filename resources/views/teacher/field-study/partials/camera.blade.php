<div class="rounded-xl border border-slate-200 p-4 space-y-3">
    <p class="text-xs font-bold uppercase tracking-widest text-slate-400">
        Photo of the paper form (live camera only)
    </p>
    <p class="text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
        Optional when you and the Principal both signed above. <span class="font-semibold">Required if you did not sign above</span>:
        then take a photo of the paper form signed by both of you.
    </p>

    <input type="hidden" name="photo_data" :value="photo">

    @if ($currentPhotoUrl ?? null)
        <div x-show="! photo && ! active">
            <p class="text-xs text-slate-500 mb-2">Current photo. Take a new one only if it needs to be replaced.</p>
            <img src="{{ $currentPhotoUrl }}" alt="Current signed form" class="max-h-72 rounded-xl border border-slate-200">
        </div>
    @endif

    <div x-show="active" x-cloak class="space-y-3">
        <video x-ref="video" playsinline muted class="w-full max-h-96 rounded-xl bg-black"></video>
        <div class="flex gap-3">
            <button type="button" @click="capture()" class="px-4 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">Take Photo</button>
            <button type="button" @click="stop()" class="px-4 py-2.5 rounded-xl border-2 border-slate-200 text-slate-600 text-sm font-semibold">Cancel</button>
        </div>
    </div>

    <div x-show="photo" x-cloak class="space-y-3">
        <img :src="photo" alt="Captured form" class="max-h-96 rounded-xl border border-slate-200">
        <button type="button" @click="retake()" class="px-4 py-2.5 rounded-xl border-2 border-slate-200 text-slate-600 text-sm font-semibold">Retake</button>
    </div>

    <canvas x-ref="canvas" class="hidden"></canvas>

    <div x-show="! active && ! photo">
        <button type="button" @click="start()" class="px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-sm font-semibold">
            {{ ($currentPhotoUrl ?? null) ? 'Take a New Photo' : 'Open Camera' }}
        </button>
    </div>

    <p x-show="error" x-cloak x-text="error" class="text-xs font-semibold text-rose-600"></p>
</div>