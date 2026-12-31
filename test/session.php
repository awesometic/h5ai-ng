<?php
// run: php test/session.php

require __DIR__ . '/../src/_h5ai/private/php/core/class-util.php';
require __DIR__ . '/../src/_h5ai/private/php/core/class-api.php';

$dir = sys_get_temp_dir() . '/h5ai-session-' . bin2hex(random_bytes(4));
mkdir($dir);
ini_set('session.save_path', $dir);

// a "get" request that asks for nothing
$request = new class {
    public function query($key = '', $default = null) { return $key === 'action' ? 'get' : $default; }
    public function query_boolean($key = '', $default = null) { return $default; }
};
$context = new class($request) {
    public function __construct(private $request) {}
    public function get_request() { return $this->request; }
    public function get_setup() { return null; }
};

session_start();
ob_start();
// the request ends the script, so the session is looked at on the way out
register_shutdown_function(function () use ($dir) {
    $released = session_status() === PHP_SESSION_NONE;
    ob_end_clean();
    array_map('unlink', glob("$dir/*"));
    @rmdir($dir);
    if (!$released) {
        fwrite(STDERR, "FAILED: a get request still holds the session\n");
        exit(1);
    }
    echo "session ok\n";
});
(new Api($context))->apply();
