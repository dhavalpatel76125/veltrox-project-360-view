import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import { IconChevronLeft, IconChevronRight } from '@tabler/icons-react';
import { motion } from 'motion/react';
import type { ReactNode } from 'react';

type Props = { current: number; last: number; href: (page: number) => string };

/** First, last and the pages around the current one. null is a gap. */
function pageList(current: number, last: number): (number | null)[] {
    const pages = [...new Set([1, current - 1, current, current + 1, last])].filter((page) => page >= 1 && page <= last);
    return pages.flatMap((page, i) => {
        const gap = page - (pages[i - 1] ?? page);
        return gap === 2 ? [page - 1, page] : gap > 2 ? [null, page] : [page];
    });
}

export function Pagination({ current, last, href }: Props) {
    if (last < 2) return null;

    const step = (page: number, label: string, icon: ReactNode) => {
        const style = 'flex h-10 w-10 items-center justify-center rounded-md';
        return page < 1 || page > last ? (
            <span className={cn(style, 'text-neutral-400')} aria-hidden="true">
                {icon}
            </span>
        ) : (
            <Link href={href(page)} aria-label={label} className={cn(style, 'transition hover:bg-neutral-100')}>
                {icon}
            </Link>
        );
    };

    return (
        <nav aria-label="Pages" className="flex items-center gap-1">
            {step(current - 1, 'Previous page', <IconChevronLeft size={20} />)}
            {pageList(current, last).map((page, i) =>
                page === null ? (
                    <span key={`gap-${i}`} className="w-6 text-center text-neutral-500">
                        …
                    </span>
                ) : (
                    <Link
                        key={page}
                        href={href(page)}
                        aria-label={`Page ${page}`}
                        aria-current={page === current ? 'page' : undefined}
                        className={cn(
                            'relative flex h-10 min-w-10 items-center justify-center rounded-md px-2 text-sm font-semibold tabular-nums transition',
                            page !== current && 'hover:bg-neutral-100',
                        )}
                    >
                        {page === current && <motion.span layoutId="currentPage" className="absolute inset-0 rounded-md bg-brand" />}
                        <span className="relative">{page}</span>
                    </Link>
                ),
            )}
            {step(current + 1, 'Next page', <IconChevronRight size={20} />)}
        </nav>
    );
}
