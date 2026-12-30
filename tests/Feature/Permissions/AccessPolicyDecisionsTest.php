<?php

declare(strict_types=1);

// Access decisions confirmed by the project owner on 2026-11-22:
// - Report Viewer may open the audit log.
// - Exam and Interview officers may download every applicant's documents.

use App\Models\Applicant;
use App\Models\ApplicantProfileDocument;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

function policyStaff(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

test('report viewer can open the audit log', function (): void {
    $this->actingAs(policyStaff('report_viewer'))
        ->get(route('admin.audit-logs.index'))
        ->assertOk();
});

test('exam and interview officers can download any applicant document', function (string $role): void {
    Storage::fake('local');
    $applicant = Applicant::factory()->create();
    $path = 'applicant-documents/'.$applicant->id.'/cv.pdf';
    Storage::disk('local')->put($path, 'fake pdf content');

    $document = ApplicantProfileDocument::create([
        'applicant_id' => $applicant->id,
        'document_type' => 'documents',
        'file_name' => 'cv.pdf',
        'original_name' => 'cv.pdf',
        'file_path' => $path,
        'file_type' => 'application/pdf',
        'file_size' => 16,
    ]);

    $this->actingAs(policyStaff($role))
        ->get(route('admin.profile-documents.download', $document))
        ->assertOk()
        ->assertDownload('cv.pdf');
})->with(['exam_officer', 'interview_officer']);
