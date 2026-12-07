import { Form, Head, router, useForm, usePage } from '@inertiajs/react';
import { Download, FileText, Trash2, Upload } from 'lucide-react';
import { useRef, useState } from 'react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { formatDateTime, formatFileSize } from '@/lib/format';
import { edit } from '@/routes/profile';
import type { Auth } from '@/types';

type ResumeAttachment = {
    name: string;
    sizeBytes: number | null;
    uploadedAt: string | null;
    downloadUrl: string;
};

type PageProps = {
    auth: Auth;
    status?: string | null;
    accountDetails: {
        email: string;
        idNumber?: string | null;
        name: string;
        affiliation?: string | null;
        organizationName?: string | null;
        position?: string | null;
        supportingInfo?: string | null;
    };
    canUploadResume?: boolean;
    resume?: ResumeAttachment | null;
    resumeConfig?: {
        maxKb: number;
        mimes: string[];
    };
};

export default function Profile() {
    const {
        auth,
        status,
        accountDetails,
        canUploadResume = false,
        resume = null,
        resumeConfig,
    } = usePage<PageProps>().props;
    const isOrganization = auth.user.user_type === 'organization';
    const fileInputRef = useRef<HTMLInputElement | null>(null);
    const [removingResume, setRemovingResume] = useState(false);
    const resumeForm = useForm<{ resume: File | null }>({
        resume: null,
    });

    const maxMb = Math.max(1, Math.round((resumeConfig?.maxKb ?? 5120) / 1024));
    const allowedMimes = resumeConfig?.mimes ?? ['pdf', 'doc', 'docx'];
    const acceptAttribute = [
        ...allowedMimes.map((extension) => `.${extension}`),
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ].join(',');

    const handleUploadResume = (event: React.FormEvent) => {
        event.preventDefault();
        if (!resumeForm.data.resume) {
            return;
        }

        resumeForm.post('/settings/profile/resume', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                resumeForm.reset('resume');
                if (fileInputRef.current) {
                    fileInputRef.current.value = '';
                }
            },
        });
    };

    const handleRemoveResume = () => {
        setRemovingResume(true);
        router.delete('/settings/profile/resume', {
            preserveScroll: true,
            onFinish: () => setRemovingResume(false),
        });
    };

    return (
        <>
            <Head title="Profile settings" />

            <h1 className="sr-only">Profile settings</h1>

            <div className="space-y-6 settings-profile-page">
                <Heading
                    variant="small"
                    title="Profile"
                    description="Update your name and account details"
                />

                {status && (
                    <div
                        role="status"
                        className="rounded-lg border border-success-border bg-success-bg px-4 py-3 text-sm text-success-fg"
                    >
                        {status}
                    </div>
                )}

                <Form
                    {...ProfileController.update.form()}
                    options={{
                        preserveScroll: true,
                    }}
                    className="settings-profile-form"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="name">Full name</Label>
                                <Input
                                    id="name"
                                    name="name"
                                    defaultValue={accountDetails.name}
                                    required
                                    autoComplete="name"
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="email">Email address</Label>
                                <Input
                                    id="email"
                                    type="email"
                                    name="email"
                                    defaultValue={accountDetails.email}
                                    autoComplete="username"
                                />
                                <InputError message={errors.email} />
                                {accountDetails.idNumber && (
                                    <p className="text-sm text-muted-foreground">
                                        ID number: {accountDetails.idNumber}
                                    </p>
                                )}
                            </div>

                            {isOrganization ? (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="organization_name">
                                            Organization name
                                        </Label>
                                        <Input
                                            id="organization_name"
                                            name="organization_name"
                                            defaultValue={
                                                accountDetails.organizationName ??
                                                ''
                                            }
                                            required
                                        />
                                        <InputError
                                            message={errors.organization_name}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="position">
                                            Your position
                                        </Label>
                                        <Input
                                            id="position"
                                            name="position"
                                            defaultValue={
                                                accountDetails.position ?? ''
                                            }
                                            required
                                        />
                                        <InputError message={errors.position} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="supporting_info">
                                            About the organization and why it
                                            posts tasks
                                        </Label>
                                        <Textarea
                                            id="supporting_info"
                                            name="supporting_info"
                                            defaultValue={
                                                accountDetails.supportingInfo ??
                                                ''
                                            }
                                            maxLength={1000}
                                            required
                                        />
                                        <InputError
                                            message={errors.supporting_info}
                                        />
                                    </div>
                                </>
                            ) : (
                                <div className="grid gap-2">
                                    <Label htmlFor="affiliation">
                                        {auth.user.user_type === 'student'
                                            ? 'College and program'
                                            : 'College or office'}
                                    </Label>
                                    <Input
                                        id="affiliation"
                                        name="affiliation"
                                        defaultValue={
                                            accountDetails.affiliation ?? ''
                                        }
                                        required
                                    />
                                    <InputError message={errors.affiliation} />
                                </div>
                            )}

                            <div className="flex items-center gap-4">
                                <Button
                                    disabled={processing}
                                    data-test="update-profile-button"
                                >
                                    Save
                                </Button>
                            </div>
                        </>
                    )}
                </Form>

                {canUploadResume && (
                    <section
                        className="space-y-4 border-t border-border pt-6"
                        aria-labelledby="resume-heading"
                    >
                        <div className="space-y-1">
                            <h2 id="resume-heading" className="text-base font-medium text-foreground">
                                CV / Resume (optional)
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Upload a PDF, DOC, or DOCX file (up to {maxMb} MB). When you apply to a task, the
                                employer will see it as a downloadable file on your application. Do not upload
                                student ID cards, government IDs, or face photos.
                            </p>
                        </div>

                        {resume && (
                            <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-muted/30 p-3.5 text-sm">
                                <div className="flex min-w-0 items-center gap-2.5">
                                    <FileText
                                        className="size-4 shrink-0 text-primary"
                                        aria-hidden="true"
                                    />
                                    <div className="min-w-0">
                                        <p className="truncate font-medium text-foreground">
                                            {resume.name}
                                        </p>
                                        <p className="text-xs text-muted-foreground tabular-nums">
                                            {formatFileSize(resume.sizeBytes)}
                                            {resume.uploadedAt
                                                ? ` · Uploaded ${formatDateTime(resume.uploadedAt)}`
                                                : ''}
                                        </p>
                                    </div>
                                </div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <Button size="sm" variant="outline" asChild>
                                        <a href={resume.downloadUrl}>
                                            <Download className="size-3.5" aria-hidden="true" />
                                            Download
                                        </a>
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        disabled={removingResume}
                                        onClick={handleRemoveResume}
                                    >
                                        <Trash2 className="size-3.5" aria-hidden="true" />
                                        {removingResume ? 'Removing...' : 'Remove'}
                                    </Button>
                                </div>
                            </div>
                        )}

                        <form onSubmit={handleUploadResume} className="space-y-3">
                            <div className="grid gap-2">
                                <Label htmlFor="resume_file">
                                    {resume ? 'Replace CV / Resume file' : 'Choose CV / Resume file'}
                                </Label>
                                <Input
                                    ref={fileInputRef}
                                    id="resume_file"
                                    name="resume"
                                    type="file"
                                    accept={acceptAttribute}
                                    onChange={(event) => {
                                        const selected = event.target.files?.[0] ?? null;
                                        resumeForm.setData('resume', selected);
                                    }}
                                />
                                <InputError message={resumeForm.errors.resume} />
                            </div>

                            <Button
                                type="submit"
                                variant="outline"
                                disabled={resumeForm.processing || !resumeForm.data.resume}
                            >
                                {resumeForm.processing ? (
                                    <Spinner />
                                ) : (
                                    <Upload className="size-4" aria-hidden="true" />
                                )}
                                {resume ? 'Replace CV / Resume' : 'Upload CV / Resume'}
                            </Button>
                        </form>
                    </section>
                )}
            </div>
        </>
    );
}

Profile.layout = {
    breadcrumbs: [
        {
            title: 'Profile settings',
            href: edit(),
        },
    ],
};
