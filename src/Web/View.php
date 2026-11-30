<?php
declare(strict_types=1);

namespace Cis\Web;

use Cis\Core\Lang;

final class View
{
    public static function render(string $template, array $data = [], string $title = ''): string
    {
        $lang = 'en';
        $e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES);
        $t = static fn (string $key, array $vars = []): string => htmlspecialchars(Lang::t($key, $vars, $lang), ENT_QUOTES);
        $user = Auth::user();
        $csrf = Session::csrf();
        $flash = Session::flash();
        extract($data, EXTR_SKIP);
        ob_start();
        require CIS_ROOT . '/src/Views/' . $template . '.php';
        $content = ob_get_clean();
        ob_start();
        require CIS_ROOT . '/src/Views/layout.php';
        return (string) ob_get_clean();
    }
}
