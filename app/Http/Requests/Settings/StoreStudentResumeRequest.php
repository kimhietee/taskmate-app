<?php

namespace App\Http\Requests\Settings;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreStudentResumeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->isStudent() && ! $user->isAdmin();
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        $maxKb = max(1, (int) config('taskmate.resume.max_kb', 5120));
        $mimes = implode(',', config('taskmate.resume.mimes', ['pdf', 'doc', 'docx']));

        return [
            'resume' => ['required', 'file', 'max:'.$maxKb, 'extensions:'.$mimes],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $uploadedKeys = array_keys($this->allFiles());
                if (array_diff($uploadedKeys, ['resume']) !== []) {
                    $validator->errors()->add('resume', 'Only the CV/resume file field is accepted.');

                    return;
                }

                $file = $this->file('resume');
                if (! $file?->isValid()) {
                    return;
                }

                $extension = strtolower($file->getClientOriginalExtension());
                $configuredExtensions = array_map(
                    static fn (string $ext): string => strtolower($ext),
                    config('taskmate.resume.mimes', ['pdf', 'doc', 'docx']),
                );
                if (! in_array($extension, $configuredExtensions, true)) {
                    $validator->errors()->add('resume', 'The uploaded CV/resume must be a PDF, DOC, or DOCX file.');

                    return;
                }

                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $detectedMime = ($finfo !== false ? finfo_file($finfo, $file->getRealPath()) : false) ?: 'application/octet-stream';
                if ($finfo !== false) {
                    finfo_close($finfo);
                }

                $allowedMimesByExtension = [
                    'pdf' => ['application/pdf'],
                    'doc' => ['application/msword', 'application/vnd.ms-office', 'application/CDFV2', 'application/x-ole-storage'],
                    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
                ];

                if (! in_array($detectedMime, $allowedMimesByExtension[$extension] ?? [], true)) {
                    $validator->errors()->add('resume', 'The uploaded file content must match a valid PDF, DOC, or DOCX document.');
                }
            },
        ];
    }
}
