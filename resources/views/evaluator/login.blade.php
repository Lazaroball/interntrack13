{{-- resources/views/evaluator/login.blade.php --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Evaluator Access – InternTrack</title>
    <link rel="icon" href="{{ asset('images/CTE.jpg') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased flex items-center justify-center px-4 py-10">

<div class="w-full max-w-md space-y-6">

    <div class="text-center">
        <img src="{{ asset('images/CTE.jpg') }}" alt="CTE logo" class="w-14 h-14 rounded-xl object-cover mx-auto mb-3">
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">InternTrack · UCU CTE</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Evaluator Access</h1>
        <p class="text-sm text-slate-400 mt-1">Enter the code the supervisor gave you. You will fill in your details next.</p>
    </div>

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 space-y-5">

        @if ($errors->any())
            <div class="px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-600 text-sm font-medium">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('evaluator.login.store') }}" class="space-y-5">
            @csrf

            <div>
                <label for="code" class="block text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5">Access Code</label>
                <input type="text" name="code" id="code" required maxlength="32" autofocus autocomplete="off"
                       autocapitalize="characters" spellcheck="false" placeholder="XXXXX-XXXXX"
                       value="{{ strtoupper((string) old('code', request()->query('code', ''))) }}"
                       oninput="this.value = this.value.toUpperCase()"
                       class="w-full px-4 py-3 rounded-xl border-2 border-slate-200 bg-white text-center text-xl font-mono font-bold tracking-[0.2em] text-slate-800
                              outline-none transition-all duration-200 focus:ring-2 focus:ring-blue-300 focus:border-blue-400" />
            </div>

            <button type="submit"
                    class="w-full inline-flex items-center justify-center px-5 py-3 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-bold transition-all duration-150 shadow-sm shadow-blue-200">
                Continue
            </button>
        </form>

        <ul class="text-[11px] text-slate-400 space-y-1 list-disc list-inside">
            <li>One code covers the students you were assigned to grade.</li>
            <li>Many evaluators can use the same code.</li>
            <li>The code opens on the demo date.</li>
            <li>No account is needed.</li>
        </ul>
    </div>
</div>

</body>
</html>