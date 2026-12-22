import { useEffect, useMemo, useRef, useState } from 'react';
import { useAiAssist } from './context';
import { renderAiMarkdown } from './markdown';
import type { AiAssistMentionItem, AiAssistMessage } from './types';

const resolvePageCache = new Map<string, Record<string, unknown>>();

function readXsrfToken(): string | null {
    if (typeof document === 'undefined') return null;
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : null;
}

export default function AiAssistDrawerContent() {
    const ctx = useAiAssist();
    const [messages, setMessages] = useState<AiAssistMessage[]>([]);
    const [input, setInput] = useState('');
    const [sending, setSending] = useState(false);
    const [mentionQuery, setMentionQuery] = useState<string | null>(null);
    const [mentionResults, setMentionResults] = useState<AiAssistMentionItem[]>([]);
    const [selectedMentions, setSelectedMentions] = useState<AiAssistMentionItem[]>([]);
    const endRef = useRef<HTMLDivElement | null>(null);

    useEffect(() => {
        endRef.current?.scrollIntoView({ behavior: 'smooth', block: 'end' });
    }, [messages.length, sending]);

    const open = ctx?.open ?? false;
    const mentionsEndpoint = ctx?.config.endpoints.mentions;
    const resolvePageEndpoint = ctx?.config.endpoints.resolvePage;

    useEffect(() => {
        if (!open || !resolvePageEndpoint || !ctx) return;
        const pageCtx = ctx.getPageContext();
        const pathname = pageCtx.pathname || pageCtx.url;
        if (resolvePageCache.has(pathname)) return;

        const sep = resolvePageEndpoint.includes('?') ? '&' : '?';
        const url = `${resolvePageEndpoint}${sep}pathname=${encodeURIComponent(pathname)}&query=${encodeURIComponent(pageCtx.query ?? '')}`;
        fetch(url, { headers: { Accept: 'application/json' }, credentials: 'include' })
            .then((r) => (r.ok ? r.json() : null))
            .then((data) => {
                if (data && typeof data === 'object') {
                    resolvePageCache.set(pathname, data as Record<string, unknown>);
                }
            })
            .catch(() => {});
    }, [open, resolvePageEndpoint, ctx]);

    useEffect(() => {
        if (!open || mentionQuery === null || !mentionsEndpoint) {
            setMentionResults([]);
            return;
        }
        let cancelled = false;
        const timer = window.setTimeout(() => {
            const sep = mentionsEndpoint.includes('?') ? '&' : '?';
            fetch(`${mentionsEndpoint}${sep}q=${encodeURIComponent(mentionQuery)}`, {
                headers: { Accept: 'application/json' },
                credentials: 'include',
            })
                .then((r) => (r.ok ? r.json() : { items: [] }))
                .then((data: { items?: AiAssistMentionItem[] }) => {
                    if (cancelled) return;
                    setMentionResults(Array.isArray(data.items) ? data.items : []);
                })
                .catch(() => {
                    if (!cancelled) setMentionResults([]);
                });
        }, 200);

        return () => {
            cancelled = true;
            window.clearTimeout(timer);
        };
    }, [open, mentionQuery, mentionsEndpoint]);

    const groupedMentions = useMemo(() => {
        const groups = new Map<string, AiAssistMentionItem[]>();
        for (const item of mentionResults) {
            const cat = item.category || item.type || 'Lainnya';
            const list = groups.get(cat) ?? [];
            list.push(item);
            groups.set(cat, list);
        }
        return Array.from(groups.entries());
    }, [mentionResults]);

    if (!ctx || !ctx.open) return null;

    const { config, setOpen, fullscreen, setFullscreen, getPageContext } = ctx;

    const handleInputChange = (val: string) => {
        setInput(val);
        const match = val.match(/(?:^|\s)@([^\s@]*)$/);
        setMentionQuery(match ? match[1] : null);
    };

    const handleSelectMention = (item: AiAssistMentionItem) => {
        setSelectedMentions((prev) =>
            prev.some((m) => m.type === item.type && m.id === item.id)
                ? prev
                : [...prev, item],
        );
        setInput((prev) => prev.replace(/(?:^|\s)@[^\s@]*$/, ' ').trimStart());
        setMentionQuery(null);
        setMentionResults([]);
    };

    const sendMessage = async (rawText?: string) => {
        const text = (rawText ?? input).trim();
        if (!text || sending) return;

        const history = messages.slice(-15).map((m) => ({
            role: m.role,
            content: m.content.slice(0, 3000),
        }));
        const mentionsPayload =
            rawText === undefined
                ? selectedMentions.map((m) => ({
                      type: m.type,
                      id: m.id,
                      path: m.path,
                      label: m.label,
                  }))
                : [];
        const pageContext = getPageContext();
        const cachedResolved = resolvePageCache.get(
            pageContext.pathname || pageContext.url,
        );

        setMessages((prev) => [
            ...prev,
            { id: `u-${Date.now()}`, role: 'user', content: text },
        ]);
        if (rawText === undefined) {
            setInput('');
            setSelectedMentions([]);
            setMentionQuery(null);
            setMentionResults([]);
        }
        setSending(true);

        try {
            const xsrf = readXsrfToken();
            const res = await fetch(config.endpoints.ask, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    ...(xsrf ? { 'X-XSRF-TOKEN': xsrf } : {}),
                },
                credentials: 'include',
                body: JSON.stringify({
                    message: text,
                    page_context: {
                        ...pageContext,
                        ...(cachedResolved ? { resolved: cachedResolved } : {}),
                    },
                    ...(mentionsPayload.length > 0
                        ? { mentions: mentionsPayload }
                        : {}),
                    history,
                }),
            });

            const data = (await res.json().catch(() => ({}))) as {
                answer?: string;
                denied?: boolean;
            };

            setMessages((prev) => [
                ...prev,
                {
                    id: `a-${Date.now()}`,
                    role: 'assistant',
                    content:
                        data.answer ||
                        'Gagal memproses pertanyaan. Silakan coba lagi.',
                    denied: !res.ok || Boolean(data.denied),
                },
            ]);
        } catch {
            setMessages((prev) => [
                ...prev,
                {
                    id: `e-${Date.now()}`,
                    role: 'assistant',
                    content: 'Koneksi ke layanan AI terganggu.',
                    denied: true,
                },
            ]);
        } finally {
            setSending(false);
        }
    };

    return (
        <div
            className="fixed inset-0 z-50 flex justify-end bg-black/45 backdrop-blur-[1px]"
            role="dialog"
            aria-modal="true"
            aria-label={`Asisten AI ${config.appName}`}
        >
            <div
                className={`flex h-full flex-col border-l border-border bg-background shadow-2xl transition-all ${
                    fullscreen ? 'w-full' : 'w-full max-w-xl'
                }`}
            >
                <div className="flex items-center justify-between border-b border-border px-4 py-3">
                    <div>
                        <div className="text-sm font-semibold text-foreground">
                            Asisten AI — {config.appName}
                        </div>
                        {config.subtitle && (
                            <div className="text-[11px] text-muted-foreground">
                                {config.subtitle}
                            </div>
                        )}
                    </div>
                    <div className="flex items-center gap-1.5">
                        <button
                            type="button"
                            onClick={() => setFullscreen(!fullscreen)}
                            className="rounded-md px-2 py-1 text-xs text-muted-foreground hover:bg-muted hover:text-foreground"
                        >
                            {fullscreen ? 'Perkecil' : 'Layar Penuh'}
                        </button>
                        <button
                            type="button"
                            onClick={() => setOpen(false)}
                            className="rounded-md px-2 py-1 text-xs text-muted-foreground hover:bg-muted hover:text-foreground"
                        >
                            Tutup
                        </button>
                    </div>
                </div>

                <div className="flex-1 space-y-3 overflow-y-auto px-4 pt-5 pb-10">
                    {messages.length === 0 && (
                        <div className="space-y-3 rounded-xl border border-dashed border-border p-4 text-center text-xs text-muted-foreground">
                            <p>
                                Mulai percakapan dengan Asisten AI{' '}
                                <strong className="text-foreground">
                                    {config.appName}
                                </strong>
                                .
                            </p>
                            {config.quickPrompts &&
                                config.quickPrompts.length > 0 && (
                                    <div className="flex flex-wrap justify-center gap-1.5">
                                        {config.quickPrompts.map((qp) => (
                                            <button
                                                key={qp.id}
                                                type="button"
                                                onClick={() =>
                                                    void sendMessage(qp.prompt)
                                                }
                                                className="rounded-full border border-border bg-muted/40 px-2.5 py-1 text-[11px] font-medium text-foreground hover:border-primary/40 hover:bg-primary/5"
                                            >
                                                {qp.label}
                                            </button>
                                        ))}
                                    </div>
                                )}
                        </div>
                    )}

                    {messages.map((msg) => (
                        <div
                            key={msg.id}
                            className={`flex ${
                                msg.role === 'user'
                                    ? 'justify-end'
                                    : 'justify-start'
                            }`}
                        >
                            <div
                                className={`max-w-[85%] rounded-2xl px-3.5 py-2.5 text-[13px] ${
                                    msg.role === 'user'
                                        ? 'bg-primary text-primary-foreground'
                                        : msg.denied
                                          ? 'border border-amber-500/40 bg-amber-500/10 text-foreground'
                                          : 'border border-border bg-card text-card-foreground'
                                }`}
                            >
                                {renderAiMarkdown(
                                    msg.content,
                                    msg.role === 'user',
                                )}
                            </div>
                        </div>
                    ))}
                    <div ref={endRef} />
                </div>

                <div className="relative border-t border-border p-3">
                    {groupedMentions.length > 0 && (
                        <div className="absolute right-3 bottom-full left-3 mb-1.5 max-h-60 overflow-y-auto rounded-xl border border-border bg-card p-1.5 shadow-lg">
                            {groupedMentions.map(([category, items]) => (
                                <div key={category} className="mb-1 last:mb-0">
                                    <div className="px-2 py-1 text-[10px] font-semibold tracking-wide text-muted-foreground uppercase">
                                        {category}
                                    </div>
                                    {items.map((item) => (
                                        <button
                                            key={`${item.type}-${item.id}`}
                                            type="button"
                                            onClick={() =>
                                                handleSelectMention(item)
                                            }
                                            className="flex w-full items-center justify-between gap-2 rounded-lg px-2 py-1.5 text-left text-xs hover:bg-muted"
                                        >
                                            <span className="truncate font-medium text-foreground">
                                                {item.label}
                                            </span>
                                            {item.subtitle && (
                                                <span className="truncate text-[10px] text-muted-foreground">
                                                    {item.subtitle}
                                                </span>
                                            )}
                                        </button>
                                    ))}
                                </div>
                            ))}
                        </div>
                    )}

                    {selectedMentions.length > 0 && (
                        <div className="mb-2 flex flex-wrap gap-1.5">
                            {selectedMentions.map((m) => (
                                <span
                                    key={`${m.type}-${m.id}`}
                                    className="inline-flex items-center gap-1 rounded-md border border-primary/30 bg-primary/10 px-2 py-0.5 text-[11px] font-medium text-primary"
                                >
                                    <span>@{m.label}</span>
                                    <button
                                        type="button"
                                        onClick={() =>
                                            setSelectedMentions((prev) =>
                                                prev.filter(
                                                    (x) =>
                                                        !(
                                                            x.type === m.type &&
                                                            x.id === m.id
                                                        ),
                                                ),
                                            )
                                        }
                                        className="ml-0.5 text-primary/70 hover:text-primary"
                                    >
                                        ×
                                    </button>
                                </span>
                            ))}
                        </div>
                    )}

                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            void sendMessage();
                        }}
                        className="flex items-center gap-2"
                    >
                        <input
                            type="text"
                            value={input}
                            onChange={(e) => handleInputChange(e.target.value)}
                            placeholder="Ketik pertanyaan atau @ untuk menyebut..."
                            className="h-9 flex-1 rounded-lg border border-border bg-background px-3 text-sm text-foreground focus:border-primary focus:outline-none"
                        />
                        <button
                            type="submit"
                            disabled={sending || !input.trim()}
                            className="h-9 rounded-lg bg-primary px-4 text-xs font-medium text-primary-foreground disabled:opacity-50"
                        >
                            {sending ? 'Mengirim...' : 'Kirim'}
                        </button>
                    </form>
                </div>
            </div>
        </div>
    );
}
