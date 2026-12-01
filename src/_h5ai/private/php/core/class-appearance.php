<?php

class Appearance {
    private const COLOR_ROLES = [
        'canvas' => 'canvas',
        'panel' => 'panel',
        'text' => 'text',
        'textSecondary' => 'text-secondary',
        'textDisabled' => 'text-disabled',
        'accent' => 'accent',
        'accentFill' => 'accent-fill',
        'onAccent' => 'on-accent',
        'linkHover' => 'link-hover',
        'hoverWash' => 'hover-wash',
        'hairline' => 'hairline',
        'rule' => 'rule',
        'hairlineStrong' => 'hairline-strong',
        'rangeTrack' => 'range-track',
        'rangeThumb' => 'range-thumb',
        'ok' => 'ok',
        'error' => 'error',
        'code' => 'code'
    ];
    private const UI_IDS = [
        'back', 'crumb', 'download', 'filter', 'info-toggle', 'preview-close',
        'preview-fullscreen', 'preview-next', 'preview-no-fullscreen', 'preview-prev',
        'preview-raw', 'search', 'selected', 'sidebar', 'sort', 'spinner',
        'tree-indicator', 'tree-toggle', 'view-details', 'view-grid', 'view-icons'
    ];
    private const ICON_MEDIA_TYPES = ['svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg'];

    private $context;
    private $index_href;
    private $package = null;
    private $css = null;
    private $color_scheme = null;
    private $type_ids = null;

    public function __construct($context) {
        $this->context = $context;
        $setup = $context->get_setup();
        $this->index_href = $setup->get('INDEX_HREF');
        $id = $context->query_option('view.appearance', 'light');
        if ($id === 'light' || $id === '') {
            return;
        }
        if (!is_string($id) || !preg_match('/\A[a-z0-9][a-z0-9-]{0,31}\z/', $id)) {
            Logger::log('invalid appearance ID');
            return;
        }

        $root = realpath($setup->get('THEMES_BUNDLED_PATH'));
        $bundled = $root === false ? null : $root . DIRECTORY_SEPARATOR . $id;
        $reserved = $id === 'dark' || str_starts_with($id, 'h5ai-');
        if (!$reserved && ($bundled === null || (!file_exists($bundled) && !is_link($bundled)))) {
            $root = realpath($setup->get('THEMES_CUSTOM_PATH'));
        }

        $package = $root === false ? null : self::child_path($root, $id);
        $manifest_path = $package !== null && is_dir($package) ? self::child_path($package, 'theme.json') : null;
        $manifest_data = $manifest_path !== null && is_file($manifest_path) ? @file_get_contents($manifest_path) : false;
        $manifest = $manifest_data === false ? null : json_decode($manifest_data);
        if (!($manifest instanceof stdClass) || ($manifest->format ?? null) !== 1
                || !in_array($manifest->colorScheme ?? null, ['light', 'dark'], true)
                || (property_exists($manifest, 'colors') && !($manifest->colors instanceof stdClass))) {
            Logger::log('missing or invalid appearance manifest', ['id' => $id]);
            return;
        }

        $css = 'color-scheme:' . $manifest->colorScheme . ';';
        $unknown_keys = array_diff_key((array) $manifest, array_flip(['format', 'colorScheme', 'colors'])) !== [];
        foreach ($manifest->colors ?? [] as $key => $value) {
            if (!array_key_exists($key, self::COLOR_ROLES)) {
                $unknown_keys = true;
                continue;
            }
            if (!is_string($value) || !preg_match('/\A#[0-9a-fA-F]{6}(?:[0-9a-fA-F]{2})?\z/', $value)) {
                Logger::log('invalid appearance color', ['id' => $id, 'role' => $key]);
                return;
            }
            $css .= '--h5ai-' . self::COLOR_ROLES[$key] . ':' . $value . ';';
        }
        if ($unknown_keys) {
            Logger::log('ignored unknown appearance keys', ['id' => $id]);
        }
        $this->package = $package;
        $this->css = ':root{' . $css . "}\n";
        $this->color_scheme = $manifest->colorScheme;
    }

    private static function child_path($parent, $name) {
        $path = rtrim($parent, '/\\') . DIRECTORY_SEPARATOR . $name;
        return !is_link($path) && realpath($path) === $path ? $path : null;
    }

    private function get_type_ids() {
        if ($this->type_ids === null) {
            $types = $this->context->get_types();
            $this->type_ids = array_merge(['file', 'folder', 'folder-page', 'folder-parent'],
                is_array($types) ? array_map('strval', array_keys($types)) : []);
        }
        return $this->type_ids;
    }

    private function get_icon_file($kind, $id) {
        if ($this->package === null || !preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]*\z/', $id)) {
            return null;
        }
        if ($kind === 'type' && in_array($id, $this->get_type_ids(), true)) {
            $subdir = 'icons';
        } elseif ($kind === 'ui' && in_array($id, self::UI_IDS, true)) {
            $subdir = 'ui';
        } else {
            return null;
        }
        $dir = self::child_path($this->package, $subdir);
        if ($dir === null || !is_dir($dir)) {
            return null;
        }
        foreach (array_keys(self::ICON_MEDIA_TYPES) as $extension) {
            $file = self::child_path($dir, $id . '.' . $extension);
            if ($file !== null && is_file($file) && is_readable($file)) {
                return $file;
            }
        }
        return null;
    }

    public function get_styles_href() {
        return $this->css === null ? null : $this->index_href . '?appearance=css';
    }

    public function get_color_scheme() {
        return $this->color_scheme;
    }

    public function get_icon_href($kind, $id) {
        if ($this->get_icon_file($kind, $id) === null) {
            return null;
        }
        return $this->index_href . '?icon=' . rawurlencode($kind . ':' . $id);
    }

    public function get_icons() {
        $result = ['types' => (object) [], 'ui' => (object) []];
        if ($this->package !== null) {
            foreach (['type' => $this->get_type_ids(), 'ui' => self::UI_IDS] as $kind => $ids) {
                $map = $result[$kind === 'type' ? 'types' : 'ui'];
                foreach ($ids as $id) {
                    $href = $this->get_icon_href($kind, $id);
                    if ($href !== null) {
                        $map->{$id} = $href;
                    }
                }
            }
        }
        return $result;
    }

    public function serve($appearance, $icon) {
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        $file = null;
        $css = null;
        if ($appearance === 'css' && $icon === null) {
            $css = $this->css;
        } elseif ($appearance === null && is_string($icon)) {
            $parts = explode(':', $icon, 2);
            $file = $this->get_icon_file($parts[0], $parts[1] ?? '');
        }

        $length = $file !== null ? @filesize($file) : ($css === null ? false : strlen($css));
        if ($length === false) {
            http_response_code(404);
            return;
        }

        $media_type = $file === null ? 'text/css; charset=utf-8'
            : self::ICON_MEDIA_TYPES[pathinfo($file, PATHINFO_EXTENSION)];
        header('Content-Type: ' . $media_type);
        header('Content-Length: ' . $length);
        if ($media_type === 'image/svg+xml') {
            header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; sandbox", false);
        }
        if ($this->context->get_setup()->get('REQUEST_METHOD') !== 'HEAD') {
            if ($file === null) {
                echo $css;
            } else {
                readfile($file);
            }
        }
    }
}
