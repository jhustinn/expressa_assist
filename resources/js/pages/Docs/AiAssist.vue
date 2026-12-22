<script setup>
import { Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '@/layouts/AppLayout.vue';

const copiedKey = ref('');

function copyCode(key, text) {
    navigator.clipboard?.writeText(text);
    copiedKey.value = key;
    setTimeout(() => {
        if (copiedKey.value === key) copiedKey.value = '';
    }, 1800);
}

const installCmd = 'npm install @richzid/ai-assist';
const tailwindV4 = `@source "../../node_modules/@richzid/ai-assist/dist";`;
const layoutSnippet = `import {
    AiAssistDrawer,
    AiAssistProvider,
    AiAssistTrigger,
    type AiAssistConfig,
} from '@richzid/ai-assist';

const AI_CONFIG: AiAssistConfig = {
    appId: 'erp-jpp', // 'erp-jpp' | 'marketing-agentic' | 'richzspot'
    appName: 'ERP JPP',
    subtitle: 'Siap membantu pekerjaan Anda',
    shortcutKey: 'j', // Ctrl+J
    endpoints: {
        ask: '/api/ai-assist/chat',
        mentions: '/api/ai-assist/mentions',
        resolvePage: '/api/ai-assist/resolve-page',
    },
};

export function AppLayout({ children }: { children: React.ReactNode }) {
    return (
        <AiAssistProvider config={AI_CONFIG}>
            <header>
                <AiAssistTrigger label="AI" />
            </header>
            <main>{children}</main>
            <AiAssistDrawer />
        </AiAssistProvider>
    );
}`;
</script>

<template>
    <Head title="Dokumentasi @richzid/ai-assist" />

    <AppLayout>
        <div class="mx-auto max-w-4xl px-4 py-6 sm:px-6 lg:px-8 text-slate-100">
            <div class="mb-8 border-b border-slate-800 pb-6">
                <span class="inline-flex items-center rounded-full border border-sky-500/30 bg-sky-500/10 px-3 py-1 text-xs font-medium text-sky-400">
                    @richzid/ai-assist · Plug-and-Play Guide
                </span>
                <h1 class="mt-3 text-3xl font-bold tracking-tight text-white">
                    Dokumentasi Integrasi AI Assist Multi-App
                </h1>
                <p class="mt-2 text-sm text-slate-400">
                    Pasang AI Assistance reusable ke aplikasi Expressa lain (Logbook, ERP JPP, Marketing Agentic, RichzSPOT) dalam &lt; 15 menit dengan 0 ms overhead pada initial page load.
                </p>
            </div>

            <div class="space-y-8">
                <section class="rounded-2xl border border-slate-800 bg-slate-900/60 p-6">
                    <h2 class="text-lg font-semibold text-white">1. Install Package Frontend</h2>
                    <p class="mt-1 text-sm text-slate-400">Install dari npm registry lalu daftarkan path dist ke Tailwind CSS:</p>
                    <div class="mt-3 flex items-center justify-between rounded-xl border border-slate-800 bg-slate-950 px-4 py-3 font-mono text-xs text-sky-300">
                        <span>{{ installCmd }}</span>
                        <button type="button" class="rounded bg-slate-800 px-2.5 py-1 text-[11px] text-slate-200 hover:bg-slate-700" @click="copyCode('install', installCmd)">
                            {{ copiedKey === 'install' ? 'Tersalin' : 'Salin' }}
                        </button>
                    </div>
                    <div class="mt-3 flex items-center justify-between rounded-xl border border-slate-800 bg-slate-950 px-4 py-3 font-mono text-xs text-emerald-300">
                        <span>{{ tailwindV4 }}</span>
                        <button type="button" class="rounded bg-slate-800 px-2.5 py-1 text-[11px] text-slate-200 hover:bg-slate-700" @click="copyCode('tw', tailwindV4)">
                            {{ copiedKey === 'tw' ? 'Tersalin' : 'Salin' }}
                        </button>
                    </div>
                </section>

                <section class="rounded-2xl border border-slate-800 bg-slate-900/60 p-6">
                    <div class="flex items-center justify-between">
                        <h2 class="text-lg font-semibold text-white">2. Pasang Provider, Trigger &amp; Lazy Drawer</h2>
                        <button type="button" class="rounded bg-slate-800 px-2.5 py-1 text-xs text-slate-200 hover:bg-slate-700" @click="copyCode('layout', layoutSnippet)">
                            {{ copiedKey === 'layout' ? 'Tersalin' : 'Salin Kode' }}
                        </button>
                    </div>
                    <pre class="mt-3 overflow-x-auto rounded-xl border border-slate-800 bg-slate-950 p-4 font-mono text-xs leading-relaxed text-slate-200"><code>{{ layoutSnippet }}</code></pre>
                </section>

                <section class="rounded-2xl border border-slate-800 bg-slate-900/60 p-6">
                    <h2 class="text-lg font-semibold text-white">3. Backend: 1 AiAssistToolProvider + 3 Tool Context</h2>
                    <ul class="mt-3 list-disc space-y-2 pl-5 text-sm text-slate-300">
                        <li><strong>InProcessMcpToolProvider</strong>: untuk aplikasi Laravel dengan MCP Registry lokal (&lt; 5 ms, tanpa network hop).</li>
                        <li><strong>HttpMcpToolProvider</strong>: untuk memanggil endpoint <code class="rounded bg-slate-800 px-1.5 py-0.5 text-xs">/mcp</code> eksternal dengan header identitas user.</li>
                        <li>Sediakan 3 tool <code class="rounded bg-slate-800 px-1.5 py-0.5 text-xs">context.*</code> (<code class="rounded bg-slate-800 px-1.5 py-0.5 text-xs">resolve_page</code>, <code class="rounded bg-slate-800 px-1.5 py-0.5 text-xs">search_mentions</code>, <code class="rounded bg-slate-800 px-1.5 py-0.5 text-xs">list_app_pages</code>) agar auto-capture halaman &amp; universal <code class="rounded bg-slate-800 px-1.5 py-0.5 text-xs">@mention</code> aktif otomatis.</li>
                    </ul>
                </section>

                <section class="rounded-2xl border border-slate-800 bg-slate-900/60 p-6">
                    <h2 class="text-lg font-semibold text-white">4. Audit Performa (0 ms Overhead)</h2>
                    <div class="mt-3 overflow-x-auto">
                        <table class="w-full border-collapse text-left text-xs">
                            <thead>
                                <tr class="border-b border-slate-800 text-slate-400 uppercase">
                                    <th class="py-2 pr-4">Aspek</th>
                                    <th class="py-2 pr-4">Status</th>
                                    <th class="py-2">Keterangan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-800/70 text-slate-300">
                                <tr>
                                    <td class="py-2.5 pr-4 font-medium">Code Splitting</td>
                                    <td class="py-2.5 pr-4 text-emerald-400 font-semibold">PASS</td>
                                    <td class="py-2.5">Drawer di-load via React.lazy() + Suspense; Trigger &lt; 1 KB.</td>
                                </tr>
                                <tr>
                                    <td class="py-2.5 pr-4 font-medium">Query Navigasi</td>
                                    <td class="py-2.5 pr-4 text-emerald-400 font-semibold">PASS</td>
                                    <td class="py-2.5">0 query tambahan di HandleInertiaRequests::share().</td>
                                </tr>
                                <tr>
                                    <td class="py-2.5 pr-4 font-medium">Idle Polling / WS</td>
                                    <td class="py-2.5 pr-4 text-emerald-400 font-semibold">PASS</td>
                                    <td class="py-2.5">0 polling &amp; 0 WebSocket idle saat drawer tertutup.</td>
                                </tr>
                                <tr>
                                    <td class="py-2.5 pr-4 font-medium">SSE Streaming</td>
                                    <td class="py-2.5 pr-4 text-emerald-400 font-semibold">PASS</td>
                                    <td class="py-2.5">True token-by-token streaming via response()-&gt;stream() + flush().</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </div>
    </AppLayout>
</template>
