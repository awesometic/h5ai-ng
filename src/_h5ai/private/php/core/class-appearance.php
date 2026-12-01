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
    private $is_override = false;
    private $type_ids = null;

    private function __construct($context) {
        $this->context = $context;
        $this->index_href = $context->get_setup()->get('INDEX_HREF');
    }

    public static function for_request($context) {
        $appearance = new self($context);
        $appearance->package = $appearance->resolve($_COOKIE[$appearance->get_cookie_name()] ?? null);
        if ($appearance->package !== null) {
            $appearance->is_override = true;
            return $appearance;
        }

        $id = $context->query_option('view.appearance', 'light');
        $appearance->package = $appearance->resolve($id === '' ? 'light' : $id, log_option: true)
            ?? $appearance->resolve('light');
        return $appearance;
    }

    public static function for_id($context, $id) {
        $appearance = new self($context);
        $appearance->package = $appearance->resolve($id);
        return $appearance;
    }

    private function resolve($id, $log_option = false) {
        if ($id === 'light') {
            return ['id' => $id, 'path' => null, 'css' => null, 'scheme' => null];
        }
        if (!is_string($id) || !preg_match('/\A[a-z0-9][a-z0-9-]{0,31}\z/', $id)) {
            if ($log_option) {
                Logger::log('invalid appearance ID');
            }
            return null;
        }

        $setup = $this->context->get_setup();
        $root = @realpath($setup->get('THEMES_BUNDLED_PATH'));
        $bundled = $root === false ? null : $root . DIRECTORY_SEPARATOR . $id;
        $reserved = $id === 'dark' || str_starts_with($id, 'h5ai-');
        if (!$reserved && ($bundled === null || (!file_exists($bundled) && !is_link($bundled)))) {
            $root = @realpath($setup->get('THEMES_CUSTOM_PATH'));
        }

        $package = $root === false ? null : self::child_path($root, $id);
        $manifest_path = $package !== null && is_dir($package) ? self::child_path($package, 'theme.json') : null;
        $manifest_data = $manifest_path !== null && is_file($manifest_path) ? @file_get_contents($manifest_path) : false;
        $manifest = $manifest_data === false ? null : json_decode($manifest_data);
        if (!($manifest instanceof stdClass) || ($manifest->format ?? null) !== 1
                || !in_array($manifest->colorScheme ?? null, ['light', 'dark'], true)
                || (property_exists($manifest, 'colors') && !($manifest->colors instanceof stdClass))) {
            if ($log_option) {
                Logger::log('missing or invalid appearance manifest', ['id' => $id]);
            }
            return null;
        }

        $css = 'color-scheme:' . $manifest->colorScheme . ';';
        $unknown_keys = array_diff_key((array) $manifest, array_flip(['format', 'colorScheme', 'colors'])) !== [];
        foreach ($manifest->colors ?? [] as $key => $value) {
            if (!array_key_exists($key, self::COLOR_ROLES)) {
                $unknown_keys = true;
                continue;
            }
            if (!is_string($value) || !preg_match('/\A#[0-9a-fA-F]{6}(?:[0-9a-fA-F]{2})?\z/', $value)) {
                if ($log_option) {
                    Logger::log('invalid appearance color', ['id' => $id, 'role' => $key]);
                }
                return null;
            }
            $css .= '--h5ai-' . self::COLOR_ROLES[$key] . ':' . $value . ';';
        }
        if ($log_option && $unknown_keys) {
            Logger::log('ignored unknown appearance keys', ['id' => $id]);
        }
        return ['id' => $id, 'path' => $package, 'css' => ':root{' . $css . "}\n", 'scheme' => $manifest->colorScheme];
    }

    public function get_id() {
        return $this->package['id'] ?? null;
    }

    public function is_override() {
        return $this->is_override;
    }

    public function get_cookie_name() {
        return 'h5ai-appearance-' . hash('sha256', $this->context->get_setup()->get('ROOT_HREF'));
    }

    public function get_choices() {
        $choices = ['light'];
        $setup = $this->context->get_setup();
        foreach (['THEMES_BUNDLED_PATH', 'THEMES_CUSTOM_PATH'] as $key) {
            $ids = @scandir($setup->get($key), SCANDIR_SORT_NONE) ?: [];
            sort($ids, SORT_STRING);
            foreach ($ids as $id) {
                if (!in_array($id, $choices, true) && $this->resolve($id) !== null) {
                    $choices[] = $id;
                }
            }
        }
        return $choices;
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
        $path = $this->package['path'] ?? null;
        if ($path === null || !preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]*\z/', $id)) {
            return null;
        }
        if ($kind === 'type' && in_array($id, $this->get_type_ids(), true)) {
            $subdir = 'icons';
        } elseif ($kind === 'ui' && in_array($id, self::UI_IDS, true)) {
            $subdir = 'ui';
        } else {
            return null;
        }
        $dir = self::child_path($path, $subdir);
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
        return isset($this->package['css']) ? $this->index_href . '?appearance=' . $this->get_id() : null;
    }

    public function get_color_scheme() {
        return $this->package['scheme'] ?? null;
    }

    public function get_icon_href($kind, $id) {
        if ($this->get_icon_file($kind, $id) === null) {
            return null;
        }
        return $this->get_styles_href() . '&icon=' . rawurlencode($kind . ':' . $id);
    }

    public function get_icons() {
        $result = ['types' => (object) [], 'ui' => (object) []];
        if (isset($this->package['path'])) {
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

    public function serve($icon) {
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        $file = null;
        $css = null;
        if ($icon === null) {
            $css = $this->package['css'] ?? null;
        } elseif (is_string($icon)) {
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
