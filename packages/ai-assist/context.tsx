import {
    createContext,
    useCallback,
    useContext,
    useEffect,
    useMemo,
    useRef,
    useState,
    type ReactNode,
} from 'react';
import type {
    AiAssistConfig,
    AiAssistContextValue,
    AiAssistExtraPageState,
    AiAssistPageContext,
} from './types';

const AiAssistContext = createContext<AiAssistContextValue | null>(null);

export function AiAssistProvider({
    config,
    children,
}: {
    config: AiAssistConfig;
    children: ReactNode;
}) {
    const storageKey = `${config.storageKeyPrefix ?? config.appId}_ai_drawer_open`;
    const [open, setOpenState] = useState<boolean>(() => {
        if (typeof window === 'undefined') return false;
        return window.sessionStorage.getItem(storageKey) === '1';
    });
    const [hasOpened, setHasOpened] = useState<boolean>(open);
    const [fullscreen, setFullscreen] = useState(false);
    const extraStateRef = useRef<AiAssistExtraPageState | null>(null);

    const setExtraPageState = useCallback(
        (state: AiAssistExtraPageState | null) => {
            extraStateRef.current = state;
        },
        [],
    );

    const getPageContext = useCallback((): AiAssistPageContext => {
        if (config.resolvePageContext) {
            return config.resolvePageContext();
        }
        const pathname =
            typeof window !== 'undefined' ? window.location.pathname : '/';
        const query =
            typeof window !== 'undefined' ? window.location.search : '';
        const pageTitle =
            typeof document !== 'undefined' ? document.title : '';
        const extra = extraStateRef.current;

        return {
            app_id: config.appId,
            url: `${pathname}${query}`,
            pathname,
            query,
            page_title: pageTitle,
            page_type: pageTitle || config.appName,
            ...(extra?.entityType ? { entity_type: extra.entityType } : {}),
            ...(extra?.entityId !== undefined
                ? { entity_id: extra.entityId }
                : {}),
            ...(extra?.extraState ? { extra_state: extra.extraState } : {}),
        };
    }, [config]);

    const setOpen = useCallback(
        (next: boolean) => {
            setOpenState(next);
            if (next) {
                setHasOpened(true);
            } else {
                setFullscreen(false);
            }
            if (typeof window !== 'undefined') {
                window.sessionStorage.setItem(storageKey, next ? '1' : '0');
            }
        },
        [storageKey],
    );

    const toggleOpen = useCallback(() => {
        setOpen(!open);
    }, [open, setOpen]);

    useEffect(() => {
        if (typeof window === 'undefined') return;
        const targetKey = (config.shortcutKey ?? 'j').toLowerCase();

        const handleKeyDown = (e: KeyboardEvent) => {
            if (
                (e.ctrlKey || e.metaKey) &&
                !e.shiftKey &&
                !e.altKey &&
                e.key.toLowerCase() === targetKey
            ) {
                e.preventDefault();
                setOpenState((prev) => {
                    const next = !prev;
                    if (next) {
                        setHasOpened(true);
                    } else {
                        setFullscreen(false);
                    }
                    window.sessionStorage.setItem(storageKey, next ? '1' : '0');
                    return next;
                });
            }
        };

        window.addEventListener('keydown', handleKeyDown);
        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [config.shortcutKey, storageKey]);

    const value = useMemo<AiAssistContextValue>(
        () => ({
            config,
            open,
            hasOpened,
            setOpen,
            toggleOpen,
            fullscreen,
            setFullscreen,
            getPageContext,
            setExtraPageState,
        }),
        [
            config,
            open,
            hasOpened,
            setOpen,
            toggleOpen,
            fullscreen,
            getPageContext,
            setExtraPageState,
        ],
    );

    return (
        <AiAssistContext.Provider value={value}>
            {children}
        </AiAssistContext.Provider>
    );
}

export function useAiAssist(): AiAssistContextValue | null {
    return useContext(AiAssistContext);
}

/**
 * Optional hook for pages that want to attach extra UI state (e.g. selectedIds)
 * without triggering any network requests on navigation.
 */
export function useAiPageContext(state: AiAssistExtraPageState): void {
    const ctx = useContext(AiAssistContext);

    useEffect(() => {
        if (!ctx) return;
        ctx.setExtraPageState(state);
        return () => ctx.setExtraPageState(null);
    }, [ctx, state]);
}
