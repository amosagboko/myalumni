<?php

namespace App\Console\Commands;

use App\Models\Alumni;
use App\Models\ClearanceLog;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DetachSuOnboarding extends Command
{
    protected $signature = 'clearance:detach-su-onboarding {email} {--force : Delete this account\'s NYSC onboarding logs}';

    protected $description = 'Remove NYSC onboarding logs attributed to one Student Affairs account';

    public function handle(): int
    {
        $user = User::query()->where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error('No user was found for that email.');

            return self::FAILURE;
        }

        if (! $user->hasRole('student-affairs')) {
            $this->error('That account does not have the Student Affairs role.');

            return self::FAILURE;
        }

        $rows = $this->onboardingLogs($user);

        if ($rows->isEmpty()) {
            $this->info('No NYSC onboarding logs for '.$user->email.'.');

            return self::SUCCESS;
        }

        $this->info('NYSC onboarding logs for '.$user->email.': '.$rows->count().'.');
        $this->line('Account created: '.$user->created_at);
        $this->line('First log: '.$rows->min('created_at'));
        $this->line('Last log: '.$rows->max('created_at'));

        if (! $this->option('force')) {
            $this->comment('Nothing was deleted. Re-run with --force to detach these onboardings.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($rows) {
            $alumniIds = $rows->pluck('alumni_id')->unique()->values();
            ClearanceLog::query()->whereIn('id', $rows->pluck('id'))->delete();

            foreach ($alumniIds as $alumniId) {
                $latest = ClearanceLog::query()
                    ->where('alumni_id', $alumniId)
                    ->where('division', 'student_affairs')
                    ->orderByDesc('id')
                    ->first();

                Alumni::query()->whereKey($alumniId)->update([
                    'student_affairs_cleared' => (bool) ($latest?->new_value ?? false),
                ]);
            }
        });

        $this->info('Detached '.$rows->count().' NYSC onboarding log(s). Other officers were not changed.');

        return self::SUCCESS;
    }

    /**
     * @return Collection<int, ClearanceLog>
     */
    private function onboardingLogs(User $user): Collection
    {
        return ClearanceLog::query()
            ->where('actor_user_id', $user->id)
            ->where('division', 'student_affairs')
            ->where('new_value', true)
            ->where('reason', 'NYSC onboarding')
            ->orderBy('id')
            ->get(['id', 'alumni_id', 'created_at']);
    }
}
