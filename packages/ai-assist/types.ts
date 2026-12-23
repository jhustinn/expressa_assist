import type { ReactNode } from 'react';

export interface AiAssistQuickPrompt {
    id: string;
    label: string;
    prompt: string;
    category?: string;
}

export interface AiAssistPageContext {
    app_id?: string;
    url: string;
    pathname?: string;
    query?: string;
    page_title?: string;
    page_type: string;
    title?: string;
    entity_type?: string;
    entity_id?: number | string;
    extra_state?: Record<string, unknown>;
    project_id?: number;
    tasklist_id?: number;
    blueprint_id?: number;
    filters?: Record<string, string>;
    [key: string]: unknown;
}

export interface AiAssistExtraPageState {
    entityType?: string;
    entityId?: number | string;
    extraState?: Record<string, unknown>;
}

export interface AiAssistMentionItem {
    type: string;
    category?: string;
    id: number | string;
    path?: string;
    label: string;
    subtitle?: string;
}

export interface AiAssistMessage {
    id: string;
    role: 'user' | 'assistant';
    content: string;
    denied?: boolean;
    attachments?: string[];
}

export interface AiAssistSessionItem {
    id: number | string;
    app_id?: string;
    title: string;
    last_message_at?: string | null;
    created_at?: string | null;
    updated_at?: string | null;
}

export interface AiAssistEndpoints {
    context?: string;
    ask: string;
    sessions?: string;
    mentions?: string;
    resolvePage?: string;
}

export interface AiAssistConfig {
    appId: string;
    appName: string;
    subtitle?: string;
    storageKeyPrefix?: string;
    shortcutKey?: string;
    endpoints: AiAssistEndpoints;
    resolvePageContext?: () => AiAssistPageContext;
    quickPrompts?: AiAssistQuickPrompt[];
}

export interface AiAssistContextValue {
    config: AiAssistConfig;
    open: boolean;
    hasOpened: boolean;
    setOpen: (next: boolean) => void;
    toggleOpen: () => void;
    fullscreen: boolean;
    setFullscreen: (next: boolean) => void;
    getPageContext: () => AiAssistPageContext;
    setExtraPageState: (state: AiAssistExtraPageState | null) => void;
}

export interface AiAssistDrawerProps {
    renderContent?: (ctx: AiAssistContextValue) => ReactNode;
}

export interface AiToolBeforeAfterRow {
    label: string;
    before?: string | null;
    after: string;
}

export interface AiToolConfirmationAction {
    actionId: number | string;
    title: string;
    riskLevel?: 'low' | 'medium' | 'high';
    summary?: string;
    beforeAfterRows: AiToolBeforeAfterRow[];
    affectedCount: number;
    status?: 'pending' | 'confirmed' | 'rejected' | 'expired';
}
