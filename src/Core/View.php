<?php
declare(strict_types=1);

namespace Sam\Core;

final class View
{
    /**
     * Renders templates/<name>.php inside templates/layout.php.
     * Templates must print user data only through e().
     */
    public static function render(string $name, array $data = [], ?string $layout = 'layout'): string
    {
        $content = self::capture($name, $data);
        if ($layout === null) {
            return $content;
        }
        return self::capture($layout, $data + ['content' => $content]);
    }

    public static function partial(string $name, array $data = []): string
    {
        return self::capture('partials/' . $name, $data);
    }

    private static function capture(string $name, array $data): string
    {
        $file = BASE_PATH . '/templates/' . $name . '.php';
        if (!preg_match('#^[a-z0-9_/\-]+$#', $name) || !is_file($file)) {
            throw new \LogicException("Template not found: $name");
        }
        extract($data, EXTR_SKIP);
        ob_start();
        try {
            require $file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }
}
