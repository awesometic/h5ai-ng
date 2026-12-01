<?php

class Bootstrap {
    private static $autopaths = ['core', 'ext'];

    public static function run() {
        spl_autoload_register(['Bootstrap', 'autoload']);
        if (in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)
                && (isset($_GET['appearance']) || isset($_GET['icon']))) {
            $setup = new Setup(paths_only: true);
            if ($setup->get('REQUEST_HREF') === $setup->get('INDEX_HREF')) {
                $store = [];
                $context = new Context(new Session($store), new Request([], ''), $setup);
                Appearance::for_id($context, $_GET['appearance'] ?? null)->serve($_GET['icon'] ?? null);
                return;
            }
        }

        putenv('LANG=en_US.UTF-8');
        setlocale(LC_CTYPE, 'en_US.UTF-8');
        date_default_timezone_set(@date_default_timezone_get());
        session_start();

        $session = new Session($_SESSION);
        $request = new Request($_REQUEST, file_get_contents('php://input'));
        $setup = new Setup($request->query_boolean('refresh', false));
        $context = new Context($session, $request, $setup);

        if ($context->is_api_request()) {
            (new Api($context))->apply();
            return;
        }

        header('Cache-Control: private, no-store');
        $appearance = Appearance::for_request($context);
        $appearance_id = $appearance->get_id();
        $appearance_override = $appearance->is_override() ? '1' : '0';
        $appearance_href = $appearance->get_styles_href();
        $appearance_scheme = $appearance->get_color_scheme();
        $public_href = $setup->get('PUBLIC_HREF');
        $x_head_tags = $context->get_x_head_html();
        if ($context->is_info_request()) {
            $fallback_mode = false;
            require __DIR__ . '/pages/info.php';
        } else {
            $fallback_mode = $context->is_fallback_mode();
            $fallback_html = (new Fallback($context, $appearance))->get_html();
            require __DIR__ . '/pages/index.php';
        }
    }

    public static function autoload($class_name) {
        $filename = 'class-' . strtolower($class_name) . '.php';

        foreach (Bootstrap::$autopaths as $path) {
            $file = __DIR__  . '/' . $path . '/' . $filename;
            if (file_exists($file)) {
                require_once $file;
                return true;
            }
        }
    }
}
