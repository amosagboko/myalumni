<?php

namespace Tests\Feature\StudentAffairs;

use App\Livewire\StudentAffairs\NyscOnboarding;
use App\Models\Alumni;
use App\Models\AlumniCategory;
use App\Models\ClearanceLog;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

class NyscOnboardingListTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('student-affairs');
        Role::findOrCreate('administrator');
        Role::findOrCreate('alumni');
    }

    public function test_list_shows_only_sa_cleared_alumni_and_excel_follows_the_faculty_filter(): void
    {
        $officer = $this->officer();
        $alpha = $this->alumnus('Alpha Person', 'NYSC-ALPHA', 'Alpha Faculty', 'Alpha Dept', 'Alpha Programme', 2091, true);
        $beta = $this->alumnus('Beta Person', 'NYSC-BETA', 'Beta Faculty', 'Beta Dept', 'Beta Programme', 2092, true);
        $pending = $this->alumnus('Pending Person', 'NYSC-PENDING', 'Alpha Faculty', 'Alpha Dept', 'Alpha Programme', 2091, false);
        $unlogged = $this->alumnus('Unlogged Person', 'NYSC-UNLOGGED', 'Alpha Faculty', 'Alpha Dept', 'Alpha Programme', 2091, true);
        $otherOfficer = User::factory()->create();
        $otherOfficer->assignRole('administrator');
        $other = $this->alumnus('Other Person', 'NYSC-OTHER', 'Alpha Faculty', 'Alpha Dept', 'Alpha Programme', 2091, true);
        ClearanceLog::recordStudentAffairs($alpha, $officer, true, 'NYSC onboarding');
        ClearanceLog::recordStudentAffairs($beta, $officer, true, 'NYSC onboarding');
        ClearanceLog::query()->create([
            'alumni_id' => $other->id,
            'division' => 'student_affairs',
            'actor_user_id' => $otherOfficer->id,
            'actor_role' => 'administrator',
            'old_value' => false,
            'new_value' => true,
            'reason' => 'NYSC onboarding',
        ]);

        $this->actingAs($officer)
            ->get(route('student-affairs.nysc-onboarding', ['faculty' => 'Alpha Faculty']))
            ->assertOk()
            ->assertSee('NYSC Onboarding')
            ->assertSee('Download Excel')
            ->assertSee($alpha->matric_number)
            ->assertSee('Alpha Programme')
            ->assertDontSee($beta->matric_number)
            ->assertDontSee($pending->matric_number)
            ->assertDontSee($unlogged->matric_number)
            ->assertDontSee($other->matric_number)
            ->assertDontSee('Beta Dept');

        $response = Livewire::actingAs($officer)
            ->test(NyscOnboarding::class)
            ->set('faculty', 'Alpha Faculty')
            ->set('department', 'Alpha Dept')
            ->set('programme', 'Alpha Programme')
            ->set('year', '2091')
            ->assertSee($alpha->matric_number)
            ->assertDontSee($beta->matric_number)
            ->assertDontSee($pending->matric_number)
            ->assertDontSee($unlogged->matric_number)
            ->assertDontSee($other->matric_number)
            ->instance()
            ->exportExcel();

        $this->assertInstanceOf(BinaryFileResponse::class, $response);
        $this->assertStringContainsString('nysc-onboarding-', $response->headers->get('content-disposition'));

        $spreadsheet = IOFactory::load($response->getFile()->getPathname());
        $sheet = $spreadsheet->getActiveSheet();
        $values = $sheet->toArray(null, true, true, true);
        $body = collect($values)->reject(fn ($row, $index) => (int) $index < 6);

        $this->assertTrue($body->contains(fn ($row) => ($row['B'] ?? null) === $alpha->matric_number));
        $this->assertFalse($body->contains(fn ($row) => ($row['B'] ?? null) === $beta->matric_number));
        $this->assertFalse($body->contains(fn ($row) => ($row['B'] ?? null) === $pending->matric_number));
        $this->assertFalse($body->contains(fn ($row) => ($row['B'] ?? null) === $unlogged->matric_number));
        $this->assertFalse($body->contains(fn ($row) => ($row['B'] ?? null) === $other->matric_number));
        $this->assertStringContainsString('Faculty: Alpha Faculty', (string) $sheet->getCell('A3')->getValue());
        $this->assertSame('Name', $sheet->getCell('A5')->getValue());
        $this->assertSame('Programme', $sheet->getCell('E5')->getValue());
    }

    public function test_empty_filter_does_not_download_a_file(): void
    {
        $this->alumnus('Alpha Person', 'NYSC-EMPTY', 'Alpha Faculty', 'Alpha Dept', 'Alpha Programme', 2091, true);

        $component = Livewire::actingAs($this->officer())
            ->test(NyscOnboarding::class)
            ->set('faculty', 'Missing Faculty');

        $this->assertNull($component->instance()->exportExcel());
        $component->assertSet(
            'exportMessage',
            'No records match the current filters. Adjust your filters and try again.'
        );
    }

    public function test_only_an_administrator_can_remove_an_onboarding_recorded_by_someone_else(): void
    {
        $officer = $this->officer();
        $admin = User::factory()->create();
        $admin->assignRole('administrator');
        $alpha = $this->alumnus('Alpha Person', 'NYSC-REMOVE', 'Remove Faculty', 'Remove Dept', 'Remove Programme', 2093, true);
        ClearanceLog::recordStudentAffairs($alpha, $officer, true, 'NYSC onboarding');

        $this->actingAs($admin)
            ->get(route('admin.nysc-onboarding', ['faculty' => 'Remove Faculty']))
            ->assertOk()
            ->assertSee('NYSC Onboarding')
            ->assertSee('Remove')
            ->assertSee($alpha->matric_number);

        $this->actingAs($officer)
            ->get(route('student-affairs.nysc-onboarding', ['faculty' => 'Remove Faculty']))
            ->assertOk()
            ->assertDontSee('Remove this alumnus from NYSC onboarding?');

        $this->actingAs($officer)
            ->get(route('admin.nysc-onboarding'))
            ->assertForbidden();

        Livewire::actingAs($officer)
            ->test(NyscOnboarding::class)
            ->call('remove', $alpha->id)
            ->assertForbidden();

        $this->assertTrue((bool) $alpha->fresh()->student_affairs_cleared);

        Livewire::actingAs($admin)
            ->test(NyscOnboarding::class)
            ->set('faculty', 'Remove Faculty')
            ->call('remove', $alpha->id)
            ->assertSet('message', 'NYSC onboarding removed.')
            ->assertDontSee($alpha->matric_number);

        $this->assertFalse((bool) $alpha->fresh()->student_affairs_cleared);
        $this->assertDatabaseHas('clearance_logs', [
            'alumni_id' => $alpha->id,
            'actor_user_id' => $officer->id,
            'reason' => 'NYSC onboarding',
            'new_value' => true,
        ]);
        $this->assertDatabaseHas('clearance_logs', [
            'alumni_id' => $alpha->id,
            'actor_user_id' => $admin->id,
            'reason' => 'NYSC onboarding removed',
            'new_value' => false,
        ]);
    }

    public function test_a_user_without_the_student_affairs_role_cannot_record_onboarding(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('administrator');
        $alumni = $this->alumnus('Blocked Person', 'NYSC-BLOCKED', 'Blocked Faculty', 'Blocked Dept', 'Blocked Programme', 2094, false);

        $this->expectException(\RuntimeException::class);

        ClearanceLog::recordStudentAffairs($alumni, $admin, true, 'NYSC onboarding');
    }

    public function test_creating_a_student_affairs_account_does_not_clear_alumni(): void
    {
        $alumni = $this->alumnus('Quiet Person', 'NYSC-QUIET', 'Quiet Faculty', 'Quiet Dept', 'Quiet Programme', 2094, false);
        $logsBefore = ClearanceLog::query()->count();

        $user = User::factory()->create();
        $user->assignRole('student-affairs');

        $this->assertFalse((bool) $alumni->fresh()->student_affairs_cleared);
        $this->assertSame($logsBefore, ClearanceLog::query()->count());
        $this->assertDatabaseMissing('clearance_logs', ['actor_user_id' => $user->id]);
    }

    public function test_detach_command_removes_only_that_officers_onboarding_logs(): void
    {
        $officer = $this->officer();
        $other = $this->officer();
        $attached = $this->alumnus('Attached Person', 'NYSC-ATTACHED', 'Detach Faculty', 'Detach Dept', 'Detach Programme', 2094, false);
        $kept = $this->alumnus('Kept Person', 'NYSC-KEPT', 'Detach Faculty', 'Detach Dept', 'Kept Programme', 2094, false);
        $restored = $this->alumnus('Restored Person', 'NYSC-RESTORED', 'Detach Faculty', 'Detach Dept', 'Restored Programme', 2094, false);
        ClearanceLog::recordStudentAffairs($attached, $officer, true, 'NYSC onboarding');
        ClearanceLog::recordStudentAffairs($kept, $other, true, 'NYSC onboarding');
        ClearanceLog::recordStudentAffairs($restored, $other, true, 'NYSC onboarding');
        ClearanceLog::recordStudentAffairs($restored, $officer, true, 'NYSC onboarding');

        $this->artisan('clearance:detach-su-onboarding', ['email' => $officer->email])
            ->expectsOutputToContain('NYSC onboarding logs for '.$officer->email.': 2.')
            ->expectsOutputToContain('Nothing was deleted')
            ->assertSuccessful();

        $this->assertDatabaseHas('clearance_logs', [
            'alumni_id' => $attached->id,
            'actor_user_id' => $officer->id,
            'reason' => 'NYSC onboarding',
        ]);

        $this->artisan('clearance:detach-su-onboarding', [
            'email' => $officer->email,
            '--force' => true,
        ])->assertSuccessful();

        $this->assertDatabaseMissing('clearance_logs', [
            'alumni_id' => $attached->id,
            'actor_user_id' => $officer->id,
        ]);
        $this->assertFalse((bool) $attached->fresh()->student_affairs_cleared);
        $this->assertDatabaseHas('clearance_logs', [
            'alumni_id' => $kept->id,
            'actor_user_id' => $other->id,
            'reason' => 'NYSC onboarding',
            'new_value' => true,
        ]);
        $this->assertTrue((bool) $kept->fresh()->student_affairs_cleared);
        $this->assertDatabaseMissing('clearance_logs', [
            'alumni_id' => $restored->id,
            'actor_user_id' => $officer->id,
        ]);
        $this->assertDatabaseHas('clearance_logs', [
            'alumni_id' => $restored->id,
            'actor_user_id' => $other->id,
            'new_value' => true,
        ]);
        $this->assertTrue((bool) $restored->fresh()->student_affairs_cleared);
    }

    public function test_other_roles_cannot_open_nysc_onboarding(): void
    {
        $user = User::factory()->create();
        $user->assignRole('alumni');

        $this->actingAs($user)
            ->get(route('student-affairs.nysc-onboarding'))
            ->assertForbidden();
    }

    private function officer(): User
    {
        $user = User::factory()->create();
        $user->assignRole('student-affairs');

        return $user;
    }

    private function alumnus(
        string $name,
        string $matric,
        string $faculty,
        string $department,
        string $programme,
        int $year,
        bool $cleared
    ): Alumni {
        $category = AlumniCategory::firstOrCreate(
            ['slug' => 'undergraduate-full-time'],
            ['name' => 'Undergraduate Full Time', 'description' => 'Undergraduate full time alumni', 'is_active' => true]
        );

        return Alumni::create([
            'user_id' => User::factory()->create(['name' => $name])->id,
            'category_id' => $category->id,
            'matric_number' => $matric,
            'programme' => $programme,
            'department' => $department,
            'faculty' => $faculty,
            'year_of_graduation' => $year,
            'date_of_birth' => '2000-01-01',
            'state' => 'Nasarawa',
            'lga' => 'Lafia',
            'year_of_entry' => 2021,
            'gender' => 'male',
            'contact_address' => '12 Alumni Street, Lafia',
            'phone_number' => '08012345678',
            'qualification_type' => 'B.Sc',
            'student_affairs_cleared' => $cleared,
        ]);
    }
}
