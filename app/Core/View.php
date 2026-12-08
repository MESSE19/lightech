<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Simple, fast PHP template renderer with layout support and auto-escaping helpers.
 */
final class View
{
    private static array $shared = [];

    public static function share(string $key, mixed $value): void
    {
        self::$shared[$key] = $value;
    }

    public static function render(string $template, array $data = [], ?string $layout = 'layouts/public'): string
    {
        $content = self::renderPartial($template, $data);
        if ($layout === null) {
            return $content;
        }
        return self::renderPartial($layout, array_merge($data, ['content' => $content]));
    }

    public static function renderPartial(string $template, array $data = []): string
    {
        $path = BASE_PATH . '/app/Views/' . ltrim($template, '/') . '.php';
        if (!is_file($path)) {
            throw new RuntimeException("View template not found: {$template}");
        }

        extract(array_merge(self::$shared, $data), EXTR_SKIP);
        ob_start();
        include $path;
        return (string)ob_get_clean();
    }
}
