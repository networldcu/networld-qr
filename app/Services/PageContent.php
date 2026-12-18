<?php
declare(strict_types=1);
namespace App\Services;

use DomainException;

final class PageContent
{
    public const THEMES = ['azul'=>'Azul', 'verde'=>'Verde', 'terracota'=>'Terracota', 'violeta'=>'Violeta'];
    public const MAX_SECTIONS = 8;
    public const MAX_BUTTONS = 12;

    public static function fromInput(array $input, ?string $logo = null): array
    {
        return [
            'title' => self::text($input['title'] ?? ''),
            'description' => self::text($input['description'] ?? ''),
            'theme' => self::text($input['theme'] ?? 'azul'),
            'logo' => $logo,
            'sections' => self::rows($input['sections'] ?? [], ['title', 'body'], self::MAX_SECTIONS),
            'buttons' => self::rows($input['buttons'] ?? [], ['label', 'url'], self::MAX_BUTTONS),
        ];
    }

    public static function validate(array $content): void
    {
        if ($content['title'] === '' || mb_strlen($content['title']) > 100 || mb_strlen($content['description']) > 500) {
            throw new DomainException('Añade un título de hasta 100 caracteres y una descripción de hasta 500.');
        }
        if (!isset(self::THEMES[$content['theme']])) {
            throw new DomainException('Elige un color válido para la página.');
        }
        foreach ($content['sections'] as $section) {
            if (mb_strlen($section['title']) > 100 || mb_strlen($section['body']) > 2000 ||
                ($section['title'] === '' || $section['body'] === '')) {
                throw new DomainException('Cada sección necesita un título de hasta 100 caracteres y un texto de hasta 2.000.');
            }
        }
        foreach ($content['buttons'] as $button) {
            if ($button['label'] === '' || mb_strlen($button['label']) > 80 || !self::validButtonUrl($button['url'])) {
                throw new DomainException('Cada botón necesita un texto de hasta 80 caracteres y un enlace web, correo o teléfono válido.');
            }
        }
    }

    private static function text(mixed $value): string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            throw new DomainException('Revisa los campos de texto de la página.');
        }
        return trim($value);
    }

    private static function rows(mixed $input, array $keys, int $limit): array
    {
        if (!is_array($input) || count($input) > $limit) {
            throw new DomainException('La página admite hasta 8 secciones y 12 botones.');
        }
        $rows = [];
        foreach ($input as $fields) {
            if (!is_array($fields)) throw new DomainException('Revisa las secciones y los botones.');
            $row = [];
            foreach ($keys as $key) {
                $row[$key] = self::text($fields[$key] ?? '');
            }
            if (implode('', $row) !== '') $rows[] = $row;
        }
        return $rows;
    }

    private static function validButtonUrl(string $url): bool
    {
        if (str_starts_with($url, 'mailto:')) return filter_var(substr($url, 7), FILTER_VALIDATE_EMAIL) !== false;
        if (str_starts_with($url, 'tel:')) return preg_match('/\Atel:\+?[0-9]{3,20}\z/', $url) === 1;

        try {
            ShortLinks::destination($url);
            return true;
        } catch (DomainException) {
            return false;
        }
    }
}
