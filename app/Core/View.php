<?php
declare(strict_types=1);

namespace App\Core;

/** Plain PHP templates in app/Views. Always escape with e(). */
final class View
{
    public static function e(mixed $v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** @param array<string,mixed> $data */
    public static function render(string $view, array $data = [], string $layout = 'layout'): string
    {
        $content = self::partial($view, $data);
        if ($layout === '') {
            return $content;
        }
        return self::partial($layout, $data + ['content' => self::tables($content), 'title' => $data['title'] ?? 'Care Core']);
    }

    /**
     * Every table sits in a box that scrolls sideways on its own, so a wide table never pushes a phone's page sideways, and that box can be reached
     * and scrolled with the keyboard and says what it is (its caption, or the heading above it). Done here, once, so no page can forget.
     * A table already inside a .tablewrap keeps its box and gains the same reach and name.
     */
    public static function tables(string $html): string
    {
        if (!str_contains($html, '<table')) {
            return $html;
        }
        $used = [];
        return (string) preg_replace_callback('~(<div class="tablewrap">\s*)?(<table\b[^>]*>.*?</table>)~s', static function (array $m) use ($html, &$used): string {
            $name = '';
            if (preg_match('~<caption[^>]*>(.*?)</caption>~s', $m[2][0], $c)) {
                $name = trim(html_entity_decode(strip_tags($c[1]), ENT_QUOTES, 'UTF-8'));
            }
            if ($name === '' && preg_match_all('~<h[1-4][^>]*>(.*?)</h[1-4]>~s', substr($html, 0, $m[0][1]), $h)) {
                $name = trim(html_entity_decode(strip_tags((string) end($h[1])), ENT_QUOTES, 'UTF-8'));
            }
            $name = $name === '' ? 'Table' : 'Table: ' . mb_substr((string) preg_replace('/\s+/', ' ', $name), 0, 80);
            $used[$name] = ($used[$name] ?? 0) + 1;
            if ($used[$name] > 1) {
                $name .= ' (' . $used[$name] . ')';
            }
            $attr = ' tabindex="0" role="region" aria-label="' . self::e($name) . '">';
            return $m[1][0] !== '' && $m[1][1] >= 0
                ? '<div class="tablewrap"' . $attr . $m[2][0]
                : '<div class="tablescroll"' . $attr . $m[2][0] . '</div>';
        }, $html, -1, $n, PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);
    }

    /** @param array<string,mixed> $data */
    public static function partial(string $view, array $data = []): string
    {
        $file = ROOT_PATH . '/app/Views/' . $view . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException("View not found: $view");
        }
        extract($data, EXTR_SKIP);
        ob_start();
        include $file;
        return (string) ob_get_clean();
    }

    /** "12 Mar 2026". Takes a plain date, or a saved UTC time, which is shown as the UK date it fell on. */
    public static function date(?string $d, string $empty = '—'): string
    {
        return $d ? date('j M Y', self::stamp($d)) : $empty;
    }

    /** A saved UTC time in UK time: "12 Mar 2026 14:05". (Interview times are typed in and stored as UK time: do not use this for them.) */
    public static function dateTime(?string $utc, string $empty = '—'): string
    {
        return $utc ? date('j M Y H:i', self::stamp($utc)) : $empty;
    }

    /** Saved times ("2026-06-14 23:30:00", with no zone) are UTC. Anything else is read as it says. */
    private static function stamp(string $d): int
    {
        return (int) strtotime(preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2}(\.\d+)?)?$/', $d) ? $d . ' UTC' : $d);
    }
}
