<?php

namespace App\Livewire\StudentAffairs;

use App\Exports\NyscOnboardingExport;
use App\Models\Alumni;
use App\Models\ClearanceLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;

class NyscOnboarding extends Component
{
    use WithPagination;

    public string $year = '';

    public string $faculty = '';

    public string $department = '';

    public string $programme = '';

    public int $perPage = 20;

    public ?string $exportMessage = null;

    public ?string $message = null;

    public string $messageType = '';

    protected $paginationTheme = 'bootstrap';

    protected $queryString = [
        'year' => ['except' => ''],
        'faculty' => ['except' => ''],
        'department' => ['except' => ''],
        'programme' => ['except' => ''],
    ];

    public function updatingYear(): void
    {
        $this->resetPage();
    }

    public function updatingFaculty(): void
    {
        $this->department = '';
        $this->programme = '';
        $this->resetPage();
    }

    public function updatingDepartment(): void
    {
        $this->programme = '';
        $this->resetPage();
    }

    public function updatingProgramme(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->year = '';
        $this->faculty = '';
        $this->department = '';
        $this->programme = '';
        $this->exportMessage = null;
        $this->resetPage();
    }

    public function exportExcel()
    {
        $this->exportMessage = null;

        if (! $this->filteredQuery()->exists()) {
            $this->exportMessage = 'No records match the current filters. Adjust your filters and try again.';

            return null;
        }

        $generatedAt = now();
        $filename = 'nysc-onboarding-'.$generatedAt->format('Ymd-His').'.xlsx';

        return Excel::download(
            new NyscOnboardingExport(
                $this->filteredQuery(),
                $this->exportFilterCriteria(),
                $generatedAt
            ),
            $filename
        );
    }

    public function remove(int $alumniId): void
    {
        abort_unless(auth()->user()?->hasRole('administrator') === true, 403);

        $alumni = Alumni::query()
            ->where('student_affairs_cleared', true)
            ->find($alumniId);

        if (! $alumni) {
            $this->message = 'This alumnus is not on the NYSC onboarding list.';
            $this->messageType = 'error';

            return;
        }

        ClearanceLog::recordStudentAffairs($alumni, auth()->user(), false, 'NYSC onboarding removed');

        $this->message = 'NYSC onboarding removed.';
        $this->messageType = 'success';
    }

    public function render()
    {
        $isAdminPage = request()->routeIs('admin.nysc-onboarding');

        return view('livewire.student-affairs.nysc-onboarding', [
            'alumni' => $this->filteredQuery()->paginate($this->perPage)->withQueryString(),
            'years' => $this->optionValues('year_of_graduation'),
            'faculties' => $this->optionValues('faculty'),
            'departments' => $this->optionValues('department', faculty: true),
            'programmes' => $this->optionValues('programme', faculty: true, department: true),
            'canRemove' => $isAdminPage && auth()->user()?->hasRole('administrator') === true,
        ])->layout(
            $isAdminPage ? 'components.alumniadmin-dashboard' : 'layouts.student-affairs',
            ['title' => $isAdminPage ? 'NYSC Onboarding | FuLafia Alumni' : 'NYSC Onboarding']
        );
    }

    protected function filteredQuery(): Builder
    {
        return $this->onboardedQuery()
            ->with('user')
            ->when($this->year !== '', fn (Builder $query) => $query->where('year_of_graduation', $this->year))
            ->when($this->faculty !== '', fn (Builder $query) => $query->where('faculty', $this->faculty))
            ->when($this->department !== '', fn (Builder $query) => $query->where('department', $this->department))
            ->when($this->programme !== '', fn (Builder $query) => $query->where('programme', $this->programme))
            ->orderByDesc('year_of_graduation')
            ->orderBy('matric_number');
    }

    protected function onboardedQuery(): Builder
    {
        $latestLog = DB::table('clearance_logs')
            ->select('alumni_id', DB::raw('MAX(id) as latest_id'))
            ->where('division', 'student_affairs')
            ->groupBy('alumni_id');

        return Alumni::query()
            ->where('student_affairs_cleared', true)
            ->whereExists(function ($query) use ($latestLog) {
                $query->selectRaw('1')
                    ->from('clearance_logs as logs')
                    ->joinSub($latestLog, 'latest_logs', function ($join) {
                        $join->on('logs.id', '=', 'latest_logs.latest_id')
                            ->on('logs.alumni_id', '=', 'latest_logs.alumni_id');
                    })
                    ->join('model_has_roles', function ($join) {
                        $join->on('model_has_roles.model_id', '=', 'logs.actor_user_id')
                            ->where('model_has_roles.model_type', User::class);
                    })
                    ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                    ->whereColumn('logs.alumni_id', 'alumni.id')
                    ->where('logs.new_value', true)
                    ->where('roles.name', 'student-affairs');
            });
    }

    /**
     * @return \Illuminate\Support\Collection<int, mixed>
     */
    protected function optionValues(string $column, bool $faculty = false, bool $department = false)
    {
        return $this->onboardedQuery()
            ->when($faculty && $this->faculty !== '', fn (Builder $query) => $query->where('faculty', $this->faculty))
            ->when($department && $this->department !== '', fn (Builder $query) => $query->where('department', $this->department))
            ->whereNotNull($column)
            ->where($column, '!=', '')
            ->distinct()
            ->orderBy($column, $column === 'year_of_graduation' ? 'desc' : 'asc')
            ->pluck($column)
            ->filter()
            ->values();
    }

    /**
     * @return array<string, string>
     */
    protected function exportFilterCriteria(): array
    {
        return [
            'Year' => $this->year !== '' ? $this->year : 'All years',
            'Faculty' => $this->faculty !== '' ? $this->faculty : 'All faculties',
            'Department' => $this->department !== '' ? $this->department : 'All departments',
            'Programme' => $this->programme !== '' ? $this->programme : 'All programmes',
        ];
    }
}
