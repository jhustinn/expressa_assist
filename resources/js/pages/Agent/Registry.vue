<script setup>
import { computed, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';

const props = defineProps({
    initialAgents: { type: Array, default: () => [] },
    appOptions: { type: Array, default: () => [] },
    roleOptions: { type: Array, default: () => [] },
});

const agents = ref(JSON.parse(JSON.stringify(props.initialAgents || [])));
const selectedApp = ref('all');
const selectedAgent = ref(agents.value[0] || null);
const busy = ref(false);
const notice = ref('');
const errorMsg = ref('');

const showModal = ref(false);
const isEditing = ref(false);
const form = ref({
    slug: '',
    name: '',
    role_title: '',
    project_name: '',
    app_code: 'logbook',
    agent_role: 'pm',
    scope_type: 'app',
    scope_ref: '',
    schedule_mode: '24_7',
    model_default: 'hermes-agent',
    system_prompt: '',
    self_learning_enabled: true,
    is_active: true,
});

const skillForm = ref({
    title: '',
    skill_slug: '',
    instructions: '',
    source_type: 'manual',
});

const mcpForm = ref({
    name: '',
    endpoint_url: '',
    scope_tag: '',
    auth_header_name: 'Authorization',
    auth_token: '',
});

const filteredAgents = computed(() => {
    if (selectedApp.value === 'all') return agents.value;
    return agents.value.filter((a) => a.app_code === selectedApp.value);
});

const flash = (msg, isErr = false) => {
    notice.value = isErr ? '' : msg;
    errorMsg.value = isErr ? msg : '';
    setTimeout(() => {
        notice.value = '';
        errorMsg.value = '';
    }, 4500);
};

const apiRequest = async (url, method = 'GET', body = null) => {
    const opts = {
        method,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
    };
    if (body !== null) {
        opts.body = JSON.stringify(body);
    }
    const res = await fetch(url, opts);
    const data = await res.json().catch(() => ({}));
    return { ok: res.ok, status: res.status, data };
};

const refreshAgents = async (keepSlug = null) => {
    const res = await apiRequest('/v1/agents');
    if (res.ok && res.data?.agents) {
        agents.value = res.data.agents;
        const targetSlug = keepSlug || selectedAgent.value?.slug;
        selectedAgent.value =
            agents.value.find((a) => a.slug === targetSlug) ||
            agents.value[0] ||
            null;
    }
};

const openCreate = () => {
    isEditing.value = false;
    form.value = {
        slug: '',
        name: '',
        role_title: '',
        project_name: '',
        app_code: selectedApp.value !== 'all' ? selectedApp.value : 'logbook',
        agent_role: 'pm',
        scope_type: 'app',
        scope_ref: '',
        schedule_mode: '24_7',
        model_default: 'hermes-agent',
        system_prompt: '',
        self_learning_enabled: true,
        is_active: true,
    };
    showModal.value = true;
};

const openEdit = (agent) => {
    isEditing.value = true;
    form.value = {
        slug: agent.slug,
        name: agent.name,
        role_title: agent.role_title || '',
        project_name: agent.project_name || '',
        app_code: agent.app_code || 'logbook',
        agent_role: agent.agent_role || 'assistant',
        scope_type: agent.scope_type || 'app',
        scope_ref: agent.scope_ref || '',
        schedule_mode: agent.schedule_mode || '24_7',
        model_default: agent.model_default || 'hermes-agent',
        system_prompt: agent.system_prompt || '',
        self_learning_enabled: Boolean(agent.self_learning_enabled),
        is_active: Boolean(agent.is_active),
    };
    showModal.value = true;
};

const saveAgent = async () => {
    busy.value = true;
    const url = isEditing.value
        ? `/v1/agents/${encodeURIComponent(form.value.slug)}`
        : '/v1/agents';
    const method = isEditing.value ? 'PUT' : 'POST';
    const res = await apiRequest(url, method, form.value);
    busy.value = false;

    if (!res.ok) {
        flash(res.data?.message || 'Gagal menyimpan agent.', true);
        return;
    }
    showModal.value = false;
    await refreshAgents(res.data?.agent?.slug);
    flash(isEditing.value ? 'Agent diperbarui.' : 'Agent baru ditambahkan.');
};

const deleteAgent = async (agent) => {
    if (!confirm(`Hapus agent "${agent.name}" (${agent.slug})?`)) return;
    busy.value = true;
    const res = await apiRequest(`/v1/agents/${encodeURIComponent(agent.slug)}`, 'DELETE');
    busy.value = false;
    if (!res.ok) {
        flash(res.data?.message || 'Gagal menghapus agent.', true);
        return;
    }
    await refreshAgents();
    flash('Agent dihapus.');
};

const addSkill = async () => {
    if (!selectedAgent.value || !skillForm.value.title.trim() || !skillForm.value.instructions.trim()) {
        return;
    }
    busy.value = true;
    const res = await apiRequest(
        `/v1/agents/${encodeURIComponent(selectedAgent.value.slug)}/skills`,
        'POST',
        skillForm.value,
    );
    busy.value = false;
    if (!res.ok) {
        flash(res.data?.message || 'Gagal menyimpan skill.', true);
        return;
    }
    skillForm.value = { title: '', skill_slug: '', instructions: '', source_type: 'manual' };
    await refreshAgents(selectedAgent.value.slug);
    flash('Skill ditambahkan ke agent.');
};

const removeSkill = async (skillId) => {
    if (!selectedAgent.value) return;
    const res = await apiRequest(
        `/v1/agents/${encodeURIComponent(selectedAgent.value.slug)}/skills/${skillId}`,
        'DELETE',
    );
    if (res.ok) {
        await refreshAgents(selectedAgent.value.slug);
        flash('Skill dihapus.');
    }
};

const addMcpEndpoint = async () => {
    if (!selectedAgent.value || !mcpForm.value.name.trim() || !mcpForm.value.endpoint_url.trim()) {
        return;
    }
    busy.value = true;
    const res = await apiRequest(
        `/v1/agents/${encodeURIComponent(selectedAgent.value.slug)}/mcp-endpoints`,
        'POST',
        mcpForm.value,
    );
    busy.value = false;
    if (!res.ok) {
        flash(res.data?.message || 'Gagal menambahkan MCP Endpoint.', true);
        return;
    }
    mcpForm.value = {
        name: '',
        endpoint_url: '',
        scope_tag: '',
        auth_header_name: 'Authorization',
        auth_token: '',
    };
    await refreshAgents(selectedAgent.value.slug);
    flash('MCP Endpoint dihubungkan ke agent.');
};

const removeMcpEndpoint = async (endpointId) => {
    if (!selectedAgent.value) return;
    const res = await apiRequest(
        `/v1/agents/${encodeURIComponent(selectedAgent.value.slug)}/mcp-endpoints/${endpointId}`,
        'DELETE',
    );
    if (res.ok) {
        await refreshAgents(selectedAgent.value.slug);
        flash('MCP Endpoint dilepas.');
    }
};

const appLabel = (code) => {
    const found = props.appOptions.find((o) => o.code === code);
    return found ? found.label : code;
};
</script>

<template>
    <Head title="Master Agent Registry" />
    <AppLayout>
        <div class="mx-auto max-w-7xl space-y-6 p-6">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900 dark:text-white">
                        Master Agent Registry (Multi-App Hub)
                    </h1>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                        Kelola seluruh AI Agent lintas aplikasi (Logbook, CRM V2, Marketing Agentic, RichzSPOT), skill self-learning, dan koneksi App MCP Endpoint dari satu pusat.
                    </p>
                </div>
                <button
                    type="button"
                    class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow hover:bg-indigo-700"
                    @click="openCreate"
                >
                    + Tambah Agent Baru
                </button>
            </div>

            <div v-if="notice" class="rounded-lg border border-emerald-300 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-800">
                {{ notice }}
            </div>
            <div v-if="errorMsg" class="rounded-lg border border-rose-300 bg-rose-50 px-4 py-2.5 text-sm text-rose-800">
                {{ errorMsg }}
            </div>

            <!-- Filter App Tabs -->
            <div class="flex flex-wrap gap-2">
                <button
                    type="button"
                    class="rounded-full px-3.5 py-1.5 text-xs font-semibold transition"
                    :class="selectedApp === 'all' ? 'bg-indigo-600 text-white' : 'bg-slate-200 text-slate-700 hover:bg-slate-300 dark:bg-slate-800 dark:text-slate-300'"
                    @click="selectedApp = 'all'"
                >
                    Semua ({{ agents.length }})
                </button>
                <button
                    v-for="app in appOptions"
                    :key="app.code"
                    type="button"
                    class="rounded-full px-3.5 py-1.5 text-xs font-semibold transition"
                    :class="selectedApp === app.code ? 'bg-indigo-600 text-white' : 'bg-slate-200 text-slate-700 hover:bg-slate-300 dark:bg-slate-800 dark:text-slate-300'"
                    @click="selectedApp = app.code"
                >
                    {{ app.label }} ({{ agents.filter((a) => a.app_code === app.code).length }})
                </button>
            </div>

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
                <!-- Left: Agent List -->
                <div class="space-y-3 lg:col-span-5">
                    <div
                        v-for="agent in filteredAgents"
                        :key="agent.slug"
                        class="cursor-pointer rounded-xl border p-4 transition"
                        :class="selectedAgent?.slug === agent.slug ? 'border-indigo-500 bg-indigo-50/50 dark:bg-indigo-950/30' : 'border-slate-200 bg-white hover:border-slate-300 dark:border-slate-800 dark:bg-slate-900'"
                        @click="selectedAgent = agent"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <div class="flex items-center gap-2">
                                    <span class="font-semibold text-slate-900 dark:text-white">{{ agent.name }}</span>
                                    <span
                                        class="rounded px-1.5 py-0.5 text-[10px] font-semibold"
                                        :class="agent.is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-600'"
                                    >
                                        {{ agent.is_active ? 'AKTIF' : 'NONAKTIF' }}
                                    </span>
                                </div>
                                <p class="mt-0.5 font-mono text-xs text-slate-500">{{ agent.slug }}</p>
                            </div>
                            <span class="rounded-md bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-700 dark:bg-slate-800 dark:text-slate-300">
                                {{ appLabel(agent.app_code) }}
                            </span>
                        </div>

                        <div class="mt-3 flex flex-wrap gap-1.5 text-[11px] text-slate-600 dark:text-slate-400">
                            <span class="rounded bg-violet-100 px-2 py-0.5 font-medium text-violet-700 dark:bg-violet-900/40 dark:text-violet-300">
                                role: {{ agent.agent_role }}
                            </span>
                            <span class="rounded bg-sky-100 px-2 py-0.5 font-medium text-sky-700 dark:bg-sky-900/40 dark:text-sky-300">
                                {{ agent.schedule_mode }}
                            </span>
                            <span class="rounded bg-slate-100 px-2 py-0.5 dark:bg-slate-800">
                                {{ (agent.skills || []).length }} skills
                            </span>
                            <span class="rounded bg-slate-100 px-2 py-0.5 dark:bg-slate-800">
                                {{ (agent.mcp_endpoints || []).length }} MCP
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Right: Selected Agent Detail (Persona + Skills + MCP Endpoints) -->
                <div v-if="selectedAgent" class="space-y-5 lg:col-span-7">
                    <div class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h2 class="text-lg font-bold text-slate-900 dark:text-white">{{ selectedAgent.name }}</h2>
                                <p class="text-xs text-slate-500">
                                    {{ selectedAgent.role_title }} · Model: <code class="font-mono">{{ selectedAgent.model_default }}</code>
                                    <span v-if="selectedAgent.scope_ref"> · Scope: <strong>{{ selectedAgent.scope_ref }}</strong></span>
                                </p>
                            </div>
                            <div class="flex gap-2">
                                <button
                                    type="button"
                                    class="rounded-md border border-slate-300 px-3 py-1.5 text-xs font-medium hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800"
                                    @click="openEdit(selectedAgent)"
                                >
                                    Edit Profil
                                </button>
                                <button
                                    type="button"
                                    class="rounded-md border border-rose-300 px-3 py-1.5 text-xs font-medium text-rose-600 hover:bg-rose-50"
                                    @click="deleteAgent(selectedAgent)"
                                >
                                    Hapus
                                </button>
                            </div>
                        </div>

                        <div class="mt-4">
                            <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">System Prompt</div>
                            <pre class="mt-1.5 max-h-40 overflow-y-auto whitespace-pre-wrap rounded-lg bg-slate-50 p-3 text-xs text-slate-700 dark:bg-slate-950 dark:text-slate-300">{{ selectedAgent.system_prompt || '(belum diatur)' }}</pre>
                        </div>
                    </div>

                    <!-- App MCP Endpoints -->
                    <div class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">
                            App MCP Endpoints ({{ (selectedAgent.mcp_endpoints || []).length }})
                        </h3>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Colokkan endpoint MCP milik aplikasi (Logbook, CRM, Marketing, RichzSPOT) yang boleh diakses agent ini.
                        </p>

                        <div class="mt-3 space-y-2">
                            <div
                                v-for="ep in selectedAgent.mcp_endpoints || []"
                                :key="ep.id"
                                class="flex items-center justify-between gap-2 rounded-lg border border-slate-200 px-3 py-2 text-xs dark:border-slate-800"
                            >
                                <div class="min-w-0">
                                    <div class="font-semibold text-slate-800 dark:text-slate-200">
                                        {{ ep.name }}
                                        <span v-if="ep.scope_tag" class="ml-1 rounded bg-indigo-100 px-1.5 py-0.5 text-[10px] text-indigo-700">{{ ep.scope_tag }}</span>
                                    </div>
                                    <div class="truncate font-mono text-[11px] text-slate-500">{{ ep.endpoint_url }}</div>
                                </div>
                                <button
                                    type="button"
                                    class="text-xs text-rose-600 hover:underline"
                                    @click="removeMcpEndpoint(ep.id)"
                                >
                                    Lepas
                                </button>
                            </div>
                        </div>

                        <div class="mt-4 grid grid-cols-1 gap-2 sm:grid-cols-2">
                            <input
                                v-model="mcpForm.name"
                                type="text"
                                placeholder="Nama MCP (mis: Logbook Tasklist MCP)"
                                class="rounded-md border border-slate-300 px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-950"
                            />
                            <input
                                v-model="mcpForm.scope_tag"
                                type="text"
                                placeholder="Scope tag (mis: tasklist, qc, crm)"
                                class="rounded-md border border-slate-300 px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-950"
                            />
                            <input
                                v-model="mcpForm.endpoint_url"
                                type="url"
                                placeholder="https://log-dev.richz.id/mcp/logbook"
                                class="rounded-md border border-slate-300 px-2.5 py-1.5 text-xs sm:col-span-2 dark:border-slate-700 dark:bg-slate-950"
                            />
                            <input
                                v-model="mcpForm.auth_token"
                                type="password"
                                placeholder="Bearer / API Token MCP (opsional, terenkripsi)"
                                class="rounded-md border border-slate-300 px-2.5 py-1.5 text-xs sm:col-span-2 dark:border-slate-700 dark:bg-slate-950"
                            />
                        </div>
                        <button
                            type="button"
                            :disabled="busy"
                            class="mt-2.5 rounded-md bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-800 dark:bg-indigo-600"
                            @click="addMcpEndpoint"
                        >
                            + Hubungkan MCP Endpoint
                        </button>
                    </div>

                    <!-- Agent Skills -->
                    <div class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">
                            Skills & Self-Learning ({{ (selectedAgent.skills || []).length }})
                        </h3>

                        <div class="mt-3 space-y-2">
                            <div
                                v-for="sk in selectedAgent.skills || []"
                                :key="sk.id"
                                class="rounded-lg border border-slate-200 px-3 py-2 text-xs dark:border-slate-800"
                            >
                                <div class="flex items-center justify-between gap-2">
                                    <div class="font-semibold text-slate-800 dark:text-slate-200">
                                        {{ sk.title }}
                                        <span class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-[10px] text-amber-800">{{ sk.source_type }}</span>
                                    </div>
                                    <button
                                        type="button"
                                        class="text-xs text-rose-600 hover:underline"
                                        @click="removeSkill(sk.id)"
                                    >
                                        Hapus
                                    </button>
                                </div>
                                <p class="mt-1 whitespace-pre-wrap text-[11px] text-slate-600 dark:text-slate-400">{{ sk.instructions }}</p>
                            </div>
                        </div>

                        <div class="mt-4 space-y-2">
                            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                <input
                                    v-model="skillForm.title"
                                    type="text"
                                    placeholder="Judul Skill (mis: Standar QC Migration)"
                                    class="rounded-md border border-slate-300 px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-950"
                                />
                                <select
                                    v-model="skillForm.source_type"
                                    class="rounded-md border border-slate-300 px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-950"
                                >
                                    <option value="manual">Manual</option>
                                    <option value="learned">Self-Learned</option>
                                    <option value="imported">Imported</option>
                                </select>
                            </div>
                            <textarea
                                v-model="skillForm.instructions"
                                rows="3"
                                placeholder="Instruksi detail skill yang wajib diikuti agent..."
                                class="w-full rounded-md border border-slate-300 px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-950"
                            />
                            <button
                                type="button"
                                :disabled="busy"
                                class="rounded-md bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-800 dark:bg-indigo-600"
                                @click="addSkill"
                            >
                                + Tambah Skill
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Create/Edit Modal -->
            <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
                <div class="w-full max-w-xl rounded-xl bg-white p-6 shadow-xl dark:bg-slate-900">
                    <h3 class="text-base font-bold text-slate-900 dark:text-white">
                        {{ isEditing ? `Edit Agent (${form.slug})` : 'Tambah Agent Baru' }}
                    </h3>

                    <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label class="text-xs font-medium">Slug (unik)</label>
                            <input
                                v-model="form.slug"
                                :disabled="isEditing"
                                type="text"
                                placeholder="mis: crm-cs-project-a"
                                class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-950"
                            />
                        </div>
                        <div>
                            <label class="text-xs font-medium">Nama Agent</label>
                            <input
                                v-model="form.name"
                                type="text"
                                placeholder="mis: CRM CS Proyek A"
                                class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-950"
                            />
                        </div>
                        <div>
                            <label class="text-xs font-medium">Aplikasi</label>
                            <select
                                v-model="form.app_code"
                                class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-950"
                            >
                                <option v-for="app in appOptions" :key="app.code" :value="app.code">
                                    {{ app.label }}
                                </option>
                            </select>
                        </div>
                        <div>
                            <label class="text-xs font-medium">Role Agent</label>
                            <select
                                v-model="form.agent_role"
                                class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-950"
                            >
                                <option v-for="r in roleOptions" :key="r.code" :value="r.code">
                                    {{ r.label }}
                                </option>
                            </select>
                        </div>
                        <div>
                            <label class="text-xs font-medium">Scope Type</label>
                            <select
                                v-model="form.scope_type"
                                class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-950"
                            >
                                <option value="app">Seluruh App</option>
                                <option value="project">Per Proyek</option>
                                <option value="department">Per Departemen</option>
                                <option value="division">Per Divisi</option>
                            </select>
                        </div>
                        <div>
                            <label class="text-xs font-medium">Scope Ref (opsional)</label>
                            <input
                                v-model="form.scope_ref"
                                type="text"
                                placeholder="mis: LOGBOOK-DEV / DEPT-HRD"
                                class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-950"
                            />
                        </div>
                        <div>
                            <label class="text-xs font-medium">Jadwal Operasi</label>
                            <select
                                v-model="form.schedule_mode"
                                class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-950"
                            >
                                <option value="24_7">24/7 Autonomous</option>
                                <option value="shift">Ikuti Shift Kerja</option>
                                <option value="manual">Manual Trigger</option>
                            </select>
                        </div>
                        <div>
                            <label class="text-xs font-medium">Model Gateway</label>
                            <input
                                v-model="form.model_default"
                                type="text"
                                placeholder="hermes-agent"
                                class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-950"
                            />
                        </div>
                        <div class="sm:col-span-2">
                            <label class="text-xs font-medium">System Prompt</label>
                            <textarea
                                v-model="form.system_prompt"
                                rows="4"
                                class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-950"
                            />
                        </div>
                        <div class="flex items-center gap-4 sm:col-span-2">
                            <label class="flex items-center gap-2 text-xs">
                                <input v-model="form.is_active" type="checkbox" />
                                Aktif
                            </label>
                            <label class="flex items-center gap-2 text-xs">
                                <input v-model="form.self_learning_enabled" type="checkbox" />
                                Aktifkan Self-Learning
                            </label>
                        </div>
                    </div>

                    <div class="mt-5 flex justify-end gap-2">
                        <button
                            type="button"
                            class="rounded-md border border-slate-300 px-3 py-1.5 text-xs font-medium"
                            @click="showModal = false"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            :disabled="busy"
                            class="rounded-md bg-indigo-600 px-4 py-1.5 text-xs font-semibold text-white hover:bg-indigo-700"
                            @click="saveAgent"
                        >
                            Simpan
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
