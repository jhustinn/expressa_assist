<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { createElement } from 'react';
import { createRoot } from 'react-dom/client';
import {
    AiAssistDrawer,
    AiAssistProvider,
    AiAssistTrigger,
} from '@richzid/ai-assist';

const props = defineProps({
    appId: { type: String, default: 'expressa-assist' },
    appName: { type: String, default: 'Expressa Assist' },
    subtitle: { type: String, default: 'Siap membantu pekerjaan Anda' },
    shortcutKey: { type: String, default: 'j' },
    askEndpoint: { type: String, default: '/api/ai-assist/chat' },
    sessionsEndpoint: { type: String, default: '/api/ai-assist/sessions' },
    mentionsEndpoint: { type: String, default: '/api/ai-assist/mentions' },
    resolvePageEndpoint: { type: String, default: '/api/ai-assist/resolve-page' },
});

const mountEl = ref(null);
let root = null;

onMounted(() => {
    if (!mountEl.value) return;

    const config = {
        appId: props.appId,
        appName: props.appName,
        subtitle: props.subtitle,
        shortcutKey: props.shortcutKey,
        endpoints: {
            ask: props.askEndpoint,
            sessions: props.sessionsEndpoint,
            mentions: props.mentionsEndpoint,
            resolvePage: props.resolvePageEndpoint,
        },
    };

    root = createRoot(mountEl.value);
    root.render(
        createElement(
            AiAssistProvider,
            { config },
            createElement(AiAssistTrigger, null),
            createElement(AiAssistDrawer, null),
        ),
    );
});

onBeforeUnmount(() => {
    root?.unmount();
    root = null;
});
</script>

<template>
    <div ref="mountEl" class="inline-flex items-center" />
</template>
