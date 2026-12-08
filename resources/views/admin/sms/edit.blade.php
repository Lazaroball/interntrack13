{{-- resources/views/admin/sms/edit.blade.php --}}
<x-admin-layout title="SMS">
    <x-slot name="header">
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Super Admin</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">SMS</h1>
        <p class="text-sm text-slate-400 mt-0.5">Text messages to students through your TextBee phone.</p>
    </x-slot>

    @php
        $badge = [
            'sent'    => 'bg-emerald-50 text-emerald-700',
            'merged'  => 'bg-emerald-50 text-emerald-700',
            'pending' => 'bg-blue-50 text-blue-700',
            'skipped' => 'bg-slate-100 text-slate-600',
            'failed'  => 'bg-red-50 text-red-600',
        ];
        $monthPct = $settings->monthly_limit > 0 ? min(100, (int) round($month / $settings->monthly_limit * 100)) : 0;
    @endphp

    <div class="py-8">
        <div class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="max-w-4xl space-y-5">

                @if (session('success'))
                    <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-700">{{ session('success') }}</div>
                @endif
                @if ($errors->any())
                    <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-600 space-y-1">
                        @foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach
                    </div>
                @endif

                @if (! $configured)
                    <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-semibold text-amber-700">
                        SMS is not ready: add <code>TEXTBEE_API_KEY</code> (and <code>TEXTBEE_DEVICE_ID</code>) to <code>.env</code>, then run <code>php artisan optimize:clear</code>.
                    </div>
                @elseif ($driver === 'log')
                    <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-semibold text-amber-700">
                        Test mode: <code>SMS_DRIVER=log</code>. Texts are only written to <code>storage/logs/laravel.log</code>. Set <code>SMS_DRIVER=textbee</code> to really send.
                    </div>
                @endif

                {{-- Quota --}}
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-5">
                        <p class="text-xs font-bold uppercase tracking-widest text-slate-400">This month</p>
                        <p class="text-2xl font-extrabold text-slate-800 mt-1">{{ $month }}<span class="text-slate-400 font-semibold text-base"> / {{ $settings->monthly_limit ?: 'no limit' }}</span></p>
                        @if ($settings->monthly_limit > 0)
                            <div class="mt-2 h-2 rounded-full bg-slate-100 overflow-hidden">
                                <div class="h-2 rounded-full {{ $monthPct >= 90 ? 'bg-red-500' : ($monthPct >= 70 ? 'bg-amber-500' : 'bg-blue-500') }}" style="width: {{ $monthPct }}%"></div>
                            </div>
                        @endif
                    </div>
                    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-5">
                        <p class="text-xs font-bold uppercase tracking-widest text-slate-400">Today</p>
                        <p class="text-2xl font-extrabold text-slate-800 mt-1">{{ $today }}<span class="text-slate-400 font-semibold text-base"> / {{ $settings->daily_limit }}</span></p>
                    </div>
                    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-5">
                        <p class="text-xs font-bold uppercase tracking-widest text-slate-400">Waiting to send</p>
                        <p class="text-2xl font-extrabold text-slate-800 mt-1">{{ $pending }}</p>
                    </div>
                </div>

                {{-- Settings --}}
                <form method="POST" action="{{ route('admin.sms.update') }}" class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 space-y-6">
                    @csrf
                    @method('PUT')

                    <label class="flex items-start gap-3">
                        <input type="checkbox" name="enabled" value="1" @checked(old('enabled', $settings->enabled)) class="mt-1 rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                        <span>
                            <span class="block text-sm font-extrabold text-slate-800">Send text messages</span>
                            <span class="block text-xs text-slate-400">Only students who saved a mobile number in their profile receive texts. The TextBee phone must stay on and online.</span>
                        </span>
                    </label>

                    <div>
                        <h2 class="text-sm font-extrabold text-slate-800 mb-2">Which events send a text</h2>
                        <div class="space-y-2">
                            @foreach ($events as $key => $label)
                                <label class="flex items-start gap-3 text-sm text-slate-600">
                                    <input type="checkbox" name="events[]" value="{{ $key }}" @checked(in_array($key, old('events', $allowed), true)) class="mt-0.5 rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                                    <span>{{ $label }}</span>
                                </label>
                            @endforeach
                        </div>
                        <p class="text-xs text-slate-400 mt-2">Every event is always shown in the app too. Texts only add to it.</p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-500 mb-1">Monthly limit (0 = no limit)</label>
                            <input type="number" name="monthly_limit" min="0" value="{{ old('monthly_limit', $settings->monthly_limit) }}" class="w-full rounded-xl border-slate-200 text-sm focus:border-blue-500 focus:ring-blue-500">
                            <p class="text-[11px] text-slate-400 mt-1">TextBee Free = 300 a month. Sending stops at this number.</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-500 mb-1">Daily limit (all students)</label>
                            <input type="number" name="daily_limit" min="1" value="{{ old('daily_limit', $settings->daily_limit) }}" class="w-full rounded-xl border-slate-200 text-sm focus:border-blue-500 focus:ring-blue-500">
                            <p class="text-[11px] text-slate-400 mt-1">TextBee Free = 50 a day. The rest waits for tomorrow.</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-500 mb-1">Texts per student per day</label>
                            <input type="number" name="per_student_daily" min="1" max="10" value="{{ old('per_student_daily', $settings->per_student_daily) }}" class="w-full rounded-xl border-slate-200 text-sm focus:border-blue-500 focus:ring-blue-500">
                            <p class="text-[11px] text-slate-400 mt-1">Notices waiting together are merged into one text.</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-500 mb-1">Wait before sending (minutes)</label>
                            <input type="number" name="delay_minutes" min="0" max="60" value="{{ old('delay_minutes', $settings->delay_minutes) }}" class="w-full rounded-xl border-slate-200 text-sm focus:border-blue-500 focus:ring-blue-500">
                            <p class="text-[11px] text-slate-400 mt-1">No text is sent if the student already read the notice in the app.</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-500 mb-1">Send texts from (Manila time)</label>
                            <input type="time" name="quiet_start" value="{{ old('quiet_start', $settings->quiet_start) }}" class="w-full rounded-xl border-slate-200 text-sm focus:border-blue-500 focus:ring-blue-500">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-500 mb-1">Until</label>
                            <input type="time" name="quiet_end" value="{{ old('quiet_end', $settings->quiet_end) }}" class="w-full rounded-xl border-slate-200 text-sm focus:border-blue-500 focus:ring-blue-500">
                            <p class="text-[11px] text-slate-400 mt-1">Texts made outside these hours wait for the next morning.</p>
                        </div>
                    </div>

                    <div class="flex justify-end">
                        <button type="submit" class="rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">Save</button>
                    </div>
                </form>

                {{-- Test --}}
                <form method="POST" action="{{ route('admin.sms.test') }}" class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                    @csrf
                    <h2 class="text-sm font-extrabold text-slate-800">Send a test text</h2>
                    <p class="text-xs text-slate-400 mt-0.5 mb-3">Sent right away, so you can check the API key and the phone. It uses one text of your quota.</p>
                    <div class="flex flex-col sm:flex-row gap-3">
                        <input type="text" name="number" value="{{ old('number') }}" placeholder="09123456789" class="flex-1 rounded-xl border-slate-200 text-sm focus:border-blue-500 focus:ring-blue-500">
                        <button type="submit" class="rounded-xl border border-slate-200 px-5 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Send test</button>
                    </div>
                </form>

                {{-- Recent texts --}}
                <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                    <h2 class="text-sm font-extrabold text-slate-800 mb-3">Recent texts</h2>
                    @if ($logs->isEmpty())
                        <p class="text-sm text-slate-400">Nothing yet.</p>
                    @else
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead>
                                    <tr class="text-left text-[11px] uppercase tracking-widest text-slate-400">
                                        <th class="py-2 pr-3">When</th>
                                        <th class="py-2 pr-3">To</th>
                                        <th class="py-2 pr-3">Message</th>
                                        <th class="py-2">Status</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach ($logs as $log)
                                        <tr>
                                            <td class="py-2 pr-3 whitespace-nowrap text-slate-500">{{ ($log->sent_at ?? $log->created_at)->timezone('Asia/Manila')->format('M d, g:i A') }}</td>
                                            <td class="py-2 pr-3 whitespace-nowrap text-slate-600">{{ $log->to ?: '-' }}</td>
                                            <td class="py-2 pr-3 text-slate-600">{{ $log->message }}</td>
                                            <td class="py-2 whitespace-nowrap">
                                                <span class="rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $badge[$log->status] ?? 'bg-slate-100 text-slate-600' }}">{{ ucfirst($log->status) }}</span>
                                                @if ($log->reason)<span class="block text-[11px] text-slate-400 mt-0.5">{{ $log->reason }}</span>@endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>

            </div>
        </div>
    </div>
</x-admin-layout>
