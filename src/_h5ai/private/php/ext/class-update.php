<?php

// Replaces the installation with a build published on GitHub.
class Update {
    private static $VERSION_RE = '/^\d+\.\d+\.\d+(\+\d+~[0-9a-f]+)?$/';
    // the operator's own files, relative to _h5ai
    private static $KEPT = ['private/conf/options.json', 'private/themes/custom', 'public/ext'];
    // rebuilt as needed; kept only as links, for an operator who moved one elsewhere
    private static $CACHES = ['private/cache', 'public/cache'];

    private $h5ai_path;
    private $repo;

    public function __construct($h5ai_path, $repo) {
        $this->h5ai_path = $h5ai_path;
        $this->repo = $repo;
    }

    // whether `version` was built from older code than `installed`
    public static function is_older($version, $installed) {
        $cmp = version_compare(explode('+', $version)[0], explode('+', $installed)[0]);
        // a release is older than the commits built after it
        return $cmp < 0 || ($cmp === 0 && !str_contains($version, '+') && str_contains($installed, '+'));
    }

    // what keeps this installation from updating itself
    public function get_problems() {
        $problems = [];

        if (!is_string($this->repo) || !preg_match('#^[\w.-]+/[\w.-]+$#', $this->repo)) {
            $problems[] = 'Set update.repo in options.json to a GitHub repository, as "owner/name".';
        }
        if (!ini_get('allow_url_fopen') || !extension_loaded('openssl')) {
            $problems[] = 'PHP needs allow_url_fopen and the openssl extension to download.';
        }
        if (!class_exists('PharData') || !extension_loaded('zlib')) {
            $problems[] = 'PHP needs the phar and zlib extensions to unpack the download.';
        }
        foreach (['private', 'private/conf', 'public'] as $path) {
            if (is_link($this->h5ai_path . '/' . $path)) {
                $problems[] = $path . ' is a symbolic link, which an update would replace with a folder.';
            }
        }
        if (!self::is_writable_tree($this->h5ai_path)) {
            $problems[] = 'The web server needs write access to ' . $this->h5ai_path . ' and every folder in it.';
        }

        return $problems;
    }

    // the latest release, or the build of the latest commit; null if GitHub offers none
    public function find($channel) {
        $commit = $channel === 'commit';
        $json = $this->fetch('https://api.github.com/repos/' . $this->repo . '/releases/' . ($commit ? 'tags/edge' : 'latest'));
        $release = json_decode((string) $json, true);
        // the edge pre-release is titled with the version of its build
        $version = $commit ? ($release['name'] ?? '') : ltrim($release['tag_name'] ?? '', 'v');

        if (!preg_match(self::$VERSION_RE, $version)) {
            return null;
        }

        $name = $commit ? 'h5ai-edge.zip' : 'h5ai-' . $version . '.zip';
        foreach ($release['assets'] ?? [] as $asset) {
            if ($asset['name'] === $name && str_starts_with($asset['digest'] ?? '', 'sha256:')) {
                return [
                    'version' => $version,
                    'url' => $asset['browser_download_url'],
                    'sha256' => substr($asset['digest'], strlen('sha256:'))
                ];
            }
        }
        return null;
    }

    // installs what `find` offers and returns its version
    public function install($channel) {
        $found = $this->find($channel);
        if ($found === null) {
            throw new RuntimeException('GitHub offers nothing to download.');
        }

        $lock = @fopen($this->h5ai_path . '/.update.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('Another update is running.');
        }

        // a random name: the new copy of options.json is in here, and only Apache's .htaccess denies this path
        $work = $this->h5ai_path . '/.update-' . bin2hex(random_bytes(16));
        try {
            $new = $this->unpack($found, $work);
            $this->adopt_permissions($new);
            $this->keep_own_files($new);
            $this->swap($new, $work . '/old');
        } finally {
            self::remove($work);
        }
        return $found['version'];
    }

    protected function fetch($url) {
        return @file_get_contents($url, false, stream_context_create(['http' => [
            'header' => 'User-Agent: h5ai-ng',
            'timeout' => 60
        ]]));
    }

    protected function move($from, $to) {
        return @rename($from, $to);
    }

