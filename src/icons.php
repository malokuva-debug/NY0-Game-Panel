<?php
declare(strict_types=1);
// All icons live here: UI line icons, the generic glyphs used on game tiles, and the generated tile image itself.

const ICON_PATHS = [
        'dashboard' => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
        'server' => '<rect x="3" y="3" width="18" height="7" rx="2"/><rect x="3" y="14" width="18" height="7" rx="2"/><path d="M7 6.5h.01M7 17.5h.01"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.6-3.6 3.2-5.5 6.5-5.5s5.9 1.9 6.5 5.5"/><path d="M16 4.6a3.5 3.5 0 0 1 0 6.8M18 14.8c2 .7 3.2 2.4 3.5 5.2"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c.8-4 4-6 8-6s7.2 2 8 6"/>',
        'activity' => '<path d="M3 12h4l3-8 4 16 3-8h4"/>',
        'settings' => '<path d="M4 6h9M17 6h3M4 12h3M11 12h9M4 18h11M19 18h1"/><circle cx="15" cy="6" r="2"/><circle cx="9" cy="12" r="2"/><circle cx="17" cy="18" r="2"/>',
        'logout' => '<path d="M9 4H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h4M16 8l4 4-4 4M20 12H9"/>',
        'play' => '<path d="M7 4.5v15l12-7.5z"/>',
        'stop' => '<rect x="6" y="6" width="12" height="12" rx="1.5"/>',
        'refresh' => '<path d="M20 11a8 8 0 1 0-2.3 5.7M20 4v7h-7"/>',
        'trash' => '<path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/>',
        'cpu' => '<rect x="6" y="6" width="12" height="12" rx="2"/><path d="M9 2v4M15 2v4M9 18v4M15 18v4M2 9h4M2 15h4M18 9h4M18 15h4"/>',
        'ram' => '<rect x="2" y="7" width="20" height="10" rx="1.5"/><path d="M6 17v3M10 17v3M14 17v3M18 17v3M6 11v2M10 11v2M14 11v2M18 11v2"/>',
        'db' => '<ellipse cx="12" cy="6" rx="8" ry="3"/><path d="M4 6v6c0 1.7 3.6 3 8 3s8-1.3 8-3V6M4 12v6c0 1.7 3.6 3 8 3s8-1.3 8-3v-6"/>',
        'globe' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'moon' => '<path d="M20 14.5A8 8 0 0 1 9.5 4 8 8 0 1 0 20 14.5z"/>',
        'check' => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
        'x' => '<path d="M6 6l12 12M18 6L6 18"/>',
        'arrow' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'copy' => '<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/>',
        'warn' => '<path d="M12 3l10 18H2L12 3zM12 10v5M12 18h.01"/>',
        'cube' => '<path d="M12 3l8 4.5v9L12 21l-8-4.5v-9L12 3z"/><path d="M12 12l8-4.5M12 12v9M12 12L4 7.5"/>',
        'crosshair' => '<circle cx="12" cy="12" r="8"/><path d="M12 2v5M12 17v5M2 12h5M17 12h5"/>',
        'shield' => '<path d="M12 3l8 3v6c0 4.5-3.2 7.8-8 9-4.8-1.2-8-4.5-8-9V6l8-3z"/>',
        'skull' => '<path d="M12 3a7 7 0 0 0-7 7c0 2.3 1.1 3.6 2.5 4.6V18h9v-3.4C18 13.6 19 12.3 19 10a7 7 0 0 0-7-7z"/><circle cx="9.5" cy="11" r="1.3"/><circle cx="14.5" cy="11" r="1.3"/><path d="M10 18v2M14 18v2"/>',
        'wrench' => '<path d="M14.7 6.3a4 4 0 0 0-5.4 5L3 17.6 6.4 21l6.3-6.3a4 4 0 0 0 5-5.4l-2.6 2.6-2.4-.6-.6-2.4 2.6-2.6z"/>',
        'gear' => '<circle cx="12" cy="12" r="3.2"/><path d="M12 2.5v3M12 18.5v3M2.5 12h3M18.5 12h3M5.3 5.3l2.1 2.1M16.6 16.6l2.1 2.1M18.7 5.3l-2.1 2.1M7.4 16.6l-2.1 2.1"/>',
        'axe' => '<path d="M13 4l7 7-3.5 3.5L9.5 7.5 13 4z"/><path d="M14 11L4 21"/>',
        'mountain' => '<path d="M3 20l6-11 4 6 2-3 6 8H3z"/>',
        'ball' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><circle cx="12" cy="12" r="2.6"/>',
        'person' => '<circle cx="12" cy="7" r="3.5"/><path d="M5 21c1-4.5 3.7-6.5 7-6.5s6 2 7 6.5"/>',
        'factory' => '<path d="M3 20V10l6 4v-4l6 4V6h3v14H3z"/>',
        'network' => '<circle cx="12" cy="12" r="2"/><circle cx="5" cy="6" r="2"/><circle cx="19" cy="6" r="2"/><circle cx="12" cy="20" r="2"/><path d="M6.5 7.5l4 3M17.5 7.5l-4 3M12 14v4"/>',
        'terminal' => '<path d="M4 6l6 6-6 6M12 18h8"/>',
        'puzzle' => '<path d="M10 4a2 2 0 1 1 4 0v2h4v4h-2a2 2 0 1 0 0 4h2v4h-4v-2a2 2 0 1 0-4 0v2H6v-4h2a2 2 0 1 0 0-4H6V6h4V4z"/>',
        'map' => '<path d="M3 6l6-2 6 2 6-2v14l-6 2-6-2-6 2V6zM9 4v14M15 6v14"/>',
        'download' => '<path d="M12 4v11M7 11l5 5 5-5M5 20h14"/>',
        'search' => '<circle cx="11" cy="11" r="6.5"/><path d="M16 16l5 5"/>',
        'chart' => '<path d="M4 20V4M4 20h16M8 16v-5M12 16V8M16 16v-8"/>',
        'folder' => '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7z"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2M5 5l1.5 1.5M17.5 17.5L19 19M19 5l-1.5 1.5M6.5 17.5L5 19"/>',
        'image' => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="1.8"/><path d="M4 18l5-5 4 4 3-3 4 4"/>'
];

