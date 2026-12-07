<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\TermSetting;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TermController extends Controller
{
    public function edit()
    {
        return view('admin.term.edit', [
            'setting'  => TermSetting::row(),
            'semester' => TermSetting::semester(),
            'stage'    => TermSetting::stage(),
            'options'  => [TermSetting::FIRST, TermSetting::SECOND],
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'semester' => ['required', Rule::in([TermSetting::FIRST, TermSetting::SECOND])],
        ]);

        $old = TermSetting::isSet() ? TermSetting::semester() : 'not set';

        TermSetting::change($data['semester'], auth()->id());

        ActivityLog::record(
            'update',
            'Current Semester',
            "Current semester changed from {$old} to {$data['semester']} (student list imports now go to "
                . TermSetting::stage() . ').'
        );

        return redirect()->route('admin.term.edit')
            ->with('success', "Current semester is now {$data['semester']}. Student list imports go to " . TermSetting::stage() . '.');
    }
}
