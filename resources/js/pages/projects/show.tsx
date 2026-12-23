import { CopyLink } from '@/components/copy-link';
import { ProjectActions } from '@/components/project-actions';
import { Button, ButtonLink } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { dateTime, fileSize, plural, withoutProtocol } from '@/lib/utils';
import type { Version } from '@/types';
import { router } from '@inertiajs/react';
import { IconExternalLink, IconEye, IconFolderUp, IconPower } from '@tabler/icons-react';
import { useState } from 'react';

type Props = { project: { id: number; name: string; url: string; disabled: boolean; live_version_id: number }; versions: Version[] };

export default function ShowProject({ project, versions }: Props) {
    const [busy, setBusy] = useState(false);
    const [preview, setPreview] = useState(false);
    const live = versions.find((version) => version.id === project.live_version_id);
    const options = { onStart: () => setBusy(true), onFinish: () => setBusy(false) };

    return (
        <AppLayout
            title={project.name}
            actions={
                <>
                    <ButtonLink href={`/projects/${project.id}/replace`}>
                        <IconFolderUp size={18} /> Replace folder
                    </ButtonLink>
                    <ProjectActions project={project} />
                </>
            }
        >
            <div className="flex flex-wrap items-center gap-x-6 gap-y-4 rounded-xl bg-brand-soft p-5">
                <p className="min-w-0 flex-1 basis-72 text-lg font-semibold wrap-anywhere text-neutral-900">{withoutProtocol(project.url)}</p>
                <div className="flex flex-wrap gap-2">
                    <CopyLink url={project.url} variant="primary" />
                    <a
                        href={project.url}
                        target="_blank"
                        rel="noreferrer"
                        className="inline-flex h-10 items-center gap-2 rounded-md bg-white px-4 text-sm font-semibold shadow-input transition hover:bg-neutral-50"
                    >
                        <IconExternalLink size={18} /> Open
                    </a>
                </div>
            </div>

            <h2 className="mt-10 mb-3 text-lg font-semibold text-neutral-900">What the client sees</h2>
            <div className="overflow-hidden rounded-xl border border-neutral-300">
                <p className="border-b border-neutral-300 bg-neutral-100 px-4 py-2 text-sm wrap-anywhere text-neutral-700">{project.url}</p>
                {project.disabled ? (
                    <div className="flex flex-col items-center gap-3 px-6 py-16 text-center text-neutral-700">
                        <IconPower size={32} className="text-neutral-500" />
                        <p>This project is disabled. The client sees “This page is not available”.</p>
                    </div>
                ) : !preview ? (
                    <div className="flex flex-col items-center gap-3 px-6 py-16 text-center text-neutral-700">
                        <Button onClick={() => setPreview(true)}>
                            <IconEye size={18} /> Show client page
                        </Button>
                        {live && <p className="text-sm">Loads the whole page, {fileSize(live.size_bytes)}.</p>}
                    </div>
                ) : (
                    <iframe key={project.live_version_id} title={`Live page of ${project.name}`} src={`${project.url}/`} allow="fullscreen" className="block h-[60vh] min-h-80 w-full bg-white" />
                )}
            </div>

            <h2 className="mt-10 mb-1 text-lg font-semibold text-neutral-900">Versions</h2>
            <ul className="divide-y divide-neutral-200">
                {versions.map((version) => (
                    <li key={version.id} className="flex flex-wrap items-center justify-between gap-3 py-4">
                        <div className="min-w-0">
                            <p className="font-semibold text-neutral-900">Version {version.number}</p>
                            <p className="text-sm break-words text-neutral-600">
                                {dateTime(version.uploaded_at)}, {version.uploaded_by}, {plural(version.files_count, 'file')}, {fileSize(version.size_bytes)}
                            </p>
                        </div>
                        {version.id === project.live_version_id ? (
                            <span className={`rounded-md px-3 py-2 text-sm font-semibold ${project.disabled ? 'bg-neutral-100 text-neutral-700' : 'bg-green-50 text-green-900'}`}>
                                {project.disabled ? 'Current, offline' : 'Live now'}
                            </span>
                        ) : (
                            <Button disabled={busy} onClick={() => router.post(`/projects/${project.id}/versions/${version.id}/live`, {}, options)}>
                                {project.disabled ? 'Use this version' : 'Make this live'}
                            </Button>
                        )}
                    </li>
                ))}
            </ul>
        </AppLayout>
    );
}
