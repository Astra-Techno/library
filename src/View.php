<?php

declare(strict_types=1);

namespace Library;

/** Renders PHP templates from views/, wrapped in views/layout.php. */
final class View
{
    /** @param array<string, mixed> $vars */
    public static function render(string $template, array $vars = [], ?string $layout = 'layout'): string
    {
        $content = self::partial($template, $vars);
        if ($layout === null) {
            return $content;
        }
        return self::partial($layout, $vars + ['content' => $content]);
    }

    /** @param array<string, mixed> $vars */
    public static function partial(string $template, array $vars = []): string
    {
        $file = APP_ROOT . '/views/' . $template . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException("View not found: $template");
        }
        $app = App::instance();
        $vars += [
            'app' => $app,
            'lib' => $app->lib(),
            'settings' => $app->settings(),
            'brand' => $app->brand(),
            'me' => $app->auth()->user(),
            'meMember' => $app->auth()->member(),
            'area' => 'staff',
        ];
        extract($vars, EXTR_SKIP);
        ob_start();
        try {
            include $file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }
}
