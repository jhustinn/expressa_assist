import {
    createContext,
    useCallback,
    useContext,
    useEffect,
    useMemo,
    useState,
    type ReactNode,
} from 'react';
import type { AiAssistConfig, AiAssistContextValue } from './types';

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
        }),
        [config, open, hasOpened, setOpen, toggleOpen, fullscreen],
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