    // downloads, checks and extracts a build; returns the path of its _h5ai folder
    private function unpack($found, $work) {
        $zip = $this->fetch($found['url']);
        if ($zip === false) {
            throw new RuntimeException('The download failed.');
        }
        if (!hash_equals($found['sha256'], hash('sha256', $zip))) {
            throw new RuntimeException('The download does not match its SHA-256 checksum.');
        }
        if (!@mkdir($work . '/new', 0755, true) || @file_put_contents($work . '/h5ai.zip', $zip) !== strlen($zip)) {
            throw new RuntimeException('The download could not be saved.');
        }
        (new PharData($work . '/h5ai.zip'))->extractTo($work . '/new');

        $new = $work . '/new/_h5ai';
        $index = (string) @file_get_contents($new . '/public/index.php');
        if (!preg_match("/define\('MIN_PHP_VERSION', '([\d.]+)'\)/", $index, $php)) {
            throw new RuntimeException('The download is not an h5ai-ng build.');
        }
        if (version_compare(PHP_VERSION, $php[1], '<')) {
            throw new RuntimeException('That version needs PHP ' . $php[1] . ' or later; this server runs ' . PHP_VERSION . '.');
        }
        if (!is_file($new . '/private/php/ext/class-update.php')) {
            throw new RuntimeException('That build cannot update itself, so installing it would remove this function.');
        }
        return $new;
    }

    // the new files get the group of _h5ai, and are group-writable if it is
    private function adopt_permissions($new) {
        $group = filegroup($this->h5ai_path);
        $extra = fileperms($this->h5ai_path) & 02020;
        $adopt = function ($path) use (&$adopt, $group, $extra) {
            @chgrp($path, $group);
            if (is_dir($path)) {
                @chmod($path, 0755 | $extra);
                foreach (self::entries($path) as $name) {
                    $adopt($path . '/' . $name);
                }
            } else {
                @chmod($path, 0644 | ($extra & 020));
            }
        };
        $adopt($new);
    }

    private function keep_own_files($new) {
        $links = array_filter(self::$CACHES, fn($path) => is_link($this->h5ai_path . '/' . $path));
        foreach (array_merge(self::$KEPT, $links) as $path) {
            $from = $this->h5ai_path . '/' . $path;
            if (!file_exists($from) && !is_link($from)) {
                continue;
            }
            self::remove($new . '/' . $path);
            // never go on without them: the default options have an empty password
            if (!self::copy($from, $new . '/' . $path)) {
                throw new RuntimeException($path . ' could not be copied into the new version.');
            }
        }
    }

    private function swap($new, $old) {
        if (!@mkdir($old)) {
            throw new RuntimeException('The files could not be moved.');
        }

        $moves = [];
        foreach (self::entries($new) as $name) {
            $live = $this->h5ai_path . '/' . $name;
            if (file_exists($live)) {
                $moves[] = [$live, $old . '/' . $name];
            }
            $moves[] = [$new . '/' . $name, $live];
        }
        foreach ($moves as $i => [$from, $to]) {
            if (!$this->move($from, $to)) {
                foreach (array_reverse(array_slice($moves, 0, $i)) as [$back_to, $back_from]) {
                    $this->move($back_from, $back_to);
                }
                throw new RuntimeException('The files could not be moved.');
            }
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }

        $this->keep_previous($old);
    }

    // keeps the replaced version under private/, without its caches and its own backup
    private function keep_previous($old) {
        self::remove($old . '/private/backup');
        foreach (self::$CACHES as $path) {
            if (!is_link($old . '/' . $path)) {
                foreach (self::entries($old . '/' . $path) as $name) {
                    self::remove($old . '/' . $path . '/' . $name);
                }
            }
        }
        // it must not stay runnable: on Apache, public/.htaccess would grant access to the old copy
        foreach (['public/.htaccess', 'public/index.php'] as $path) {
            if (file_exists($old . '/' . $path) && !@rename($old . '/' . $path, $old . '/' . $path . '.off')) {
                return;
            }
        }
        @rename($old, $this->h5ai_path . '/private/backup');
    }

    private static function entries($dir) {
        return is_dir($dir) ? array_diff(scandir($dir), ['.', '..']) : [];
    }

    private static function is_writable_tree($dir) {
        if (!is_writable($dir)) {
            return false;
        }
        foreach (self::entries($dir) as $name) {
            $path = $dir . '/' . $name;
            if (is_dir($path) && !is_link($path) && !self::is_writable_tree($path)) {
                return false;
            }
        }
        return true;
    }

    // copies a file or folder with its permissions; links stay links
    private static function copy($from, $to) {
        if (is_link($from)) {
            return @symlink(readlink($from), $to);
        }
        if (is_dir($from)) {
            if (!@mkdir($to)) {
                return false;
            }
            foreach (self::entries($from) as $name) {
                if (!self::copy($from . '/' . $name, $to . '/' . $name)) {
                    return false;
                }
            }
        } elseif (!@copy($from, $to)) {
            return false;
        }
        @chgrp($to, filegroup($from));
        @chmod($to, fileperms($from) & 07777);
        return true;
    }

    // removes a file or folder without following links
    private static function remove($path) {
        if (is_dir($path) && !is_link($path)) {
            foreach (self::entries($path) as $name) {
                self::remove($path . '/' . $name);
            }
            @rmdir($path);
        } elseif (file_exists($path) || is_link($path)) {
            @unlink($path);
        }
    }
}
