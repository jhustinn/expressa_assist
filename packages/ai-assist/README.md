# `@richzid/ai-assist`

Reusable, lazy-loaded AI Assistant drawer, ultra-lightweight navbar trigger (`< 1 KB` + `Ctrl+J` shortcut), and zero-dependency GFM Markdown renderer for Richz applications (Logbook, ERP JPP, Marketing Agentic, RichzSPOT, `assist.richz.id`).

## Cara Release & Publish Versi Baru

Dari root repo `expressa_assist` (atau langsung di `packages/ai-assist`):

```bash
# 1. Verifikasi typecheck & build
npm --workspace=packages/ai-assist run typecheck
npm run build:ai-assist

# 2. Uji isi tarball sebelum publish
npm --workspace=packages/ai-assist pack --dry-run

# 3. Naikkan versi (patch / minor / major)
npm --workspace=packages/ai-assist version patch

# 4. Publish ke npmjs.com (public) atau GitHub Packages
npm run publish:ai-assist
```

> **Catatan GitHub Packages (`https://npm.pkg.github.com`)**:
> Jika ingin publish ke GitHub Packages, tambahkan `"registry": "https://npm.pkg.github.com"` pada `publishConfig` di `package.json` dan pastikan scope `@richz` (atau `@jhustinn`) terhubung dengan `.npmrc`:
> ```ini
> @richz:registry=https://npm.pkg.github.com
> //npm.pkg.github.com/:_authToken=${GITHUB_TOKEN}
> ```

> **Install Staging via Tarball (tanpa registry)**:
> ```bash
> npm run pack:ai-assist
> # Lalu di repo consumer (mis. logbook-laravel):
> npm install ../expressa_assist/packages/ai-assist/richz-ai-assist-0.1.0.tgz
> ```

## Cara Pakai di Aplikasi Konsumen

1. Install package:
   ```bash
   npm install @richzid/ai-assist
   ```

2. Konfigurasi **Tailwind CSS** agar utility class di package ikut ter-compile:
   - **Tailwind v4** (`resources/css/app.css`):
     ```css
     @source "../../node_modules/@richzid/ai-assist/dist";
     ```
   - **Tailwind v3** (`tailwind.config.js` / `tailwind.config.ts`):
     ```js
     content: [
       // ...path aplikasi Anda,
       './node_modules/@richzid/ai-assist/dist/**/*.js',
     ],
     ```
   - **Theme Tokens**: Package menggunakan token warna standar shadcn/Tailwind (`bg-background`, `text-foreground`, `border-border`, `bg-primary`, `text-primary-foreground`, `bg-muted`, `text-muted-foreground`, `bg-card`, `text-card-foreground`). Pastikan CSS variable tema tersebut tersedia di aplikasi Anda.

3. Pasang di Layout & Navbar:
   ```tsx
   import {
       AiAssistDrawer,
       AiAssistProvider,
       AiAssistTrigger,
       type AiAssistConfig,
   } from '@richzid/ai-assist';

   const AI_CONFIG: AiAssistConfig = {
       appId: 'assist-richz',
       appName: 'Assist Richz',
       subtitle: 'Asisten AI Workspace',
       shortcutKey: 'j',
       endpoints: {
           ask: '/api/ai/ask',
       },
   };

   export function AppLayout({ children }) {
       return (
           <AiAssistProvider config={AI_CONFIG}>
               <header>
                   <AiAssistTrigger />
               </header>
               {children}
               <AiAssistDrawer />
           </AiAssistProvider>
       );
   }
   ```
