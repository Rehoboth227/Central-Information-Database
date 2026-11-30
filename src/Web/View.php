<?php
declare(strict_types=1);

namespace Cis\Web;

use Cis\Core\Lang;

final class View
{
    public static function render(string $template, array $data = [], string $title = ''): string
    {
        $lang = Lang::current();
        $e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES);
        $t = static fn (string $key, array $vars = []): string => htmlspecialchars(Lang::t($key, $vars, $lang), ENT_QUOTES);
        $user = Auth::user();
        $csrf = Session::csrf();
        $flash = Session::flash();
        $clash = array_intersect(array_keys($data), ['template', 'data', 'title', 'e', 't', 'user', 'csrf', 'flash', 'lang', 'content']);
        if ($clash) {
            throw new \LogicException('Template variable names reserved by the view: ' . implode(', ', $clash));
        }
        extract($data);
        ob_start();
        require CIS_ROOT . '/src/Views/' . $template . '.php';
        $content = ob_get_clean();
        ob_start();
        require CIS_ROOT . '/src/Views/layout.php';
        return (string) ob_get_clean();
    }
}
