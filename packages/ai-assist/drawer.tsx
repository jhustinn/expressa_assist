import { lazy, Suspense } from 'react';
import { useAiAssist } from './context';
import type { AiAssistDrawerProps } from './types';

const LazyDefaultDrawerContent = lazy(() => import('./drawer-content'));

function DrawerFallback() {
    return (
        <div
            className="fixed inset-0 z-50 flex justify-end bg-black/40 backdrop-blur-[1px]"
            aria-busy="true"
            aria-label="Memuat Asisten AI"
        >
            <div className="flex h-full w-full max-w-xl flex-col border-l border-border bg-background p-4 shadow-2xl">
                <div className="mb-4 h-6 w-40 animate-pulse rounded bg-muted" />
                <div className="flex-1 space-y-3">
                    <div className="h-12 w-3/4 animate-pulse rounded-xl bg-muted/70" />
                    <div className="ml-auto h-10 w-2/3 animate-pulse rounded-xl bg-primary/15" />
                </div>
            </div>
        </div>
    );
}

/**
 * Lazy-loaded AI Assist Drawer shell.
 * Downloads the drawer bundle ONLY after the user opens the drawer (`hasOpened === true`),
 * ensuring 0 ms overhead on initial page load.
 */
export function AiAssistDrawer({ renderContent }: AiAssistDrawerProps) {
    const ctx = useAiAssist();
    if (!ctx || !ctx.hasOpened) return null;

    return (
        <Suspense fallback={ctx.open ? <DrawerFallback /> : null}>
            {renderContent ? renderContent(ctx) : <LazyDefaultDrawerContent />}
        </Suspense>
    );
}
