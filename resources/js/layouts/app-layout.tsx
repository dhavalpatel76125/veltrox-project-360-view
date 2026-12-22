import { DesktopSidebar, MobileSidebar, Sidebar, SidebarLink } from '@/components/ui/sidebar';
import { Head, usePage } from '@inertiajs/react';
import { IconCircleCheck, IconFolders, IconKey, IconLogout, IconPlus, IconUsers } from '@tabler/icons-react';
import type { ReactNode } from 'react';

function Navigation({ logo }: { logo: ReactNode }) {
    const { url, props } = usePage();
    const path = url.split('?')[0];
    return (
        <>
            <div className="space-y-8">
                {logo}
                <nav aria-label="Main" className="flex flex-col gap-1">
                    <SidebarLink href="/" label="Projects" icon={<IconFolders size={20} />} active={path === '/' || /^\/projects\/\d/.test(path)} />
                    <SidebarLink href="/projects/new" label="Add project" icon={<IconPlus size={20} />} active={path === '/projects/new'} />
                    {props.user.is_admin && <SidebarLink href="/team" label="Team" icon={<IconUsers size={20} />} active={path === '/team'} />}
                </nav>
            </div>
            <div className="flex flex-col gap-1">
                <SidebarLink href="/password" label="Change password" icon={<IconKey size={20} />} active={path === '/password'} />
                <SidebarLink href="/logout" method="post" as="button" label="Log out" icon={<IconLogout size={20} />} />
            </div>
        </>
    );
}

export default function AppLayout({ title, actions, children }: { title: string; actions?: ReactNode; children: ReactNode }) {
    const { success } = usePage().flash;
    const logo = <img src="/images/logo.png" alt="Veltrox" width={1577} height={368} className="h-7 w-auto" />;

    return (
        <Sidebar>
            <Head title={title} />
            <div className="min-h-dvh md:flex">
                <DesktopSidebar>
                    <Navigation logo={<img src="/favicon.svg" alt="Veltrox" width={36} height={36} className="max-w-none" />} />
                </DesktopSidebar>
                <MobileSidebar logo={logo}>
                    <Navigation logo={logo} />
                </MobileSidebar>
                <main className="min-w-0 flex-1 border-neutral-200 bg-white max-md:min-h-[calc(100dvh-3.5rem)] max-md:rounded-t-2xl max-md:border-t md:my-2 md:mr-2 md:rounded-2xl md:border">
                    <div className="mx-auto max-w-6xl px-5 py-7 md:px-10 md:py-9">
                        {success && (
                            <p role="status" className="mb-6 flex items-center gap-2 rounded-lg bg-green-50 px-4 py-3 text-green-900">
                                <IconCircleCheck size={20} className="shrink-0" />
                                {success}
                            </p>
                        )}
                        <div className="mb-7 flex flex-wrap items-center justify-between gap-4">
                            <h1 className="min-w-0 text-2xl font-semibold text-balance break-words text-neutral-900 md:text-3xl">{title}</h1>
                            {actions && <div className="flex flex-wrap gap-2">{actions}</div>}
                        </div>
                        {children}
                    </div>
                </main>
            </div>
        </Sidebar>
    );
}
