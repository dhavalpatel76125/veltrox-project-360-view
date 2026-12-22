import { fileSize, plural } from '@/lib/utils';
import type { AcceptedFile } from '@/lib/upload';
import { IconChevronRight, IconFile, IconFolder } from '@tabler/icons-react';
import { useState } from 'react';

type Props = {
    files: AcceptedFile[];
    main: string;
    leftOut: Set<number>;
    onChange: (leftOut: Set<number>) => void;
    disabled?: boolean;
    depth?: number;
};

type Entry = { name: string; folder: boolean; files: AcceptedFile[] };

/** Folders first, then files, by name. */
function entriesAt(files: AcceptedFile[], depth: number): Entry[] {
    const entries = new Map<string, Entry>();
    for (const file of files) {
        const parts = file.path.split('/');
        const folder = parts.length > depth + 1;
        const key = `${folder ? 0 : 1}/${parts[depth]}`;
        const entry = entries.get(key) ?? { name: parts[depth], folder, files: [] };
        entry.files.push(file);
        entries.set(key, entry);
    }
    return [...entries.values()].sort((a, b) => Number(b.folder) - Number(a.folder) || a.name.localeCompare(b.name, undefined, { numeric: true }));
}

/** Checkboxes to choose which files go online. The main page always stays ticked. */
export function FileTree({ depth = 0, ...props }: Props) {
    const entries = entriesAt(props.files, depth);
    return (
        <ul className={depth ? 'ml-4 border-l border-neutral-200 sm:pl-2' : undefined}>
            {entries.map((entry) => (
                <Row key={`${entry.folder}/${entry.name}`} {...props} entry={entry} depth={depth} only={entries.length === 1} />
            ))}
        </ul>
    );
}

function Row({ entry, only, depth, main, leftOut, onChange, disabled }: Omit<Props, 'files'> & { entry: Entry; only: boolean; depth: number }) {
    const [open, setOpen] = useState(only);
    const optional = entry.files.filter((file) => file.path !== main);
    const out = optional.filter((file) => leftOut.has(file.index)).length;
    const size = entry.files.reduce((sum, file) => sum + file.size, 0);

    const toggle = () => {
        const next = new Set(leftOut);
        optional.forEach((file) => (out ? next.delete(file.index) : next.add(file.index)));
        onChange(next);
    };

    return (
        <li>
            <div className="flex items-center gap-1">
                {entry.folder ? (
                    <button
                        type="button"
                        aria-expanded={open}
                        aria-label={`Files in ${entry.name}`}
                        onClick={() => setOpen(!open)}
                        className="flex h-10 w-8 shrink-0 items-center justify-center rounded-md hover:bg-neutral-100"
                    >
                        <IconChevronRight size={18} className={`transition-transform ${open ? 'rotate-90' : ''}`} />
                    </button>
                ) : (
                    <span className="w-8 shrink-0" />
                )}
                <label className="flex min-h-10 min-w-0 flex-1 items-center gap-2 py-1">
                    <input
                        type="checkbox"
                        className="h-4 w-4 shrink-0 accent-neutral-800"
                        disabled={disabled || !optional.length}
                        checked={!out}
                        ref={(box) => {
                            if (box) box.indeterminate = out > 0 && out < entry.files.length;
                        }}
                        onChange={toggle}
                    />
                    {entry.folder ? <IconFolder size={18} className="shrink-0 text-neutral-500" /> : <IconFile size={18} className="shrink-0 text-neutral-500" />}
                    <span className="flex min-w-0 flex-1 flex-wrap items-center gap-x-2">
                        <span className={`min-w-0 wrap-anywhere ${out === entry.files.length ? 'text-neutral-500 line-through' : 'text-neutral-900'}`}>{entry.name}</span>
                        {!entry.folder && !optional.length && <span className="rounded bg-green-50 px-2 py-0.5 text-sm font-medium text-green-900">Main page</span>}
                    </span>
                    <span className="shrink-0 text-right text-sm text-neutral-600">
                        {entry.folder && <span className="max-sm:block">{plural(entry.files.length, 'file')}<span className="max-sm:hidden">, </span></span>}
                        {fileSize(size)}
                    </span>
                </label>
            </div>
            {open && entry.folder && <FileTree files={entry.files} depth={depth + 1} main={main} leftOut={leftOut} onChange={onChange} disabled={disabled} />}
        </li>
    );
}
