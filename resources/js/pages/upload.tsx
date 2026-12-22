import { FileTree } from '@/components/file-tree';
import { Button, ButtonLink } from '@/components/ui/button';
import { Field } from '@/components/ui/field';
import { FolderUpload } from '@/components/ui/file-upload';
import AppLayout from '@/layouts/app-layout';
import { api, describe, toFolderFiles, uploadFolder, withoutHidden, type FolderFile, type Inspection } from '@/lib/upload';
import { fileSize, plural, withoutProtocol } from '@/lib/utils';
import { Link, router } from '@inertiajs/react';
import { IconAlertTriangle, IconCircleCheck } from '@tabler/icons-react';
import { motion } from 'motion/react';
import { useEffect, useState, type ReactNode } from 'react';

type Props = { project: { id: number; name: string; url: string; disabled: boolean } | null };
type NameCheck = { url: string | null; error: string | null; existing_id: number | null };

export default function Upload({ project }: Props) {
    const [files, setFiles] = useState<FolderFile[]>([]);
    const [hiddenCount, setHiddenCount] = useState(0);
    const [check, setCheck] = useState<Inspection | null>(null);
    const [main, setMain] = useState('');
    const [leftOut, setLeftOut] = useState<Set<number>>(new Set());
    const [name, setName] = useState('');
    const [nameCheck, setNameCheck] = useState<NameCheck | null>(null);
    const [checking, setChecking] = useState(false);
    const [error, setError] = useState('');
    const [progress, setProgress] = useState<{ sent: number; total: number } | null>(null);

    const chooseFolder = async (picked: File[]) => {
        const all = toFolderFiles(picked);
        const visible = withoutHidden(all);
        setError('');
        setCheck(null);
        setChecking(true);
        try {
            const result = await api<Inspection>('POST', '/uploads/inspect', { files: describe(visible), project_id: project?.id });
            setFiles(visible);
            setHiddenCount(all.length - visible.length);
            setCheck(result);
            setMain(result.main);
            setLeftOut(new Set(result.left_out));
            if (!name) setName(result.folder.replace(/[-_]+/g, ' ').trim());
        } catch (e) {
            setError((e as Error).message);
        } finally {
            setChecking(false);
        }
    };

    useEffect(() => {
        if (project || !check) return;
        setNameCheck(null);
        let current = true;
        const timer = setTimeout(() => {
            api<NameCheck>('GET', `/uploads/check-name?name=${encodeURIComponent(name)}`)
                .then((result) => current && setNameCheck(result))
                .catch((e: Error) => current && setError(e.message));
        }, 350);
        return () => {
            current = false;
            clearTimeout(timer);
        };
    }, [name, check, project]);

    const uploading = progress !== null;
    useEffect(() => {
        if (!uploading) return;
        const warn = (e: BeforeUnloadEvent) => e.preventDefault();
        window.addEventListener('beforeunload', warn);
        return () => window.removeEventListener('beforeunload', warn);
    }, [uploading]);

    const accepted = check?.accepted ?? [];
    const chosen = accepted.filter((file) => !leftOut.has(file.index));
    const chosenSize = chosen.reduce((sum, file) => sum + file.size, 0);
    const mainChoices = check?.needs_choice ? check.candidates.filter((path) => chosen.some((file) => file.path === path)) : [];

    const upload = async () => {
        setError('');
        setProgress({ sent: 0, total: chosenSize });
        try {
            const target = project ? { project_id: project.id } : { name };
            router.visit(await uploadFolder(files, { ...target, main, leave_out: [...leftOut] }, (sent, total) => setProgress({ sent, total })));
        } catch (e) {
            setError((e as Error).message);
            setProgress(null);
        }
    };

    const percent = progress ? Math.min(100, Math.round((progress.sent / Math.max(1, progress.total)) * 100)) : 0;
    const mainName = main.split('/').pop();
    const skipped = (check?.skipped_count ?? 0) + hiddenCount;

    return (
        <AppLayout
            title={project ? `Replace folder: ${project.name}` : 'Add project'}
            actions={!uploading && <ButtonLink href={project ? `/projects/${project.id}` : '/'}>Cancel</ButtonLink>}
        >
            <div className="max-w-2xl space-y-6">
                {project && <p className="wrap-anywhere text-neutral-700">The link stays the same: {withoutProtocol(project.url)}</p>}
                {project?.disabled && <Note>This project is disabled. The new version stays offline until you enable it.</Note>}

                {!uploading && !check && <FolderUpload onFolder={chooseFolder} busy={checking} />}

                {check && (
                    <section aria-label="Folder check" className="space-y-2">
                        <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-neutral-200 p-4">
                            <p className="min-w-0">
                                <span className="block font-semibold break-words text-neutral-900">{check.folder}</span>
                                <span className="text-sm text-neutral-600">
                                    {leftOut.size > 0 && `${chosen.length} of `}
                                    {plural(accepted.length, 'file')}, {fileSize(chosenSize)}
                                </span>
                            </p>
                            {!uploading && <Button onClick={() => setCheck(null)}>Choose another folder</Button>}
                        </div>

                        {mainChoices.length > 1 && (
                            <fieldset disabled={uploading} className="rounded-lg bg-brand-soft p-4 text-brand-ink">
                                <legend className="float-left mb-1 w-full font-semibold">Which file is the main page?</legend>
                                {mainChoices.map((path) => (
                                    <label key={path} className="clear-both flex items-center gap-2 py-1.5 break-all">
                                        <input type="radio" name="main" className="h-4 w-4 shrink-0 accent-neutral-800" checked={main === path} onChange={() => setMain(path)} />
                                        {path}
                                    </label>
                                ))}
                            </fieldset>
                        )}

                        <Note good>{mainName === 'index.html' ? 'index.html found' : `${mainName} will be renamed to index.html`}</Note>

                        {accepted.length > 1 && (
                            <fieldset className="rounded-lg border border-neutral-200 p-4">
                                <legend className="float-left w-full font-semibold text-neutral-900">What goes online</legend>
                                <p className="clear-both mb-2 text-sm text-neutral-600">
                                    {check.left_out.length > 0 ? 'Files you left out last time are already unticked.' : 'Untick anything the client page does not need.'}
                                </p>
                                <div className="-ml-2 max-h-96 overflow-y-auto pr-3">
                                    <FileTree files={accepted} main={main} leftOut={leftOut} onChange={setLeftOut} disabled={uploading} />
                                </div>
                            </fieldset>
                        )}

                        {skipped > 0 && (
                            <Note>
                                <details>
                                    <summary className="cursor-pointer">{plural(skipped, 'file')} will not go online</summary>
                                    <ul className="mt-2 list-disc pl-5 text-sm break-all">
                                        {check.skipped.map((path) => (
                                            <li key={path}>{path}</li>
                                        ))}
                                        {check.skipped_count > check.skipped.length && <li>{plural(check.skipped_count - check.skipped.length, 'more file')}</li>}
                                        {hiddenCount > 0 && <li>{plural(hiddenCount, 'hidden file')}</li>}
                                    </ul>
                                </details>
                            </Note>
                        )}
                    </section>
                )}

                {check && !project && (
                    <div className="space-y-2">
                        <Field label="Project name" maxLength={80} disabled={uploading} value={name} onValue={setName} error={nameCheck?.error ?? undefined} />
                        {nameCheck?.existing_id ? (
                            <Link href={`/projects/${nameCheck.existing_id}/replace`} className="text-sm font-semibold underline underline-offset-4">
                                Replace that project instead
                            </Link>
                        ) : (
                            !nameCheck?.error && (
                                <p className="min-h-6 wrap-anywhere text-neutral-700" aria-live="polite">
                                    {nameCheck?.url && (
                                        <>
                                            Link: <strong className="font-semibold text-neutral-900">{withoutProtocol(nameCheck.url)}</strong>
                                        </>
                                    )}
                                </p>
                            )
                        )}
                    </div>
                )}

                {error && (
                    <p role="alert" className="rounded-lg bg-red-50 px-4 py-3 text-red-800">
                        {error}
                    </p>
                )}

                {check && !uploading && (
                    <Button variant="primary" className="h-11 px-6 text-base" disabled={!project && (!nameCheck || !!nameCheck.error)} onClick={upload}>
                        {!project ? 'Upload and create link' : project.disabled ? 'Upload new version' : 'Replace live version'}
                    </Button>
                )}

                {progress && (
                    <div>
                        <p className="mb-2 flex justify-between gap-4 text-neutral-700">
                            <span role="status">{percent === 100 ? 'Putting it online…' : 'Uploading. Keep this page open.'}</span>
                            <span className="tabular-nums">
                                {fileSize(progress.sent)} of {fileSize(progress.total)}
                            </span>
                        </p>
                        <div role="progressbar" aria-label="Upload" aria-valuenow={percent} aria-valuemin={0} aria-valuemax={100} className="h-2.5 overflow-hidden rounded-full bg-neutral-200">
                            <motion.div className="h-full rounded-full bg-brand" initial={{ width: 0 }} animate={{ width: `${percent}%` }} />
                        </div>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}

const Note = ({ good, children }: { good?: boolean; children: ReactNode }) => (
    <div className={`flex gap-2 rounded-lg px-4 py-3 break-words ${good ? 'bg-green-50 text-green-900' : 'bg-neutral-100 text-neutral-700'}`}>
        {good ? <IconCircleCheck size={20} className="mt-0.5 shrink-0" /> : <IconAlertTriangle size={20} className="mt-0.5 shrink-0" />}
        <div className="min-w-0">{children}</div>
    </div>
);
