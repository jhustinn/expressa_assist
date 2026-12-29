import type { ReactNode } from 'react';

function renderInlineMarkdown(line: string, isUser = false): ReactNode[] {
    const parts = line.split(
        /((?<=^|[\s(])@[a-z0-9_-]+(?:\/[a-z0-9_-]+|:[a-z0-9_.@-]+)?|\*\*[^*]+\*\*|\*[^*]+\*|`[^`]+`)/gi,
    );

    return parts.map((part, idx) => {
        if (/^@[a-z0-9_-]+(?:\/[a-z0-9_-]+|:[a-z0-9_.@-]+)?$/i.test(part)) {
            return (
                <span
                    key={idx}
                    className={`mx-0.5 inline-flex items-center rounded-md px-1.5 py-0.5 font-mono text-[11px] font-semibold ${
                        isUser
                            ? 'border border-white/30 bg-white/20 text-white'
                            : 'border border-primary/25 bg-primary/10 text-primary'
                    }`}
                >
                    {part}
                </span>
            );
        }
        if (part.startsWith('**') && part.endsWith('**')) {
            return (
                <strong key={idx} className="font-semibold">
                    {part.slice(2, -2)}
                </strong>
            );
        }
        if (part.startsWith('*') && part.endsWith('*')) {
            return (
                <em key={idx} className="italic">
                    {part.slice(1, -1)}
                </em>
            );
        }
        if (part.startsWith('`') && part.endsWith('`')) {
            return (
                <code
                    key={idx}
                    className={`rounded-md px-1.5 py-0.5 font-mono text-[11px] ${
                        isUser
                            ? 'border border-white/25 bg-white/15 text-white'
                            : 'border border-border/60 bg-muted/80 text-foreground'
                    }`}
                >
                    {part.slice(1, -1)}
                </code>
            );
        }
        return <span key={idx}>{part}</span>;
    });
}

function parseTableRow(line: string): string[] {
    return line
        .trim()
        .replace(/^\|/, '')
        .replace(/\|$/, '')
        .split('|')
        .map((c) => c.trim());
}

function isTableSeparator(line: string): boolean {
    const trimmed = line.trim();
    if (!trimmed.includes('|') || !trimmed.includes('-')) return false;
    const cells = parseTableRow(trimmed);
    return cells.length > 0 && cells.every((c) => /^:?-{2,}:?$/.test(c));
}

/**
 * Lightweight zero-dependency GFM Markdown + Tailwind native renderer.
 */
export function renderAiMarkdown(text: string, isUser = false): ReactNode[] {
    const lines = text.split('\n');
    const nodes: ReactNode[] = [];

    for (let i = 0; i < lines.length; i++) {
        const line = lines[i];
        const trimmed = line.trim();

        if (
            !isUser &&
            trimmed.startsWith('|') &&
            i + 1 < lines.length &&
            isTableSeparator(lines[i + 1])
        ) {
            const headers = parseTableRow(trimmed);
            const bodyRows: string[][] = [];
            let j = i + 2;
            while (j < lines.length && lines[j].trim().startsWith('|')) {
                bodyRows.push(parseTableRow(lines[j]));
                j++;
            }

            nodes.push(
                <div
                    key={`tbl-${i}`}
                    className="my-2 overflow-hidden rounded-xl border border-border/70 bg-background/60 shadow-sm"
                >
                    <div className="overflow-x-auto">
                        <table className="w-full border-collapse text-left text-xs">
                            <thead>
                                <tr className="border-b border-border/70 bg-muted/60">
                                    {headers.map((h, hIdx) => (
                                        <th
                                            key={hIdx}
                                            className="px-3 py-2 text-[11px] font-semibold tracking-wide whitespace-nowrap text-foreground/80 uppercase"
                                        >
                                            {renderInlineMarkdown(h, false)}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border/50">
                                {bodyRows.map((row, rIdx) => (
                                    <tr
                                        key={rIdx}
                                        className="transition-colors even:bg-muted/20 hover:bg-muted/35"
                                    >
                                        {headers.map((_, cIdx) => (
                                            <td
                                                key={cIdx}
                                                className="px-3 py-2 align-top leading-relaxed text-foreground/90"
                                            >
                                                {renderInlineMarkdown(
                                                    row[cIdx] ?? '',
                                                    false,
                                                )}
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>,
            );
            i = j - 1;
            continue;
        }

        if (!isUser && /^-{3,}$/.test(trimmed)) {
            nodes.push(
                <hr key={`hr-${i}`} className="my-2.5 border-border/60" />,
            );
            continue;
        }

        const headingMatch = !isUser
            ? trimmed.match(/^(#{1,4})\s+(.+)$/)
            : null;
        if (headingMatch) {
            const level = headingMatch[1].length;
            nodes.push(
                <div
                    key={`h-${i}`}
                    className={`font-semibold text-foreground ${
                        level <= 2
                            ? 'mt-2 mb-1 text-sm'
                            : 'mt-1.5 mb-0.5 text-xs'
                    }`}
                >
                    {renderInlineMarkdown(headingMatch[2], false)}
                </div>,
            );
            continue;
        }

        const bulletMatch = !isUser
            ? line.match(/^(\s*)([-*•])\s+(.+)$/)
            : null;
        if (bulletMatch) {
            const indent = Math.min(
                4,
                Math.floor(bulletMatch[1].replace(/\t/g, '  ').length / 2),
            );
            nodes.push(
                <div
                    key={`li-${i}`}
                    style={{ paddingLeft: `${indent * 14}px` }}
                    className="flex items-start gap-2 leading-relaxed"
                >
                    <span
                        className={`mt-2 shrink-0 rounded-full ${
                            indent === 0
                                ? 'size-1.5 bg-primary/80'
                                : 'size-1 border border-muted-foreground/70 bg-transparent'
                        }`}
                    />
                    <div className="min-w-0 flex-1">
                        {renderInlineMarkdown(bulletMatch[3], false)}
                    </div>
                </div>,
            );
            continue;
        }

        const orderedMatch = !isUser
            ? line.match(/^(\s*)(\d+\.)\s+(.+)$/)
            : null;
        if (orderedMatch) {
            const indent = Math.min(
                4,
                Math.floor(orderedMatch[1].replace(/\t/g, '  ').length / 2),
            );
            nodes.push(
                <div
                    key={`ol-${i}`}
                    style={{ paddingLeft: `${indent * 14}px` }}
                    className="flex items-start gap-1.5 leading-relaxed"
                >
                    <span className="shrink-0 font-semibold text-primary/90 tabular-nums">
                        {orderedMatch[2]}
                    </span>
                    <div className="min-w-0 flex-1">
                        {renderInlineMarkdown(orderedMatch[3], false)}
                    </div>
                </div>,
            );
            continue;
        }

        nodes.push(
            <div
                key={`ln-${i}`}
                className={trimmed === '' ? 'h-2' : 'leading-relaxed'}
            >
                {renderInlineMarkdown(line, isUser)}
            </div>,
        );
    }

    return nodes;
}
