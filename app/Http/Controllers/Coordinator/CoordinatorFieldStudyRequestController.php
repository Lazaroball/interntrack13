<?php

namespace App\Http\Controllers\Coordinator;

use App\Http\Controllers\Controller;
use App\Models\FieldStudyRequest;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CoordinatorFieldStudyRequestController extends Controller
{
    /** Pending Field Study completion requests. Only the coordinator decides. */
    public function index()
    {
        $requests = FieldStudyRequest::with('student')
            ->where('status', 'pending')
            ->latest()
            ->get();

        return view('coordinator.field-study-requests.index', compact('requests'));
    }

    /**
     * Completion goes through Student::markFieldStudyCompleted(), which enforces
     * the grade gate. If the gate fails, nothing is saved.
     */
    public function approve(Request $request, FieldStudyRequest $fieldStudyRequest)
    {
        abort_unless(
            $fieldStudyRequest->status === 'pending',
            422,
            'This Field Study request is no longer pending.'
        );

        try {
            DB::transaction(function () use ($fieldStudyRequest) {
                $fieldStudyRequest->update([
                    'coordinator_approval' => true,
                    'status'               => 'approved',
                ]);

                $fieldStudyRequest->student->markFieldStudyCompleted();
            });
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Field Study completion approved.');
    }

    public function reject(Request $request, FieldStudyRequest $fieldStudyRequest)
    {
        abort_unless(
            $fieldStudyRequest->status === 'pending',
            422,
            'This Field Study request is no longer pending.'
        );

        $fieldStudyRequest->update([
            'coordinator_approval' => false,
            'status'               => 'rejected',
        ]);

        return back()->with('success', 'Field Study completion request rejected.');
    }
}