function icon(string $n, int $s = 18): string {
    return '<svg class="ico" width="' . $s . '" height="' . $s . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . (ICON_PATHS[$n] ?? '') . '</svg>';
}

function shade_hex(string $hex, float $f): string {   // f < 0 darkens, f > 0 lightens
    $n = hexdec(ltrim($hex, '#')); $o = '#';
    foreach ([16, 8, 0] as $sh) { $c = ($n >> $sh) & 255; $c = (int)round($f < 0 ? $c * (1 + $f) : $c + (255 - $c) * $f); $o .= sprintf('%02x', max(0, min(255, $c))); }
    return $o;
}

/**
 * The tile shown for a game: its tint plus a generic glyph. These are our own neutral symbols, not publisher logos -
 * to use official artwork, upload an image per game in Settings > Game icons (it replaces this tile everywhere).
 */
function game_icon_svg(string $id): string {
    $g = GAMES[$id] ?? ['color' => '#6b7280', 'glyph' => 'server'];
    $c = preg_match('/^#[0-9a-f]{6}$/i', $g['color']) ? $g['color'] : '#6b7280';
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="' . shade_hex($c, .18) . '"/><stop offset="1" stop-color="' . shade_hex($c, -.38) . '"/></linearGradient></defs>'
        . '<rect width="64" height="64" rx="15" fill="url(#g)"/><rect x=".75" y=".75" width="62.5" height="62.5" rx="14.25" fill="none" stroke="#fff" stroke-opacity=".16" stroke-width="1.5"/>'
        . '<g transform="translate(14 14) scale(1.5)" fill="none" stroke="#fff" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">' . (ICON_PATHS[$g['glyph']] ?? ICON_PATHS['server']) . '</g></svg>';
}

/** Path of an uploaded icon for this game, if any. */
function game_icon_upload(string $id): ?string {
    foreach (['png', 'webp', 'jpg'] as $ext) { $f = NY0_DATA . "/icons/$id.$ext"; if (is_file($f)) return $f; }
    return null;
}
function game_img(string $id, int $size = 38): string {
    $up = game_icon_upload($id);
    return '<img class="gicon" src="/game-icon/' . h($id) . '?v=' . ($up ? filemtime($up) : 1) . '" width="' . $size . '" height="' . $size . '" alt="" loading="lazy">';
}
