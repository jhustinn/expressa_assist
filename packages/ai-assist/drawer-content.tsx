import { useEffect, useRef, useState } from 'react';
import { useAiAssist } from './context';
import { renderAiMarkdown } from './markdown';
import type { AiAssistMessage } from './types';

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
    const endRef = useRef<HTMLDivElement | null>(null);

    useEffect(() => {
        endRef.current?.scrollIntoView({ behavior: 'smooth', block: 'end' });
    }, [messages.length, sending]);

    if (!ctx || !ctx.open) return null;

    const { config, setOpen, fullscreen, setFullscreen } = ctx;

    const sendMessage = async (rawText?: string) => {
        const text = (rawText ?? input).trim();
        if (!text || sending) return;

        const history = messages.slice(-15).map((m) => ({
            role: m.role,
            content: m.content.slice(0, 3000),
        }));

        setMessages((prev) => [
            ...prev,
            { id: `u-${Date.now()}`, role: 'user', content: text },
        ]);
        if (rawText === undefined) setInput('');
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
                    page_context: config.resolvePageContext?.() ?? {
                        url:
                            typeof window !== 'undefined'
                                ? window.location.pathname
                                : '/',
                        page_type: config.appName,
                    },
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

                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        void sendMessage();
                    }}
                    className="flex items-center gap-2 border-t border-border p-3"
                >
                    <input
                        type="text"
                        value={input}
                        onChange={(e) => setInput(e.target.value)}
                        placeholder="Ketik pertanyaan..."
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
    );
}
