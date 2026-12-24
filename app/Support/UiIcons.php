<?php

namespace App\Support;

/**
 * Interface icons (menu, top bar, buttons, messages): the same style as the inventory set in App\Support\Icons
 * (24×24 grid, stroke 1.75, round caps, no fill, current text colour), but kept apart so they are not offered
 * as category icons and not exported for the bot. Render with <x-icon name="dashboard" />.
 */
class UiIcons
{
    /** name => inner SVG markup. */
    public static function all(): array
    {
        return [
            'dashboard' => '<rect x="3" y="3" width="8" height="9" rx="1.5"/><rect x="13" y="3" width="8" height="5" rx="1.5"/><rect x="13" y="12" width="8" height="9" rx="1.5"/><rect x="3" y="16" width="8" height="5" rx="1.5"/>',
            'devices' => '<rect x="2.5" y="4" width="13" height="10" rx="1.5"/><path d="M6.5 18h5M9 14v4"/><rect x="17" y="9" width="4.5" height="10" rx="1"/>',
            'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.6-3.6 3.2-5.5 6.5-5.5s5.9 1.9 6.5 5.5"/><path d="M16 4.8a3.5 3.5 0 0 1 0 6.4M18.5 14.9c1.7.8 2.7 2.4 3 5.1"/>',
            'list' => '<path d="M8 6h13M8 12h13M8 18h13M3.5 6h.01M3.5 12h.01M3.5 18h.01"/>',
            'hash' => '<path d="M5 9h14M5 15h14M10 4 8 20M16 4l-2 16"/>',
            'download' => '<path d="M12 3v11m0 0-4-4m4 4 4-4"/><path d="M4 15v3a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-3"/>',
            'upload' => '<path d="M12 14V3m0 0-4 4m4-4 4 4"/><path d="M4 15v3a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-3"/>',
            'adjust' => '<rect x="3" y="3" width="18" height="18" rx="2.5"/><path d="M8 9h8M12 5.5v7M8 16.5h8"/>',
            'handover' => '<path d="M4 8h14m0 0-3.5-3.5M18 8l-3.5 3.5M20 16H6m0 0 3.5-3.5M6 16l3.5 3.5"/>',
            'checklist' => '<path d="m3.5 6 1.5 1.5L8 4.5M3.5 12.5 5 14l3-3M3.5 19 5 20.5l3-3M12 6h9M12 12.5h9M12 19h9"/>',
            'history' => '<path d="M3.5 12a8.5 8.5 0 1 0 2.6-6.1L3.5 8.5"/><path d="M3.5 4v4.5H8"/><path d="M12 7.5V12l3 2"/>',
            'ticket' => '<path d="M4 5h16a1 1 0 0 1 1 1v3a3 3 0 0 0 0 6v3a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1v-3a3 3 0 0 0 0-6V6a1 1 0 0 1 1-1z"/><path d="M14 5v2.5M14 11v2M14 16.5V19"/>',
            'file-text' => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/>',
            'contract' => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/><path d="m9 15 2 2 4-4"/>',
            'tender' => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V3h6v1M9 10h6M9 14h6M9 18h3"/>',
            'send' => '<path d="M21 3 10 14"/><path d="M21 3 14.5 21 10 14 3 9.5z"/>',
            'cart' => '<path d="M3 4h2.5l2.2 11h10.6L20.5 7H6.6"/><circle cx="9" cy="19" r="1.5"/><circle cx="17" cy="19" r="1.5"/>',
            'settings' => '<circle cx="12" cy="12" r="3"/><path d="M12 2.5v3M12 18.5v3M2.5 12h3M18.5 12h3M5.3 5.3l2.1 2.1M16.6 16.6l2.1 2.1M5.3 18.7l2.1-2.1M16.6 7.4l2.1-2.1"/>',
            'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3.5 7 8.5 6 8.5-6"/>',
            'logout' => '<path d="M9 4H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h3"/><path d="m15 8 4 4-4 4M19 12H9"/>',
            'search' => '<circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/>',
            'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
            'plus' => '<path d="M12 5v14M5 12h14"/>',
            'alert' => '<path d="M12 3.5 2.5 20h19z"/><path d="M12 10v4.5M12 17.5h.01"/>',
            'check-circle' => '<circle cx="12" cy="12" r="9"/><path d="m8 12.5 2.5 2.5L16 9.5"/>',
            'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5.5M12 7.5h.01"/>',
            'inbox' => '<path d="M3 13h5l1.5 3h5L16 13h5"/><path d="M5.5 5h13L21 13v5a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1v-5z"/>',
            'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3.5 2"/>',
            'arrow-left' => '<path d="M19 12H5m0 0 6-6m-6 6 6 6"/>',
            'x' => '<path d="m6 6 12 12M18 6 6 18"/>',
            'check' => '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
            'undo' => '<path d="M4 9h10a5.500 5.500 0 0 1 0 11H8"/><path d="M4 9l4-4M4 9l4 4"/>',
            'chevron-right' => '<path d="m9 5 7 7-7 7"/>',
            'languages' => '<path d="M3 5h10M8 3v2M5 5c.5 3.5 3 6.500 6.500 8M11 5c-.6 3.500-3.400 6.600-7.500 8.500"/><path d="m12.500 21 4.250-10L21 21M14 17.500h5.500"/>',
        ];
    }
}
