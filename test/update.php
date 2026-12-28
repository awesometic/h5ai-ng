<?php

// Runs the updater against a throwaway installation and a stand-in for GitHub.
require __DIR__ . '/../src/_h5ai/private/php/ext/class-update.php';

class FakeUpdate extends Update {
    public $github = [];
    public $fail_move = 0;
    private $moves = 0;

    protected function fetch($url) {
        return $this->github[$url] ?? false;
    }

    protected function move($from, $to) {
        return ++$this->moves !== $this->fail_move && parent::move($from, $to);
    }
}

function check($condition, $message) {
    if (!$condition) {
        fwrite(STDERR, "FAILED: $message\n");
        exit(1);
    }
}

function put($root, $files) {
    foreach ($files as $path => $content) {
        if (!is_dir(dirname("$root/$path"))) {
            mkdir(dirname("$root/$path"), 0755, true);
        }
        file_put_contents("$root/$path", $content);
    }
}

// every file below `dir` with its content; links are listed, not followed
function snapshot($dir, $prefix = '') {
    $files = [];
    foreach (array_diff(scandir($dir), ['.', '..']) as $name) {
        $path = "$dir/$name";
        if (is_link($path)) {
            $files[$prefix . $name] = '-> ' . readlink($path);
        } elseif (is_dir($path)) {
            $files += snapshot($path, "$prefix$name/");
        } elseif ($name !== '.update.lock') {
            $files[$prefix . $name] = file_get_contents($path);
        }
    }
    ksort($files);
    return $files;
}

function index_php($version, $min_php = '8.3.0') {
    return "<?php\ndefine('H5AI_VERSION', '$version');\ndefine('MIN_PHP_VERSION', '$min_php');\n";
}

// a build as `npm run release` zips it, with what the operator may have changed at its default
function build_files($version, $min_php = '8.3.0') {
    return [
        '.htaccess' => "htaccess $version",
        'private/cache/README.md' => 'cache',
        'private/conf/options.json' => '{"default": true}',
        'private/conf/types.json' => "types $version",
        'private/php/ext/class-update.php' => "updater $version",
        'private/themes/custom/README.md' => 'themes',
        'public/cache/README.md' => 'cache',
        'public/ext/README.md' => 'ext',
        'public/.htaccess' => "granted $version",
        'public/index.php' => index_php($version, $min_php)
    ];
}

// publishes a build as GitHub's API describes it
function publish($update, $channel, $version, $files, $sha256 = null) {
    global $tmp;

    $path = "$tmp/zip-" . bin2hex(random_bytes(4)) . '.zip';
    $zip = new PharData($path);
    foreach ($files as $name => $content) {
        $zip->addFromString("_h5ai/$name", $content);
    }
    unset($zip);
    $content = file_get_contents($path);

    $commit = $channel === 'commit';
    $name = $commit ? 'h5ai-edge.zip' : "h5ai-$version.zip";
    $url = 'https://github.com/o/r/releases/download/' . ($commit ? 'edge' : "v$version") . "/$name";
    $update->github['https://api.github.com/repos/o/r/releases/' . ($commit ? 'tags/edge' : 'latest')] = json_encode([
        'tag_name' => $commit ? 'edge' : "v$version",
        'name' => $commit ? $version : "h5ai-ng $version",
        'assets' => [['name' => $name, 'browser_download_url' => $url, 'digest' => 'sha256:' . ($sha256 ?? hash('sha256', $content))]]
    ]);
    $update->github[$url] = $content;
}

// an installation whose operator changed options, a theme and a script
function install_at($root) {
    put($root, array_merge(build_files('0.31.6'), [
        'private/conf/options.json' => '{"mine": true}',
        'private/conf/types.json' => 'my types',
        'private/themes/custom/mine/theme.json' => 'my theme',
        'public/ext/mine.js' => 'my script',
        'public/cache/thumbs/a.jpg' => 'thumbnail',
        'private/cache/cmds.json' => 'commands',
        'my-note.txt' => 'note'
    ]));
    chmod("$root/private/conf/options.json", 0600);
}

$tmp = sys_get_temp_dir() . '/h5ai-update-' . bin2hex(random_bytes(8));
mkdir($tmp);
$h5ai = "$tmp/_h5ai";
install_at($h5ai);
$update = new FakeUpdate($h5ai, 'o/r');

check($update->get_problems() === [], 'reported a problem for a writable installation: ' . implode(' ', $update->get_problems()));
check($update->find('release') === null && $update->find('commit') === null, 'offered a version although GitHub has none');

