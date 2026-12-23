/**
 * Customer pages in Bangla. The English text is the key, in Vue as in PHP's
 * __(), and both use lang/bn/customer.php: app.blade.php puts the words in the
 * page. The server picks the language (SetLocale); changing it reloads the page.
 *
 * shortcut: server-side rendering has no page to read, so it sends English and
 * the browser swaps it; pass the words as a prop before turning SSR on.
 */
const page = typeof document === 'undefined' ? null : document;

const words = JSON.parse(
    page?.getElementById('words')?.textContent ?? '{}',
) as Record<string, string>;

export const locale = (): string => page?.documentElement.lang ?? 'en';

/** t('Paid :date', { date }) */
export function t(
    text: string,
    values: Record<string, string | number> = {},
): string {
    return (words[text] ?? text).replace(/:(\w+)/g, (match, key: string) =>
        key in values ? String(values[key]) : match,
    );
}
