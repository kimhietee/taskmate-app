<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use ZipArchive;

class StudentResumeTest extends TestCase
{
    use RefreshDatabase;

    private function fakeDocxUpload(string $filename = 'juan-resume.docx'): UploadedFile
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'taskmate_docx_');
        $zip = new ZipArchive;
        $zip->open($tempPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
        $zip->addFromString('word/document.xml', '<w:document/>');
        $zip->close();
        $contents = (string) file_get_contents($tempPath);
        @unlink($tempPath);

        return UploadedFile::fake()->createWithContent($filename, $contents);
    }

    public function test_student_can_upload_download_replace_and_remove_cv_resume_on_profile(): void
    {
        Storage::fake('resumes');

        $student = User::factory()->verified()->create();

        $this->actingAs($student)->get(route('profile.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canUploadResume', true)
                ->where('resume', null));

        $pdf = UploadedFile::fake()->createWithContent('juan-cv.pdf', "%PDF-1.4\nSynthetic student CV\n%%EOF");

        $this->actingAs($student)
            ->post(route('profile.resume.store'), ['resume' => $pdf])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasNoErrors();

        $student->refresh();
        $firstPath = $student->resume_path;
        $this->assertNotNull($firstPath);
        $this->assertSame('juan-cv.pdf', $student->resume_original_name);
        $this->assertGreaterThan(0, $student->resume_size_bytes);
        Storage::disk('resumes')->assertExists($firstPath);

        $this->actingAs($student)->get(route('profile.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('resume.name', 'juan-cv.pdf')
                ->where('resume.downloadUrl', route('profile.resume.download', [], false))
                ->missing('resume.path'));

        $download = $this->actingAs($student)->get(route('profile.resume.download'));
        $download->assertOk()
            ->assertHeader('Content-Type', 'application/octet-stream')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy', 'sandbox');
        $this->assertStringContainsString('juan-cv.pdf', (string) $download->headers->get('Content-Disposition'));

        // Replacing removes the previous stored file cleanly.
        $docx = $this->fakeDocxUpload('juan-resume.docx');

        $this->actingAs($student)
            ->post(route('profile.resume.store'), ['resume' => $docx])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasNoErrors();

        $student->refresh();
        $secondPath = $student->resume_path;
        $this->assertNotNull($secondPath);
        $this->assertNotSame($firstPath, $secondPath);
        $this->assertSame('juan-resume.docx', $student->resume_original_name);
        Storage::disk('resumes')->assertMissing($firstPath);
        Storage::disk('resumes')->assertExists($secondPath);

        // Removing clears user columns and deletes the file.
        $this->actingAs($student)
            ->delete(route('profile.resume.destroy'))
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasNoErrors();

        $student->refresh();
        $this->assertNull($student->resume_path);
        $this->assertNull($student->resume_original_name);
        $this->assertNull($student->resume_size_bytes);
        $this->assertNull($student->resume_uploaded_at);
        Storage::disk('resumes')->assertMissing($secondPath);
    }

    public function test_non_students_and_admins_cannot_upload_download_or_delete_resumes(): void
    {
        Storage::fake('resumes');

        $faculty = User::factory()->verified()->facultyStaff()->create();
        $organization = User::factory()->verified()->organization()->create();
        $admin = User::factory()->verified()->create();
        $admin->is_admin = true;
        $admin->save();

        foreach ([$faculty, $organization, $admin] as $actor) {
            $pdf = UploadedFile::fake()->createWithContent('not-student.pdf', "%PDF-1.4\nSynthetic\n%%EOF");

            $this->actingAs($actor)->get(route('profile.edit'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->where('canUploadResume', false));

            $this->actingAs($actor)->post(route('profile.resume.store'), ['resume' => $pdf])->assertForbidden();
            $this->actingAs($actor)->get(route('profile.resume.download'))->assertForbidden();
            $this->actingAs($actor)->delete(route('profile.resume.destroy'))->assertForbidden();
        }
    }

    public function test_resume_upload_validates_type_content_size_and_keeps_profile_patch_file_rejection(): void
    {
        Storage::fake('resumes');
        config(['taskmate.resume.max_kb' => 20]);

        $student = User::factory()->verified()->create(['affiliation' => 'College of Engineering']);

        $spoofedPdf = UploadedFile::fake()->createWithContent('spoofed.pdf', 'plain text disguised as pdf');
        $this->actingAs($student)
            ->from(route('profile.edit'))
            ->post(route('profile.resume.store'), ['resume' => $spoofedPdf])
            ->assertSessionHasErrors('resume');

        $image = UploadedFile::fake()->create('selfie.jpg', 2, 'image/jpeg');
        $this->actingAs($student)
            ->from(route('profile.edit'))
            ->post(route('profile.resume.store'), ['resume' => $image])
            ->assertSessionHasErrors('resume');

        $oversized = UploadedFile::fake()->createWithContent('large.pdf', "%PDF-1.4\n".str_repeat('x', 25 * 1024));
        $this->actingAs($student)
            ->from(route('profile.edit'))
            ->post(route('profile.resume.store'), ['resume' => $oversized])
            ->assertSessionHasErrors('resume');

        // Existing PATCH /settings/profile must still reject file uploads.
        $this->actingAs($student)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), [
                'name' => $student->name,
                'affiliation' => $student->affiliation,
                'profile_photo' => UploadedFile::fake()->create('photo.jpg', 2, 'image/jpeg'),
            ])->assertSessionHasErrors('profile');
    }

    public function test_employer_sees_and_downloads_applicant_cv_on_task_detail_only(): void
    {
        Storage::fake('resumes');

        $poster = User::factory()->verified()->facultyStaff()->create();
        $otherPoster = User::factory()->verified()->facultyStaff()->create();
        $student = User::factory()->verified()->create();
        $otherStudent = User::factory()->verified()->create();
        $admin = User::factory()->verified()->create();
        $admin->is_admin = true;
        $admin->save();

        $cv = UploadedFile::fake()->createWithContent('applicant-cv.pdf', "%PDF-1.4\nApplicant CV content\n%%EOF");
        $this->actingAs($student)->post(route('profile.resume.store'), ['resume' => $cv])->assertRedirect();

        $task = Task::factory()->approved()->for($poster, 'poster')->create([
            'work_mode' => 'remote',
            'workplace_name' => null,
            'workplace_address' => null,
            'workplace_setting' => null,
        ]);
        $otherTask = Task::factory()->approved()->for($poster, 'poster')->create([
            'work_mode' => 'remote',
            'workplace_name' => null,
            'workplace_address' => null,
            'workplace_setting' => null,
        ]);
        $application = Application::factory()->for($task)->for($student, 'applicant')->create();
        $expectedDownloadUrl = route('tasks.applications.resume', [$task, $application], false);

        $this->actingAs($poster)->get(route('tasks.show', $task))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tasks/show')
                ->where('applicants.0.resume.name', 'applicant-cv.pdf')
                ->where('applicants.0.resume.downloadUrl', $expectedDownloadUrl)
                ->missing('applicants.0.applicant.resume_path')
                ->missing('applicants.0.applicant.resume_original_name'));

        $download = $this->actingAs($poster)->get($expectedDownloadUrl);
        $download->assertOk()
            ->assertHeader('Content-Type', 'application/octet-stream')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy', 'sandbox');
        $this->assertStringContainsString('applicant-cv.pdf', (string) $download->headers->get('Content-Disposition'));

        // Unrelated poster, other students, and admins cannot download the applicant's CV via this endpoint.
        $this->actingAs($otherPoster)->get($expectedDownloadUrl)->assertForbidden();
        $this->actingAs($otherStudent)->get($expectedDownloadUrl)->assertForbidden();
        $this->actingAs($admin)->get($expectedDownloadUrl)->assertForbidden();
        $this->actingAs($poster)->get(route('tasks.applications.resume', [$otherTask, $application]))->assertNotFound();

        // Public profile and shared auth props do not expose resume metadata or file path.
        $this->actingAs($otherPoster)->get(route('users.show', $student))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->missing('profile.resume')
                ->missing('profile.resume_path')
                ->missing('auth.user.resume_path')
                ->missing('auth.user.resume_original_name'));
    }
}
