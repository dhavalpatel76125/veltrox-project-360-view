import { CopyLink } from '@/components/copy-link';
import { DisabledBadge, ProjectActions } from '@/components/project-actions';
import { ButtonLink } from '@/components/ui/button';
import { HoverEffect } from '@/components/ui/card-hover-effect';
import { Input } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import AppLayout from '@/layouts/app-layout';
import { dateTime, plural, withoutProtocol } from '@/lib/utils';
import type { Version } from '@/types';
import { Link, router } from '@inertiajs/react';
import { IconFolderUp, IconPlus } from '@tabler/icons-react';
import { useEffect, useState } from 'react';

type Project = { id: number; name: string; url: string; disabled: boolean; version: Version | null };

type Props = { projects: Project[]; search: string; pages: { current: number; last: number; from: number; to: number; total: number } };

const address = (search: string, page = 1) => {
    const query = new URLSearchParams();
    if (search) query.set('search', search);
    if (page > 1) query.set('page', String(page));
    return query.size ? `/?${query}` : '/';
};

export default function Projects({ projects, search, pages }: Props) {
    const [text, setText] = useState(search);

    useEffect(() => {
        if (text.trim() === search) return;
        const timer = setTimeout(() => router.get(address(text.trim()), {}, { preserveState: true, preserveScroll: true, replace: true }), 300);
        return () => clearTimeout(timer);
    }, [text, search]);

    const add = (
        <ButtonLink href="/projects/new" variant="primary">
            <IconPlus size={18} /> Add project
        </ButtonLink>
    );

    if (!pages.total && !search) {
        return (
            <AppLayout title="Projects">
                <div className="rounded-xl border border-dashed border-neutral-300 px-6 py-16 text-center">
                    <IconFolderUp size={36} className="mx-auto mb-4 text-neutral-500" />
                    <p className="mb-6 text-lg text-neutral-700">Upload your first project folder to get its link.</p>
                    {add}
                </div>
            </AppLayout>
        );
    }

    return (
        <AppLayout title="Projects" actions={add}>
            <div className="mb-6 max-w-sm">
                <Input type="search" aria-label="Search projects" placeholder="Search projects" maxLength={100} value={text} onChange={(e) => setText(e.target.value)} />
            </div>
            {!projects.length && <p className="wrap-anywhere text-neutral-600">No project matches “{search}”.</p>}
            <HoverEffect items={projects} itemKey={(project) => project.id}>
                {(project) => (
                    <>
                        {project.disabled && <DisabledBadge />}
                        <h2 className="text-lg font-semibold break-words text-neutral-900">
                            <Link href={`/projects/${project.id}`} className="after:absolute after:inset-0 after:rounded-xl">
                                {project.name}
                            </Link>
                        </h2>
                        <p className="mt-1 wrap-anywhere text-neutral-600">{withoutProtocol(project.url)}</p>
                        {project.version && (
                            <p className="mt-4 mb-5 text-sm text-neutral-600">
                                Version {project.version.number}, {dateTime(project.version.uploaded_at)}
                                <br />
                                {project.version.uploaded_by}
                            </p>
                        )}
                        <div className="mt-auto flex flex-wrap gap-2">
                            <CopyLink url={project.url} />
                            <ButtonLink href={`/projects/${project.id}/replace`} className="relative z-10">
                                Replace folder
                            </ButtonLink>
                            <ProjectActions project={project} icons />
                        </div>
                    </>
                )}
            </HoverEffect>
            {pages.total > 0 && (
                <div className="mt-8 flex flex-wrap items-center justify-between gap-4">
                    <p className="text-sm text-neutral-600" aria-live="polite">
                        {pages.last > 1 ? `${pages.from} to ${pages.to} of ${plural(pages.total, 'project')}` : plural(pages.total, 'project')}
                    </p>
                    <Pagination current={pages.current} last={pages.last} href={(page) => address(search, page)} />
                </div>
            )}
        </AppLayout>
    );
}
