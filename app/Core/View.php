<?php
declare(strict_types=1);
namespace App\Core;

final class View
{
    public static function help(string $description, string $label = 'Ayuda'): string
    {
        static $counter = 0;
        $id = 'admin-help-' . ++$counter;
        return '<span class="admin-help"><button class="admin-help-button" type="button" aria-label="' . Security::e($label)
            . '" aria-describedby="' . $id . '">' . self::icon('help') . '</button><span class="admin-help-tooltip" id="'
            . $id . '" role="tooltip" hidden>' . Security::e($description) . '</span></span>';
    }

    public static function render(string $view, array $data = []): void
    {
        $file = dirname(__DIR__, 2) . '/resources/views/' . $view . '.php';
        if (!is_file($file)) { http_response_code(500); exit('Vista no encontrada.'); }
        $view = $view;
        extract($data, EXTR_SKIP);
        require dirname(__DIR__, 2) . '/resources/views/layout.php';
    }

    public static function icon(string $name): string
    {
        $shape = match ($name) {
            'dashboard' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
            'qr' => '<path d="M3 3h6v6H3zM15 3h6v6h-6zM3 15h6v6H3zM15 15h3v3h-3zM21 15v6M15 21h3"/><path d="M6 6h.01m12 0h.01M6 18h.01"/>',
            'link' => '<path d="M10 13a4 4 0 0 0 6 .5l4-4a4 4 0 0 0-5.7-5.7L12 6m0 12-2.3 2.2A4 4 0 0 1 4 14.5l4-4a4 4 0 0 1 6 .5"/>',
            'page' => '<path d="M13 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V10z"/><path d="M13 3v7h7M8 14h8m-8 3h6"/>',
            'campaign' => '<path d="M3 10v4a2 2 0 0 0 2 2h4l10 4V4L9 8H5a2 2 0 0 0-2 2zm6-2v8m-3 0 2 5h3l-2-5m13-6v4"/>',
            'chart' => '<path d="M3 4v16h18M8 15v-3m5 3V8m5 7V5"/>',
            'user' => '<circle cx="12" cy="7" r="4"/><path d="M4 21v-2a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v2"/>',
            'users' => '<path d="M2 21v-2a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5v2m2-8a4 4 0 0 1 4 4v4m-5-18a4 4 0 0 1 0 8"/><circle cx="9" cy="7" r="4"/>',
            'help' => '<circle cx="12" cy="12" r="9"/><path d="M9 9a3 3 0 1 1 5 2.2c-1.4.9-2 1.3-2 2.8m0 3h.01"/>',
            'settings' => '<circle cx="12" cy="12" r="3"/><path d="m10 3-1 3-3 1-3 3 2 2-2 2 3 3 3 1 1 3h4l1-3 3-1 3-3-2-2 2-2-3-3-3-1-1-3z"/>',
            'exit' => '<path d="M10 4H5v16h5m4-12 4 4-4 4m-4-4h11"/>',
            'login' => '<path d="M14 4h5v16h-5M8 8l4 4-4 4m-5-4h13"/>',
            'globe' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c-5 6-5 12 0 18 5-6 5-12 0-18z"/>',
            'layers' => '<path d="m12 3 9 5-9 5-9-5zm-9 9 9 5 9-5M3 16l9 5 9-5"/>',
            'swap' => '<path d="M4 8h16m-4-4 4 4-4 4m4 4H4m4-4-4 4 4 4"/>',
            'plan' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18m-14 5h4"/>',
            'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
            'history' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
            'list' => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
            'shield' => '<path d="M12 22c4.5-2 8-5.7 8-10V5l-8-3-8 3v7c0 4.3 3.5 8 8 10z"/><path d="m9 12 2 2 4-4"/>',
            'phone' => '<rect x="6" y="2" width="12" height="20" rx="2"/><path d="M11 18h2"/>',
            'download' => '<path d="M12 3v12m-4-4 4 4 4-4M4 16v5h16v-5"/>',
            'plus' => '<path d="M12 5v14M5 12h14"/>',
            'check' => '<path d="m5 12 4 4L19 6"/>',
            'trash' => '<path d="M4 6h16m-13 0 1 14h8l1-14M9 6V3h6v3m-5 4v5m4-5v5"/>',
            'copy' => '<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/>',
            'edit' => '<path d="m4 20 1-4 11-11a2 2 0 1 1 3 3L8 19zm10-13 3 3"/>',
            'spark' => '<path d="m12 3 2.5 6.5L21 12l-6.5 2.5L12 21l-2.5-6.5L3 12l6.5-2.5z"/>',
            'filter' => '<path d="M4 5h16l-6 7v6l-4 2v-8z"/>',
            default => '',
        };
        if ($shape === '') return '';
        return '<svg class="ui-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"'
            . ' stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
            . $shape . '</svg>';
    }
}