// refused downloads change nothing
$before = snapshot($h5ai);
$refused = function ($why, $expected) use ($update, $h5ai, &$before) {
    try {
        $update->install('release');
        check(false, "installed $why");
    } catch (RuntimeException $e) {
        check(str_contains($e->getMessage(), $expected), "$why: unexpected message '{$e->getMessage()}'");
    }
    check(snapshot($h5ai) === $before, "$why changed the installation");
    check(glob("$h5ai/.update-*") === [], "$why left files behind");
};
publish($update, 'release', '0.32.0', build_files('0.32.0'), str_repeat('0', 64));
$refused('a download with the wrong checksum', 'checksum');
publish($update, 'release', '0.32.0', build_files('0.32.0', '99.0.0'));
$refused('a build that needs a newer PHP', 'needs PHP 99.0.0');
publish($update, 'release', '0.32.0', array_diff_key(build_files('0.32.0'), ['private/php/ext/class-update.php' => 0]));
$refused('a build without the updater', 'cannot update itself');
publish($update, 'release', '0.32.0', ['private/conf/options.json' => '{}']);
$refused('a ZIP that is no build', 'not an h5ai-ng build');
publish($update, 'release', '0.32.0', build_files('0.32.0'));
// the fifth move is in the middle of the swap
$update->fail_move = 5;
$refused('a build whose files could not all be moved', 'could not be moved');
$update->fail_move = 0;

// an update keeps the operator's files and the previous version
check($update->install('release') === '0.32.0', 'did not report the installed version');
$after = snapshot($h5ai);
check($after['public/index.php'] === index_php('0.32.0'), 'did not install the new code');
check($after['.htaccess'] === 'htaccess 0.32.0', 'did not replace the files next to private and public');
check($after['private/conf/options.json'] === '{"mine": true}', 'lost options.json');
check((fileperms("$h5ai/private/conf/options.json") & 0777) === 0600, 'changed the permissions of options.json');
check($after['private/themes/custom/mine/theme.json'] === 'my theme', 'lost a custom theme');
check($after['public/ext/mine.js'] === 'my script', 'lost a custom script');
check($after['my-note.txt'] === 'note', 'removed a file that no build ships');
check($after['private/conf/types.json'] === 'types 0.32.0', 'did not replace types.json');
check(!isset($after['public/cache/thumbs/a.jpg']) && !isset($after['private/cache/cmds.json']), 'kept the old caches');
check($after['private/backup/public/index.php.off'] === index_php('0.31.6'), 'did not keep the previous code');
check($after['private/backup/public/.htaccess.off'] === 'granted 0.31.6', 'did not keep the previous .htaccess');
check(!isset($after['private/backup/public/index.php']) && !isset($after['private/backup/public/.htaccess']), 'left the previous version runnable');
check($after['private/backup/private/conf/types.json'] === 'my types', 'did not keep the previous types.json');
check(!isset($after['private/backup/public/cache/thumbs/a.jpg']), 'kept the old thumbnails in the backup');
check(glob("$h5ai/.update-*") === [], 'left the working folder behind');

// the next update, from the latest commit, replaces the backup and keeps the files again
publish($update, 'commit', '0.32.0+7~abc1234', build_files('0.32.0+7~abc1234'));
check($update->find('commit')['version'] === '0.32.0+7~abc1234', 'did not read the version of the edge build');
check($update->install('commit') === '0.32.0+7~abc1234', 'did not install the latest commit');
$after = snapshot($h5ai);
check($after['private/backup/public/index.php.off'] === index_php('0.32.0'), 'the backup is not the previous version');
check(!isset($after['private/backup/private/backup/public/index.php.off']), 'nested the older backup');
check($after['private/conf/options.json'] === '{"mine": true}', 'lost options.json in the second update');

// a cache moved elsewhere stays linked, and nothing behind the link is deleted
put("$tmp/elsewhere", ['precious.txt' => 'keep me']);
foreach (snapshot("$h5ai/public/cache") as $name => $_) {
    unlink("$h5ai/public/cache/$name");
}
rmdir("$h5ai/public/cache");
symlink("$tmp/elsewhere", "$h5ai/public/cache");
$update->install('commit');
$update->install('commit');
check(is_link("$h5ai/public/cache") && readlink("$h5ai/public/cache") === "$tmp/elsewhere", 'lost the link to the cache');
check(file_get_contents("$tmp/elsewhere/precious.txt") === 'keep me', 'deleted files behind a link');

// new files follow a group-writable _h5ai
chmod($h5ai, 0775);
clearstatcache();
$update->install('commit');
clearstatcache();
check((fileperms("$h5ai/public/index.php") & 0777) === 0664, 'new files are not group-writable');
check((fileperms("$h5ai/public") & 0777) === 0775, 'new folders are not group-writable');

// what cannot be updated
check((new FakeUpdate($h5ai, '../x/y'))->get_problems() !== [], 'accepted a repository that is none');
rename("$h5ai/public", "$tmp/public");
symlink("$tmp/public", "$h5ai/public");
check(str_contains(implode(' ', $update->get_problems()), 'symbolic link'), 'did not refuse a linked folder');

foreach ([
    ['0.31.6', '0.31.6', false], ['0.32.0', '0.31.6', false], ['0.31.5', '0.31.6', true],
    ['0.31.6', '0.31.6+5~abc1234', true], ['0.31.6+5~abc1234', '0.31.6', false],
    ['0.31.6+6~def5678', '0.31.6+5~abc1234', false], ['0.32.0', '0.31.6+5~abc1234', false]
] as [$version, $installed, $older]) {
    check(Update::is_older($version, $installed) === $older, "is $version older than $installed: expected " . var_export($older, true));
}

exec('rm -rf ' . escapeshellarg($tmp));
echo "update ok\n";
