# Changelog

All notable changes to `@richzid/ai-assist` will be documented in this file.

## [1.0.0] - 2026-12-25

### Added
- **Reusable Lazy-Loaded UI**: `<AiAssistProvider>`, `<AiAssistTrigger />` (< 1 KB, `Ctrl+J` shortcut), and `<AiAssistDrawer />` (`React.lazy()` + `Suspense`).
- **Paginated History & Persistent Sessions**: Load persistent chat sessions (`GET /api/ai-assist/sessions`) and paginate messages 20 per page (`GET /api/ai-assist/sessions/{id}/messages?page=N&per_page=20`) with **Muat pesan sebelumnya**.
- **Session Management**: Create new session (`+ Sesi Baru`), inline rename (`PATCH /api/ai-assist/sessions/{id}`), and delete with confirmation (`DELETE /api/ai-assist/sessions/{id}`).
- **True SSE Streaming & Smart Auto-Scroll**: Token-by-token `text/event-stream` rendering with GFM markdown (`renderAiMarkdown`) and scroll-position awareness (`isNearBottomRef`).
- **UX & Error Recovery**: `Stop` generation (`AbortController`) and `Coba Lagi` retry support.
- **Global Auto-Capture Page Context & Universal `@mention`**: Lazy context capture (`app_id`, `pathname`, `query`, `page_title`, `useAiPageContext`) and debounced `@mention` autocomplete.
- **Interactive Confirmation Card**: Generic `<AiToolConfirmationCard />` for mutation approvals with before/after diff.
- **Vue 3 Wrapper**: `AiAssistMount.vue` example for mounting in Vue/Inertia apps.
