<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\DailyLog;
use App\Models\Student;
use Illuminate\Http\Request;

/** Read-only list of the students deployed at the teacher's school. */
class TeacherStudentController extends Controller
{
    public function index(Request $request)
    {
        $teacher = $request->attributes->get('teacher');
        $search  = trim((string) $request->query('search'));

        // Programs that exist among the students deployed at this school (BEED, BSED, BPED...).
        $programs = $teacher->studentsQuery()
            ->whereNotNull('program')->where('program', '!=', '')
            ->distinct()->orderBy('program')
            ->pluck('program');

        // Ignore any program that is not in the list.
        $program = (string) $request->query('program');
        $program = $programs->contains($program) ? $program : '';

        $deployments = $teacher->activeDeployments()
            ->with('student')
            ->whereHas('student', function ($q) use ($search, $program) {
                $q->whereNull('archived_at');

                if ($program !== '') {
                    $q->where('program', $program);
                }

                if ($search !== '') {
                    $q->where(function ($s) use ($search) {
                        $s->where('first_name', 'like', "%{$search}%")
                          ->orWhere('last_name', 'like', "%{$search}%")
                          ->orWhere('student_number', 'like', "%{$search}%");
                    });
                }
            })
            ->orderBy(Student::select('last_name')->whereColumn('students.id', 'deployments.student_id'))
            ->orderBy(Student::select('first_name')->whereColumn('students.id', 'deployments.student_id'))
            ->paginate(20)
            ->withQueryString();

        $hours = $teacher->logsQuery()
            ->counted()
            ->whereIn('deployment_id', $deployments->pluck('id'))
            ->selectRaw('deployment_id, sum(hours_rendered) as h')
            ->groupBy('deployment_id')
            ->pluck('h', 'deployment_id');

        $last = $teacher->logsQuery()
            ->whereIn('student_id', $deployments->pluck('student_id'))
            ->whereIn('status', [DailyLog::STATUS_COMPLETED, DailyLog::STATUS_IN_PROGRESS])
            ->selectRaw('student_id, max(date) as d')
            ->groupBy('student_id')
            ->pluck('d', 'student_id');

        return view('teacher.students.index', [
            'teacher'     => $teacher,
            'deployments' => $deployments,
            'hours'       => $hours,
            'last'        => $last,
            'search'      => $search,
            'programs'    => $programs,
            'program'     => $program,
        ]);
    }

    /** Read-only profile of one student deployed at this teacher's school. */
    public function show(Request $request, int $student)
    {
        $teacher = $request->attributes->get('teacher');

        // Only students deployed at this school; any other id is "not found".
        $model = $teacher->studentsQuery()->whereKey($student)->firstOrFail();

        $data = \App\Support\StudentProfileData::for($model);

        // Keep deployment history to this teacher's own school.
        $model->setRelation(
            'deployments',
            $model->deployments->where('partner_school_id', $teacher->partner_school_id)->values()
        );

        return view('teacher.students.show', $data + ['role' => 'teacher']);
    }
}
