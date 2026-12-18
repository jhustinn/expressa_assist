import { useAiAssist } from './context';

export interface AiAssistTriggerProps {
    className?: string;
    label?: string;
}

/**
 * Ultra-lightweight (< 1 KB) Navbar trigger button for AI Assistance.
 * Renders an inline SVG icon with zero heavy dependencies on initial load.
 */
export function AiAssistTrigger({
    className,
    label = 'AI',
}: AiAssistTriggerProps) {
    const ctx = useAiAssist();
    if (!ctx) return null;

    const shortcutLabel = `Ctrl+${(ctx.config.shortcutKey ?? 'J').toUpperCase()}`;

    return (
        <button
            type="button"
            onClick={ctx.toggleOpen}
            aria-label={ctx.open ? 'Tutup Asisten AI' : 'Buka Asisten AI'}
            aria-expanded={ctx.open}
            title={
                ctx.open
                    ? `Tutup Asisten AI (${shortcutLabel})`
                    : `Buka Asisten AI (${shortcutLabel})`
            }
            className={
                className ??
                `inline-flex min-h-11 items-center gap-1.5 rounded-md px-2.5 text-white transition-colors hover:bg-sky-800 hover:text-white focus-visible:ring-2 focus-visible:ring-white focus-visible:outline-none sm:h-9 sm:min-h-0 ${
                    ctx.open ? 'bg-sky-800' : ''
                }`
            }
        >
            <svg
                xmlns="http://www.w3.org/2000/svg"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                strokeWidth="2"
                strokeLinecap="round"
                strokeLinejoin="round"
                className="size-4 shrink-0"
                aria-hidden="true"
            >
                <path d="M9.937 15.5A2 2 0 0 0 8.5 14.063l-6.135-1.582a.5.5 0 0 1 0-.962L8.5 9.936A2 2 0 0 0 9.937 8.5l1.582-6.135a.5.5 0 0 1 .963 0L14.063 8.5A2 2 0 0 0 15.5 9.937l6.135 1.581a.5.5 0 0 1 0 .964L15.5 14.063a2 2 0 0 0-1.437 1.437l-1.582 6.135a.5.5 0 0 1-.963 0z" />
                <path d="M20 3v4" />
                <path d="M22 5h-4" />
            </svg>
            <span className="hidden text-xs font-medium sm:inline">
                {label}
            </span>
        </button>
    );
}
