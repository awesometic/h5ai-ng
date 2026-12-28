<?php
// run: php test/thumbnails.php

require __DIR__ . '/../src/_h5ai/private/php/core/class-util.php';
require __DIR__ . '/../src/_h5ai/private/php/ext/class-thumb.php';

// CI's PHP has no GD; this stand-in decodes nothing and records that it was asked to
$decoded = 0;
if (!function_exists('imagecreatefromstring')) {
    function imagecreatefromstring($data) {
        $GLOBALS['decoded']++;
        return false;
    }
}

set_error_handler(function ($severity, $message) {
    if (error_reporting() & $severity) {
        throw new ErrorException($message);
    }
    return true;
});

function check($ok, $what) {
    if (!$ok) {
        fwrite(STDERR, "FAILED: $what\n");
        exit(1);
    }
}

$dir = sys_get_temp_dir() . '/h5ai-thumbnails-' . bin2hex(random_bytes(4));
mkdir($dir);
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
// pictures under other names, so that reading a video or document as a picture would show
file_put_contents("$dir/video.mp4", $png);
file_put_contents("$dir/document.pdf", $png);
file_put_contents("$dir/text.jpg", 'not a picture');
// a size can be read from this header, but nothing decodes it
file_put_contents("$dir/header.png", substr($png, 0, 33));

// an installation without any of the HAS_CMD_* programs
$context = new class($dir) {
    public function __construct(private $dir) {}
    public function get_setup() {
        return new class($this->dir) {
            public function __construct(private $dir) {}
            public function get($key) {
                return ['CACHE_PUB_PATH' => $this->dir . '/cache', 'CACHE_PUB_HREF' => '/cache/'][$key] ?? false;
            }
        };
    }
    public function to_path($href) { return $this->dir . $href; }
    public function query_option($key, $default) { return $default; }
};
$thumb = new Thumb($context);

try {
    foreach (['mov' => '/video.mp4', 'doc' => '/document.pdf'] as $type => $href) {
        check($thumb->thumb($type, $href, 240, 240) === null && $decoded === 0, "$href is not read as a picture");
    }
    foreach (['/text.jpg', '/header.png'] as $href) {
        check($thumb->thumb('img', $href, 240, 240) === null, "$href has no thumbnail");
    }
    if (extension_loaded('gd')) {
        check(is_string($thumb->thumb('img', '/video.mp4', 240, 240)), 'a readable picture has a thumbnail');
    }
} catch (Throwable $e) {
    check(false, $e->getMessage());
} finally {
    array_map('unlink', array_merge(glob("$dir/cache/thumbs/*"), glob("$dir/*.*")));
    @rmdir("$dir/cache/thumbs");
    @rmdir("$dir/cache");
    @rmdir($dir);
}

echo "thumbnails ok\n";
