<?php

namespace App\Support;

/**
 * Ventory inventory icon set: line icons on a 24×24 grid, drawn with the
 * current text colour (stroke="currentColor"), so they follow the theme.
 *
 * Use in Blade: <x-icon name="cash-register" /> (optional: size, class, title).
 * Static SVG files: public/icons/inventory/*.svg (php artisan icons:export).
 */
class Icons
{
    /** SVG attributes shared by every icon. */
    public const ATTRIBUTES = 'viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"';

    /** name => inner SVG markup, grouped: POS, computers and office, stock, service, places. */
    public static function all(): array
    {
        return [
            // POS and retail equipment
            'cash-register' => '<rect x="3" y="12" width="18" height="8" rx="1.5"/><path d="M6 12V8h12v4"/><rect x="8" y="3" width="8" height="5" rx="1"/><path d="M7 16h2m2 0h2m2 0h2"/>',
            'pos-terminal' => '<rect x="6" y="2.5" width="12" height="19" rx="2"/><rect x="8.5" y="5" width="7" height="5" rx=".5"/><path d="M9 13h.01M12 13h.01M15 13h.01M9 16h.01M12 16h.01M15 16h.01M9.5 19h5"/>',
            'barcode-scanner' => '<path d="M4 4h12a2 2 0 0 1 2 2v3H4z"/><path d="M8 9 6 20h4l2-11"/><path d="M18.5 5h2.5M18.5 8h2.5"/>',
            'scale' => '<rect x="3" y="13" width="18" height="7" rx="1.5"/><path d="M5 9h14l-1 4H6z"/><rect x="9" y="15" width="6" height="2.5" rx=".5"/>',
            'label-printer' => '<rect x="3" y="6" width="18" height="10" rx="2"/><path d="M7 16v5h10v-5"/><path d="M9.5 18.5h5"/><path d="M17 10h.01"/>',
            'receipt-printer' => '<rect x="4" y="9" width="16" height="9" rx="2"/><path d="M8 9V3h8v6"/><path d="M10 5.5h4"/><path d="M8 18v3l2-1 2 1 2-1 2 1v-3"/>',
            'data-terminal' => '<rect x="6" y="3" width="12" height="18" rx="2"/><rect x="8.5" y="5.5" width="7" height="6" rx=".5"/><path d="M9 15h6M9 18h6"/><path d="M10 3V1.5h4V3"/>',
            'cash-drawer' => '<path d="M3 10h18v9H3z"/><path d="m5 10 1-4h12l1 4"/><path d="M10 14.5h4"/>',
            'customer-display' => '<rect x="5" y="3" width="14" height="9" rx="1.5"/><path d="M12 12v6M8 21h8M9 7.5h6"/>',
            'refrigerator' => '<rect x="5" y="2.5" width="14" height="19" rx="2"/><path d="M5 9h14M8 5.5v1M8 12v3"/>',
            'paper-roll' => '<circle cx="9" cy="12" r="6"/><circle cx="9" cy="12" r="2"/><path d="M9 6h11v12H9"/>',

            // Computers, office and network
            'computer' => '<rect x="2" y="4" width="13" height="10" rx="1.5"/><path d="M6 18h5M8.5 14v4"/><rect x="17" y="4" width="5" height="16" rx="1"/><path d="M19.5 8h.01"/>',
            'laptop' => '<rect x="4" y="5" width="16" height="10" rx="1.5"/><path d="M2 19h20l-2-4H4z"/>',
            'monitor' => '<rect x="2.5" y="3.5" width="19" height="13" rx="1.5"/><path d="M8 20.5h8M12 16.5v4"/>',
            'tv' => '<rect x="2.5" y="6.5" width="19" height="12" rx="1.5"/><path d="M8.5 2.5 12 6l3.5-3.5M7 21.5h10"/>',
            'air-conditioner' => '<rect x="2.5" y="4" width="19" height="8.5" rx="1.5"/><path d="M6 9.5h12M8 15.5c.8 1-.8 2.5 0 3.5M12 15.5c.8 1-.8 2.5 0 3.5M16 15.5c.8 1-.8 2.5 0 3.5"/>',
            'heater' => '<rect x="3" y="5" width="18" height="13" rx="2"/><path d="M7 8v7M10.5 8v7M14 8v7M17.5 8v7M6 18v2M18 18v2"/>',
            'radio' => '<path d="M9 7V2.5"/><rect x="6.5" y="7" width="11" height="14.5" rx="2"/><rect x="9" y="9.5" width="6" height="4" rx="0.5"/><path d="M9.5 16.5h5M9.5 19h5"/>',
            'security-gate' => '<rect x="3" y="3" width="4" height="18" rx="1.5"/><rect x="17" y="3" width="4" height="18" rx="1.5"/><path d="M10 9.5c1.2-1 2.8-1 4 0M9 7c1.8-1.6 4.2-1.6 6 0M3 21h4M17 21h4"/>',
            'shelf' => '<path d="M4 2.5v19M20 2.5v19M4 8h16M4 14h16M4 20h16"/><rect x="6.5" y="4.5" width="3" height="3.5" rx="0.5"/><rect x="11" y="10.5" width="4" height="3.5" rx="0.5"/><rect x="7" y="16.5" width="3" height="3.5" rx="0.5"/>',
            'checkout' => '<path d="M2.5 12h19v8.5h-19zM2.5 16h19"/><rect x="14" y="5" width="6" height="4.5" rx="1"/><path d="M17 9.5V12M5 12V9h4v3"/>',
            'oven' => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 8h18"/><rect x="6.5" y="11" width="11" height="7" rx="1"/><path d="M7 5.5h.01M10 5.5h.01M17 5.5h-3"/>',
            'coffee-machine' => '<path d="M5 3h14v4H5zM6 7v14h12V7"/><path d="M9 10h6v2l-1 1h-4l-1-1z"/><path d="M9.5 15h5v3.5h-5zM14.5 16h1.5v1.5h-1.5"/>',
            'water-heater' => '<rect x="6" y="2.5" width="12" height="16" rx="6"/><path d="M12 7.5c1.5 1.8 1.5 3.2 0 4.5-1.5-1.3-1.5-2.7 0-4.5zM9.5 18.5v3M14.5 18.5v3"/>',
            'meat-grinder' => '<path d="M8 3h6l-1 5H9z"/><rect x="5" y="8" width="12" height="6" rx="2"/><path d="M17 11h3M20 9v4M8 14v5h6v-5M6 21h10"/>',
            'bone-saw' => '<rect x="4" y="2.5" width="16" height="6" rx="1.5"/><path d="M12 8.5v6M4 14.5h16v3H4zM7 17.5v4M17 17.5v4"/><path d="M10.5 10l3 1.5-3 1.5"/>',
            'ice-maker' => '<rect x="4" y="2.5" width="16" height="19" rx="2"/><path d="M4 9.5h16M7 6h4"/><rect x="7.5" y="12.5" width="3.5" height="3.5" rx="0.5" transform="rotate(-10 9.25 14.25)"/><rect x="12.5" y="14" width="3.5" height="3.5" rx="0.5" transform="rotate(12 14.25 15.75)"/>',
            'blender' => '<path d="M7 2.5h10l-1.5 11h-7z"/><path d="M9 6.5h4M10 13.5l-.5 2.5h5l-.5-2.5"/><rect x="6.5" y="16" width="11" height="5.5" rx="1.5"/><path d="M12 18.5h.01"/>',
            'juicer' => '<path d="M5 9h14M6 9a6 6 0 0 0 12 0"/><path d="M12 9V4M9 4h6"/><path d="M12 15v2"/><path d="M8.5 17h7l-1 4.5h-5z"/>',
            'deactivator' => '<rect x="3" y="12" width="18" height="8" rx="2"/><path d="M7 12V9.5a5 5 0 0 1 10 0V12"/><path d="M9.5 9.5a2.5 2.5 0 0 1 5 0M12 15.5h.01"/>',
            'desk-phone' => '<path d="M5 3.5h3v15H5zM8 6h11a1.5 1.5 0 0 1 1.5 1.5v12A1.5 1.5 0 0 1 19 21H6.5A1.5 1.5 0 0 1 5 19.5v-1"/><rect x="11" y="8.5" width="7" height="3" rx="0.5"/><path d="M11.5 14.5h.01M14.5 14.5h.01M17.5 14.5h.01M11.5 17.5h.01M14.5 17.5h.01M17.5 17.5h.01"/>',
            'printer' => '<path d="M7 8V3h10v5"/><rect x="3" y="8" width="18" height="9" rx="2"/><path d="M7 14h10v7H7z"/><path d="M17 11h.01"/>',
            'keyboard' => '<rect x="2" y="6" width="20" height="12" rx="2"/><path d="M6 10h.01M10 10h.01M14 10h.01M18 10h.01M6 14h.01M18 14h.01M9 14h6"/>',
            'smartphone' => '<rect x="7" y="2.5" width="10" height="19" rx="2"/><path d="M11 18.5h2"/>',
            'tablet' => '<rect x="4" y="2.5" width="16" height="19" rx="2"/><path d="M11 18.5h2"/>',
            'router' => '<rect x="3" y="13" width="18" height="7" rx="1.5"/><path d="M7 16.5h.01M10 16.5h.01"/><path d="M15 13V9"/><path d="M12 7a4 4 0 0 1 6 0"/><path d="M9.5 4.5a7.5 7.5 0 0 1 11 0"/>',
            'server' => '<rect x="4" y="3" width="16" height="7" rx="1.5"/><rect x="4" y="14" width="16" height="7" rx="1.5"/><path d="M8 6.5h.01M8 17.5h.01M12 6.5h4M12 17.5h4"/>',
            'ups' => '<rect x="2" y="7" width="18" height="10" rx="2"/><path d="M22 11v2"/><path d="m11 9-2 3h4l-2 3"/>',
            'cable' => '<path d="M9 2v4M15 2v4"/><path d="M7 6h10v4a5 5 0 0 1-10 0z"/><path d="M12 15v3a3 3 0 0 0 3 3h3"/>',
            'cctv' => '<path d="m3 7 13-3 2 6-13 3z"/><path d="m18 9.5 3-1v4l-3-.5"/><path d="M7 12.5V17H3"/>',
            'office' => '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"/><path d="M3 13h18"/>',

            // Stock and labels
            'warehouse' => '<path d="M3 21V9l9-5 9 5v12"/><path d="M7 21v-8h10v8"/><path d="M7 17h10"/>',
            'box' => '<path d="m21 8-9-5-9 5v8l9 5 9-5z"/><path d="m3 8 9 5 9-5"/><path d="M12 13v8"/>',
            'stock' => '<rect x="3" y="12" width="8" height="8" rx="1"/><rect x="13" y="12" width="8" height="8" rx="1"/><rect x="8" y="4" width="8" height="8" rx="1"/>',
            'barcode' => '<path d="M3 5v14M6 5v14M9.5 5v14M12 5v14M15.5 5v14M18 5v14M21 5v14"/>',
            'qr-code' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3zM20.5 14v.01M14 20.5h.01M17.5 20.5H21v-3"/>',
            'tag' => '<path d="M3 12V4a1 1 0 0 1 1-1h8l9 9-9 9z"/><circle cx="7.5" cy="7.5" r="1.5"/>',
            'truck' => '<path d="M2 6h12v10H2z"/><path d="M14 10h4l3 3v3h-7"/><circle cx="6" cy="18" r="2"/><circle cx="17" cy="18" r="2"/>',
            'transfer' => '<path d="M4 8h15l-3.5-3.5M20 16H5l3.5 3.5"/>',

            // Service and maintenance
            'wrench' => '<path d="M15 4a5 5 0 0 0-4.6 6.9L4 17.3V20h2.7l6.4-6.4A5 5 0 0 0 20 9l-3 1-3-3 1-3z"/>',
            'spare-part' => '<circle cx="12" cy="12" r="3"/><circle cx="12" cy="12" r="7"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9 7 7M17 17l2.1 2.1M4.9 19.1 7 17M17 7l2.1-2.1"/>',
            'maintenance' => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 2.5h6v3H9z"/><path d="m9 13 2 2 4-4"/>',

            // Places and people
            'building' => '<rect x="4" y="3" width="16" height="18" rx="1"/><path d="M8 7h2M14 7h2M8 11h2M14 11h2M8 15h2M14 15h2M10 21v-3h4v3"/>',
            'room' => '<path d="M5 21V4a1 1 0 0 1 1-1h12a1 1 0 0 1 1 1v17"/><path d="M3 21h18"/><path d="M15 12h.01"/>',
            'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
            'globe' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3a14 14 0 0 1 0 18 14 14 0 0 1 0-18"/>',
            'map' => '<path d="m3 6 6-2 6 2 6-2v14l-6 2-6-2-6 2z"/><path d="M9 4v14M15 6v14"/>',
            'help' => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .8-1 1.5v.7"/><path d="M12 17h.01"/>',
            'map-pin' => '<path d="M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>',
        ];
    }

    /** A complete SVG document for one icon. */
    public static function svg(string $name, int $size = 24, string $extra = ''): string
    {
        $inner = self::all()[$name] ?? UiIcons::all()[$name] ?? self::all()['box']; // interface icons are a separate set

        return '<svg xmlns="http://www.w3.org/2000/svg" width="'.$size.'" height="'.$size.'" '.self::ATTRIBUTES.($extra ? ' '.$extra : '').'>'.$inner.'</svg>';
    }
}
