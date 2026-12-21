import type { ReactNode } from 'react';

export interface AiAssistQuickPrompt {
    id: string;
    label: string;
    prompt: string;
    category?: string;
}

export interface AiAssistPageContext {
    url: string;
    page_type: string;
    title?: string;
    project_id?: number;
    tasklist_id?: number;
    blueprint_id?: number;
    filters?: Record<string, string>;
    [key: string]: unknown;
}

export interface AiAssistMessage {
    id: string;
    role: 'user' | 'assistant';
    content: string;
    denied?: boolean;
    attachments?: string[];
}

export interface AiAssistEndpoints {
    context?: string;
    ask: string;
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
