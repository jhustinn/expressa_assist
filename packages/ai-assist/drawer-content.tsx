import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useAiAssist } from './context';
import { renderAiMarkdown } from './markdown';
import type {
    AiAssistMentionItem,
    AiAssistMessage,
    AiAssistSessionItem,
} from './types';

const resolvePageCache = new Map<string, Record<string, unknown>>();

function readXsrfToken(): string | null {
    if (typeof document === 'undefined') return null;
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : null;
}

export default function AiAssistDrawerContent() {
    const ctx = useAiAssist();
    const [messages, setMessages] = useState<AiAssistMessage[]>([]);
    const [sessions, setSessions] = useState<AiAssistSessionItem[]>([]);
    const [activeSessionId, setActiveSessionId] = useState<number | string | null>(null);
    const [sessionsOpen, setSessionsOpen] = useState(false);
    const [messagePage, setMessagePage] = useState(1);
    const [hasMoreMessages, setHasMoreMessages] = useState(false);
    const [loadingMore, setLoadingMore] = useState(false);
    const [editingSessionId, setEditingSessionId] = useState<number | string | null>(null);
    const [editingTitle, setEditingTitle] = useState('');
    const [confirmDeleteId, setConfirmDeleteId] = useState<number | string | null>(null);
    const [input, setInput] = useState('');
    const [sending, setSending] = useState(false);
    const [lastFailedPrompt, setLastFailedPrompt] = useState<string | null>(null);
    const abortControllerRef = useRef<AbortController | null>(null);
    const [mentionQuery, setMentionQuery] = useState<string | null>(null);
    const [mentionResults, setMentionResults] = useState<AiAssistMentionItem[]>([]);
    const [selectedMentions, setSelectedMentions] = useState<AiAssistMentionItem[]>([]);
    const endRef = useRef<HTMLDivElement | null>(null);
    const scrollContainerRef = useRef<HTMLDivElement | null>(null);
    const isNearBottomRef = useRef(true);

    const handleScroll = () => {
        const el = scrollContainerRef.current;
        if (!el) return;
        isNearBottomRef.current =
            el.scrollHeight - el.scrollTop - el.clientHeight < 80;
    };

    useEffect(() => {
        if (isNearBottomRef.current) {
            endRef.current?.scrollIntoView({ behavior: 'smooth', block: 'end' });
        }
    }, [messages, sending]);

    const open = ctx?.open ?? false;
    const mentionsEndpoint = ctx?.config.endpoints.mentions;
    const resolvePageEndpoint = ctx?.config.endpoints.resolvePage;
    const sessionsEndpoint = ctx?.config.endpoints.sessions;

    const loadSessionMessages = useCallback(
        async (sessionId: number | string, page = 1, prepend = false) => {
            if (!sessionsEndpoint) return;
            if (prepend) setLoadingMore(true);
            try {
                const res = await fetch(
                    `${sessionsEndpoint}/${sessionId}/messages?page=${page}&per_page=20`,
                    { headers: { Accept: 'application/json' }, credentials: 'include' },
                );
                if (!res.ok) return;
                const data = (await res.json()) as {
                    messages?: Array<{ id: number | string; role: 'user' | 'assistant'; content: string }>;
                    pagination?: { has_more?: boolean; current_page?: number };
                };
                const mapped: AiAssistMessage[] = (data.messages ?? []).map((m) => ({
                    id: String(m.id),
                    role: m.role,
                    content: m.content,
                }));
                setMessages((prev) => (prepend ? [...mapped, ...prev] : mapped));
                setHasMoreMessages(Boolean(data.pagination?.has_more));
                setMessagePage(data.pagination?.current_page ?? page);
            } finally {
                if (prepend) setLoadingMore(false);
            }
        },
        [sessionsEndpoint],
    );

    useEffect(() => {
        if (!open || !sessionsEndpoint) return;
        fetch(sessionsEndpoint, {
            headers: { Accept: 'application/json' },
            credentials: 'include',
        })
            .then((r) => (r.ok ? r.json() : null))
            .then((data: { sessions?: AiAssistSessionItem[] } | null) => {
                const list = data?.sessions ?? [];
                setSessions(list);
                if (list.length > 0 && activeSessionId === null) {
                    setActiveSessionId(list[0].id);
                    void loadSessionMessages(list[0].id, 1, false);
                }
            })
            .catch(() => {});
    }, [open, sessionsEndpoint, activeSessionId, loadSessionMessages]);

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

        const handleNewSession = () => {
        setActiveSessionId(null);
        setMessages([]);
        setHasMoreMessages(false);
        setMessagePage(1);
        setSessionsOpen(false);
    };

    const handleRenameSession = async (id: number | string) => {
        const title = editingTitle.trim();
        if (!title || !sessionsEndpoint) {
            setEditingSessionId(null);
            return;
        }
        const xsrf = readXsrfToken();
        const res = await fetch(`${sessionsEndpoint}/${id}`, {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                ...(xsrf ? { 'X-XSRF-TOKEN': xsrf } : {}),
            },
            credentials: 'include',
            body: JSON.stringify({ title }),
        });
        if (res.ok) {
            setSessions((prev) =>
                prev.map((s) => (s.id === id ? { ...s, title } : s)),
            );
        }
        setEditingSessionId(null);
    };

    const handleDeleteSession = async (id: number | string) => {
        if (!sessionsEndpoint) return;
        const xsrf = readXsrfToken();
        const res = await fetch(`${sessionsEndpoint}/${id}`, {
            method: 'DELETE',
            headers: {
                Accept: 'application/json',
                ...(xsrf ? { 'X-XSRF-TOKEN': xsrf } : {}),
            },
            credentials: 'include',
        });
        if (res.ok) {
            setSessions((prev) => prev.filter((s) => s.id !== id));
            if (activeSessionId === id) {
                setActiveSessionId(null);
                setMessages([]);
                setHasMoreMessages(false);
            }
        }
        setConfirmDeleteId(null);
    };

    const stopGeneration = () => {
        abortControllerRef.current?.abort();
        abortControllerRef.current = null;
        setSending(false);
    };

    const sendMessage = async (rawText?: string) => {
        const text = (rawText ?? input).trim();
        if (!text || sending) return;
        setLastFailedPrompt(null);
        const controller = new AbortController();
        abortControllerRef.current = controller;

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
                    Accept: 'text/event-stream, application/json',
                    ...(xsrf ? { 'X-XSRF-TOKEN': xsrf } : {}),
                },
                credentials: 'include',
                signal: controller.signal,
                body: JSON.stringify({
                    message: text,
                    ...(activeSessionId ? { session_id: activeSessionId } : {}),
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

            const contentType = res.headers.get('content-type') || '';
            if (contentType.includes('text/event-stream') && res.body) {
                const assistantId = `a-${Date.now()}`;
                setMessages((prev) => [
                    ...prev,
                    { id: assistantId, role: 'assistant', content: '' },
                ]);

                const reader = res.body.getReader();
                const decoder = new TextDecoder();
                let buffer = '';

                while (true) {
                    const { done, value } = await reader.read();
                    if (done) break;
                    buffer += decoder.decode(value, { stream: true });
                    const lines = buffer.split('\n');
                    buffer = lines.pop() ?? '';

                    for (const line of lines) {
                        const trimmed = line.trim();
                        if (!trimmed.startsWith('data:')) continue;
                        const payloadStr = trimmed.slice(5).trim();
                        if (!payloadStr || payloadStr === '[DONE]') continue;
                        try {
                            const parsed = JSON.parse(payloadStr) as {
                                delta?: string;
                                content?: string;
                                answer?: string;
                                session_id?: number | string;
                            };
                            if (parsed.session_id && activeSessionId === null) {
                                setActiveSessionId(parsed.session_id);
                            }
                            const chunk =
                                parsed.delta ?? parsed.content ?? parsed.answer ?? '';
                            if (chunk) {
                                setMessages((prev) =>
                                    prev.map((m) =>
                                        m.id === assistantId
                                            ? { ...m, content: m.content + chunk }
                                            : m,
                                    ),
                                );
                            }
                        } catch {
                            // ignore malformed SSE chunk
                        }
                    }
                }
            } else {
                const data = (await res.json().catch(() => ({}))) as {
                    answer?: string;
                    denied?: boolean;
                    session_id?: number | string;
                };
                if (data.session_id && activeSessionId === null) {
                    setActiveSessionId(data.session_id);
                }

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
            }
            if (!res.ok) {
                setLastFailedPrompt(text);
            }
        } catch (err) {
            if (err instanceof DOMException && err.name === 'AbortError') {
                return;
            }
            setLastFailedPrompt(text);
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
            abortControllerRef.current = null;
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
                        {sessionsEndpoint && (
                            <>
                                <button
                                    type="button"
                                    onClick={handleNewSession}
                                    className="rounded-md px-2 py-1 text-xs text-muted-foreground hover:bg-muted hover:text-foreground"
                                >
                                    + Sesi Baru
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setSessionsOpen((v) => !v)}
                                    className="rounded-md px-2 py-1 text-xs text-muted-foreground hover:bg-muted hover:text-foreground"
                                >
                                    Riwayat ({sessions.length})
                                </button>
                            </>
                        )}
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

                {sessionsOpen && sessionsEndpoint && (
                    <div className="max-h-56 space-y-1 overflow-y-auto border-b border-border bg-muted/20 px-4 py-2 text-xs">
                        {sessions.length === 0 ? (
                            <div className="py-2 text-center text-muted-foreground">
                                Belum ada riwayat sesi.
                            </div>
                        ) : (
                            sessions.map((s) => (
                                <div
                                    key={s.id}
                                    className={`flex items-center justify-between gap-2 rounded-lg px-2.5 py-1.5 ${
                                        s.id === activeSessionId
                                            ? 'bg-primary/10 text-primary'
                                            : 'hover:bg-muted'
                                    }`}
                                >
                                    {editingSessionId === s.id ? (
                                        <input
                                            type="text"
                                            value={editingTitle}
                                            onChange={(e) => setEditingTitle(e.target.value)}
                                            onKeyDown={(e) => {
                                                if (e.key === 'Enter') void handleRenameSession(s.id);
                                                if (e.key === 'Escape') setEditingSessionId(null);
                                            }}
                                            onBlur={() => void handleRenameSession(s.id)}
                                            autoFocus
                                            className="flex-1 rounded border border-border bg-background px-1.5 py-0.5 text-xs text-foreground"
                                        />
                                    ) : (
                                        <button
                                            type="button"
                                            onClick={() => {
                                                setActiveSessionId(s.id);
                                                setSessionsOpen(false);
                                                void loadSessionMessages(s.id, 1, false);
                                            }}
                                            className="flex-1 truncate text-left font-medium"
                                        >
                                            {s.title || `Sesi #${s.id}`}
                                        </button>
                                    )}
                                    <div className="flex shrink-0 items-center gap-1">
                                        <button
                                            type="button"
                                            onClick={() => {
                                                setEditingSessionId(s.id);
                                                setEditingTitle(s.title || '');
                                            }}
                                            className="rounded px-1.5 py-0.5 text-[10px] text-muted-foreground hover:bg-muted hover:text-foreground"
                                        >
                                            Rename
                                        </button>
                                        {confirmDeleteId === s.id ? (
                                            <button
                                                type="button"
                                                onClick={() => void handleDeleteSession(s.id)}
                                                className="rounded bg-destructive/15 px-1.5 py-0.5 text-[10px] font-medium text-destructive"
                                            >
                                                Yakin?
                                            </button>
                                        ) : (
                                            <button
                                                type="button"
                                                onClick={() => setConfirmDeleteId(s.id)}
                                                className="rounded px-1.5 py-0.5 text-[10px] text-muted-foreground hover:bg-destructive/15 hover:text-destructive"
                                            >
                                                Hapus
                                            </button>
                                        )}
                                    </div>
                                </div>
                            ))
                        )}
                    </div>
                )}

                <div
                    ref={scrollContainerRef}
                    onScroll={handleScroll}
                    className="flex-1 space-y-3 overflow-y-auto px-4 pt-5 pb-10"
                >
                    {hasMoreMessages && activeSessionId !== null && (
                        <div className="flex justify-center">
                            <button
                                type="button"
                                disabled={loadingMore}
                                onClick={() =>
                                    void loadSessionMessages(
                                        activeSessionId,
                                        messagePage + 1,
                                        true,
                                    )
                                }
                                className="rounded-full border border-border bg-muted/40 px-3 py-1 text-[11px] font-medium text-muted-foreground hover:bg-muted hover:text-foreground disabled:opacity-50"
                            >
                                {loadingMore
                                    ? 'Memuat...'
                                    : 'Muat pesan sebelumnya'}
                            </button>
                        </div>
                    )}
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
                        {sending ? (
                            <button
                                type="button"
                                onClick={stopGeneration}
                                className="h-9 rounded-lg border border-destructive/40 bg-destructive/10 px-3 text-xs font-medium text-destructive hover:bg-destructive/20"
                            >
                                Stop
                            </button>
                        ) : (
                            <button
                                type="submit"
                                disabled={!input.trim()}
                                className="h-9 rounded-lg bg-primary px-4 text-xs font-medium text-primary-foreground disabled:opacity-50"
                            >
                                Kirim
                            </button>
                        )}
                        {lastFailedPrompt && !sending && (
                            <button
                                type="button"
                                onClick={() => void sendMessage(lastFailedPrompt)}
                                className="h-9 rounded-lg border border-amber-500/40 bg-amber-500/10 px-3 text-xs font-medium text-amber-500 hover:bg-amber-500/20"
                            >
                                Coba Lagi
                            </button>
                        )}
                    </form>
                </div>
            </div>
        </div>
    );
}
