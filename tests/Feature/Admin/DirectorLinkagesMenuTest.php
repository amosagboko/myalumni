<?php

namespace Tests\Feature\Admin;

use App\Models\Alumni;
use App\Models\AlumniCategory;
use App\Models\ClearanceLog;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

class DirectorLinkagesMenuTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('administrator');
        Role::findOrCreate('director-linkages');
        Role::findOrCreate('alumni');
        Role::findOrCreate('student-affairs');
    }

    public function test_only_administrators_can_open_the_director_linkages_list(): void
    {
        $alumni = User::factory()->create();
        $alumni->assignRole('alumni');
        $director = User::factory()->create();
        $director->assignRole('director-linkages');

        $this->actingAs($alumni)->get(route('admin.director-linkages.index'))->assertForbidden();
        $this->actingAs($director)->get(route('admin.director-linkages.export.excel'))->assertForbidden();
        $this->actingAs($director)->get(route('admin.director-linkages.export.pdf'))->assertForbidden();

        $this->actingAs($this->administrator())
            ->get(route('admin.director-linkages.index'))
            ->assertOk()
            ->assertSee('Director Linkages')
            ->assertSee('Matric')
            ->assertSee('GSM')
            ->assertSee('Export to PDF')
            ->assertSee('Export to Excel')
            ->assertSee('/admin/director-linkages');
    }

    public function test_status_is_completed_only_after_a_student_affairs_onboarding_log(): void
    {
        [$flagged] = $this->portalAlumni('ADM-NYSC-FLAG', '08030001111');
        $flagged->update(['student_affairs_cleared' => true]);

        [$onboarded, $onboardedUser] = $this->portalAlumni('ADM-NYSC-DONE', '08030002222');
        $officer = User::factory()->create();
        $officer->assignRole('student-affairs');
        ClearanceLog::recordStudentAffairs($onboarded, $officer, true, 'NYSC onboarding');

        $this->actingAs($this->administrator())
            ->get(route('admin.director-linkages.index', ['search' => 'ADM-NYSC']))
            ->assertOk()
            ->assertSee('ADM-NYSC-DONE')
            ->assertSee('ADM-NYSC-FLAG')
            ->assertSee($onboardedUser->email)
            ->assertSee('08030002222')
            ->assertSee('Completed')
            ->assertSee('Pending');

        $this->actingAs($this->administrator())
            ->get(route('admin.director-linkages.index', [
                'status' => 'completed',
                'search' => 'ADM-NYSC',
            ]))
            ->assertOk()
            ->assertSee('ADM-NYSC-DONE')
            ->assertDontSee('ADM-NYSC-FLAG');
    }

    public function test_excel_and_pdf_export_the_full_filtered_list(): void
    {
        [$onboarded] = $this->portalAlumni('ADM-NYSC-XLS', '08030003333');
        $officer = User::factory()->create();
        $officer->assignRole('student-affairs');
        ClearanceLog::recordStudentAffairs($onboarded, $officer, true, 'NYSC onboarding');
        $this->portalAlumni('ADM-NYSC-OLD', '08030004444', 2025);

        $response = $this->actingAs($this->administrator())
            ->get(route('admin.director-linkages.export.excel', [
                'search' => 'ADM-NYSC',
                'page' => 2,
            ]));

        $response->assertOk();
        $this->assertInstanceOf(BinaryFileResponse::class, $response->baseResponse);
        $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
        $this->assertSame('Federal University of Lafia', $sheet->getCell('A1')->getValue());
        $this->assertSame('Matric', $sheet->getCell('A6')->getValue());
        $this->assertSame('GSM', $sheet->getCell('D6')->getValue());
        $this->assertSame('Status', $sheet->getCell('E6')->getValue());

        $body = collect($sheet->toArray(null, true, true, true))->skip(6);
        $this->assertTrue($body->contains(fn ($row) => ($row['A'] ?? null) === 'ADM-NYSC-XLS' && ($row['E'] ?? null) === 'Completed'));
        $this->assertFalse($body->contains(fn ($row) => ($row['A'] ?? null) === 'ADM-NYSC-OLD'));

        $pdf = $this->actingAs($this->administrator())
            ->get(route('admin.director-linkages.export.pdf', [
                'search' => 'ADM-NYSC-XLS',
                'page' => 2,
            ]));

        $pdf->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    private function administrator(): User
    {
        $user = User::factory()->create();
        $user->assignRole('administrator');

        return $user;
    }

    /**
     * @return array{0: Alumni, 1: User}
     */
    private function portalAlumni(string $matric, string $phone, int $year = 2037): array
    {
        $category = AlumniCategory::create([
            'slug' => 'adm-dl-'.uniqid(),
            'name' => 'Admin Director Category',
            'description' => 'Admin director linkages test',
            'is_active' => true,
        ]);
        $user = User::factory()->create(['name' => 'Graduate '.$matric]);
        $user->assignRole('alumni');
        $alumni = Alumni::create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'matric_number' => $matric,
            'programme' => 'B.Sc Director Test',
            'department' => 'DL Department',
            'faculty' => 'DL Faculty',
            'year_of_graduation' => $year,
            'date_of_birth' => '2000-01-01',
            'state' => 'Nasarawa',
            'lga' => 'Lafia',
            'year_of_entry' => 2021,
            'gender' => 'female',
            'phone_number' => $phone,
        ]);

        return [$alumni, $user];
    }
}
