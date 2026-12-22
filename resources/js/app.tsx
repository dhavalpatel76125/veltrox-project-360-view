import { createInertiaApp, type ResolvedComponent } from '@inertiajs/react';
import { MotionConfig } from 'motion/react';
import { createRoot } from 'react-dom/client';

const pages = import.meta.glob<{ default: ResolvedComponent }>('./pages/**/*.tsx', { eager: true });

createInertiaApp({
    title: (title) => (title ? `${title} | Veltrox Projects` : 'Veltrox Projects'),
    resolve: (name) => pages[`./pages/${name}.tsx`].default,
    setup({ el, App, props }) {
        createRoot(el!).render(
            <MotionConfig reducedMotion="user">
                <App {...props} />
            </MotionConfig>,
        );
    },
    progress: { color: '#f7922f' },
});
