export type FolderFile = { path: string; file: File };

/** index is the place in the list of chosen files. */
export type AcceptedFile = { index: number; path: string; size: number };

export type Inspection = {
    folder: string;
    accepted: AcceptedFile[];
    /** Unticked last time, as places in the list of chosen files. */
    left_out: number[];
    skipped: string[];
    skipped_count: number;
    candidates: string[];
    main: string;
    needs_choice: boolean;
};

export class ApiError extends Error {
    constructor(
        message: string,
        public status: number,
    ) {
        super(message);
    }
}

export async function api<T>(method: string, url: string, body?: object | Blob, headers: Record<string, string> = {}): Promise<T> {
    const token = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/)?.[1] ?? '';
    const isBlob = body instanceof Blob;
    const response = await fetch(url, {
        method,
        headers: {
            Accept: 'application/json',
            'Content-Type': isBlob ? 'application/octet-stream' : 'application/json',
            'X-XSRF-TOKEN': decodeURIComponent(token),
            ...headers,
        },
        body: body && (isBlob ? body : JSON.stringify(body)),
    });

    if (response.status === 401 || response.status === 419) {
        throw new ApiError('You are logged out. Refresh the page and log in again.', response.status);
    }

    const data = await response.json().catch(() => null);
    if (!response.ok) {
        const first = data?.errors && (Object.values(data.errors)[0] as string[])[0];
        throw new ApiError(first ?? data?.message ?? 'Something went wrong. Please try again.', response.status);
    }
    return data as T;
}

/** Keeps the folder path of every file, for both "Choose folder" and drag and drop. */
export function toFolderFiles(files: File[]): FolderFile[] {
    return files.map((file) => {
        const dropped = (file as File & { path?: string }).path;
        return { path: (file.webkitRelativePath || dropped || file.name).replace(/^\.?\/+/, ''), file };
    });
}

const HIDDEN = /(^|\/)(\.[^/]*|node_modules)(\/|$)/i;

/** The server checks everything again. Hidden files are only left out here to keep the list short. */
export const withoutHidden = (files: FolderFile[]) => files.filter((f) => !HIDDEN.test(f.path));

export const describe = (files: FolderFile[]) => files.map((f) => ({ path: f.path, size: f.file.size }));

/** These are compressed already. */
const PACKED = /\.(jpe?g|png|webp|gif|avif|woff2?|mp4|webm|mov|m4v|mp3|m4a|ogg|pdf|usdz|drc|ktx2|basis)$/i;

async function pack(piece: Blob, path: string): Promise<{ body: Blob; headers?: Record<string, string> }> {
    if (PACKED.test(path) || piece.size < 1024 || typeof CompressionStream === 'undefined') return { body: piece };
    const small = await new Response(piece.stream().pipeThrough(new CompressionStream('gzip'))).blob();
    return small.size < piece.size * 0.95 ? { body: small, headers: { 'Content-Encoding': 'gzip' } } : { body: piece };
}

const PARALLEL_FILES = 4;
const RETRIES = 4;

export async function uploadFolder(
    files: FolderFile[],
    target: { project_id?: number; name?: string; main: string; leave_out: number[] },
    onProgress: (sent: number, total: number) => void,
): Promise<string> {
    const { token, files: accepted, chunk_bytes } = await api<{ token: string; files: number[]; chunk_bytes: number }>('POST', '/uploads', {
        ...target,
        files: describe(files),
    });

    const total = accepted.reduce((sum, index) => sum + files[index].file.size, 0);
    const sent = new Map<number, number>();
    const queue = [...accepted];
    let failed = false;

    const sendFile = async (index: number) => {
        const { file, path } = files[index];
        let offset = 0;
        let tries = 0;
        while (offset < file.size && !failed) {
            try {
                const { body, headers } = await pack(file.slice(offset, offset + chunk_bytes), path);
                const { stored } = await api<{ stored: number }>('PUT', `/uploads/${token}/files/${index}?offset=${offset}`, body, headers);
                if (stored <= offset) throw new Error('No progress');
                offset = stored;
                tries = 0;
                sent.set(index, offset);
                onProgress([...sent.values()].reduce((a, b) => a + b, 0), total);
            } catch (error) {
                const permanent = error instanceof ApiError && error.status < 500 && error.status !== 429;
                if (permanent || ++tries > RETRIES) {
                    failed = true;
                    throw permanent ? error : new Error('Upload stopped. Check your internet and try again.');
                }
                await new Promise((resolve) => setTimeout(resolve, 1000 * tries));
            }
        }
    };

    const worker = async () => {
        while (queue.length && !failed) await sendFile(queue.shift()!);
    };
    await Promise.all(Array.from({ length: PARALLEL_FILES }, worker));

    const { redirect } = await api<{ redirect: string }>('POST', `/uploads/${token}/finish`);
    return redirect;
}
