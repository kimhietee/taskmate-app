<?php

namespace App\Http\Controllers;

use App\Http\Requests\Settings\StoreStudentResumeRequest;
use App\Models\Application;
use App\Models\Task;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class StudentResumeController extends Controller
{
    public function store(StoreStudentResumeRequest $request): RedirectResponse
    {
        $user = $request->user();
        $file = $request->file('resume');
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'pdf');
        $directory = "student-{$user->id}";
        $filename = (string) Str::uuid().'.'.$extension;
        $storedPath = Storage::disk('resumes')->putFileAs($directory, $file, $filename);

        if ($storedPath === false) {
            abort(500, 'Unable to store the uploaded CV/resume file.');
        }

        $cleanName = preg_replace('/[\x00-\x1F\x7F]+/', ' ', basename($file->getClientOriginalName())) ?: 'cv-resume.'.$extension;
        $cleanName = mb_substr(trim($cleanName), 0, 200) ?: 'cv-resume.'.$extension;
        $previousPath = $user->resume_path;

        try {
            $user->resume_path = $storedPath;
            $user->resume_original_name = $cleanName;
            $user->resume_mime = $file->getMimeType() ?: 'application/octet-stream';
            $user->resume_size_bytes = $file->getSize() ?: 0;
            $user->resume_uploaded_at = now();
            $user->save();
        } catch (Throwable $exception) {
            Storage::disk('resumes')->delete($storedPath);

            throw $exception;
        }

        if ($previousPath && $previousPath !== $storedPath) {
            Storage::disk('resumes')->delete($previousPath);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Your CV/resume was uploaded.']);

        return to_route('profile.edit')->with('status', 'Your CV/resume was uploaded.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $user->isStudent() && ! $user->isAdmin(), 403);

        $previousPath = $user->resume_path;

        $user->resume_path = null;
        $user->resume_original_name = null;
        $user->resume_mime = null;
        $user->resume_size_bytes = null;
        $user->resume_uploaded_at = null;
        $user->save();

        if ($previousPath) {
            Storage::disk('resumes')->delete($previousPath);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Your CV/resume was removed.']);

        return to_route('profile.edit')->with('status', 'Your CV/resume was removed.');
    }

    public function downloadOwn(Request $request): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $user->isStudent() && ! $user->isAdmin(), 403);
        abort_unless($user->hasResume() && Storage::disk('resumes')->exists($user->resume_path), 404);

        return $this->downloadResponse($user->resume_path, (string) $user->resume_original_name);
    }

    public function downloadForApplication(Request $request, Task $task, Application $application): StreamedResponse
    {
        abort_unless($task->poster_id === $request->user()->id, 403);
        abort_unless($application->task_id === $task->id, 404);

        $applicant = $application->applicant()->firstOrFail();
        abort_unless($applicant->hasResume() && Storage::disk('resumes')->exists($applicant->resume_path), 404);

        return $this->downloadResponse($applicant->resume_path, (string) $applicant->resume_original_name);
    }

    private function downloadResponse(string $storedPath, string $originalName): StreamedResponse
    {
        $safeName = preg_replace('/[^A-Za-z0-9._ -]/', '_', basename($originalName)) ?: 'student-resume';

        return Storage::disk('resumes')->download($storedPath, $safeName, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => 'sandbox',
        ]);
    }
}
