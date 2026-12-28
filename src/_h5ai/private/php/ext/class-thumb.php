<?php

class Thumb {
    private static $FFMPEG_CMDV = ['ffmpeg', '-ss', '[SEEK]', '-i', '[SRC]', '-an', '-vframes', '1', '[DEST]'];
    private static $AVCONV_CMDV = ['avconv', '-ss', '[SEEK]', '-i', '[SRC]', '-an', '-vframes', '1', '[DEST]'];
    private static $FFPROBE_CMDV = ['ffprobe', '-v', 'quiet', '-show_entries', 'format=duration', '-of', 'default=noprint_wrappers=1:nokey=1', '[SRC]'];
    private static $VIDEO_SEEK = 10;
    private static $CONVERT_CMDV = ['convert', '-density', '200', '-quality', '100', '-strip', '[SRC][0]', '[DEST]'];
    private static $GM_CONVERT_CMDV = ['gm', 'convert', '-density', '200', '-quality', '100', '[SRC][0]', '[DEST]'];
    private static $THUMB_CACHE = 'thumbs';

    private $context;
    private $setup;
    private $thumbs_path;
    private $thumbs_href;

    public function __construct($context) {
        $this->context = $context;
        $this->setup = $context->get_setup();
        $this->thumbs_path = $this->setup->get('CACHE_PUB_PATH') . '/' . Thumb::$THUMB_CACHE;
        $this->thumbs_href = $this->setup->get('CACHE_PUB_HREF') . Thumb::$THUMB_CACHE;

        if (!is_dir($this->thumbs_path)) {
            @mkdir($this->thumbs_path, 0755, true);
        }
    }

    public function thumb($type, $source_href, $width, $height) {
        $source_path = $this->context->to_path($source_href);
        if (!file_exists($source_path) || Util::starts_with($source_path, $this->setup->get('CACHE_PUB_PATH'))) {
            return null;
        }

        // without a program that reads it, a video or document has no picture to scale
        $capture_path = null;
        if ($type === 'img') {
            $capture_path = $source_path;
        } elseif ($type === 'mov') {
            if ($this->setup->get('HAS_CMD_AVCONV')) {
                $capture_path = $this->capture(Thumb::$AVCONV_CMDV, $source_path);
            } elseif ($this->setup->get('HAS_CMD_FFMPEG')) {
                $capture_path = $this->capture(Thumb::$FFMPEG_CMDV, $source_path);
            }
        } elseif ($type === 'doc') {
            if ($this->setup->get('HAS_CMD_CONVERT')) {
                $capture_path = $this->capture(Thumb::$CONVERT_CMDV, $source_path);
            } elseif ($this->setup->get('HAS_CMD_GM')) {
                $capture_path = $this->capture(Thumb::$GM_CONVERT_CMDV, $source_path);
            }
        }

        return $capture_path === null ? null : $this->thumb_href($capture_path, $width, $height);
    }

    private function thumb_href($source_path, $width, $height) {
        if (!file_exists($source_path)) {
            return null;
        }

        // a sample (height 0) keeps its shape either way
        $fit = $height != 0 && $this->context->query_option('thumbnails.fit', false) === true;
        $name = 'thumb-' . sha1($source_path) . '-' . $width . 'x' . $height . ($fit ? '-fit' : '') . '.jpg';
        $thumb_path = $this->thumbs_path . '/' . $name;
        $thumb_href = $this->thumbs_href . '/' . $name;

        if (!file_exists($thumb_path) || filemtime($source_path) >= filemtime($thumb_path)) {
            $image = new Image();

            $et = false;
            if ($this->setup->get('HAS_PHP_EXIF') && $this->context->query_option('thumbnails.exif', false) === true && $height != 0) {
                $et = @exif_thumbnail($source_path);
            }
            if($et !== false) {
                file_put_contents($thumb_path, $et);
                $image->set_source($thumb_path);
                $image->normalize_exif_orientation($source_path);
            } else {
                $image->set_source($source_path);
            }

            $image->thumb($width, $height, $fit);
            $image->save_dest_jpeg($thumb_path, 80);
        }

        return file_exists($thumb_path) ? $thumb_href : null;
    }

    private function capture($cmdv, $source_path) {
        if (!file_exists($source_path)) {
            return null;
        }

        $capture_path = $this->thumbs_path . '/capture-' . sha1($source_path) . '.jpg';

        if (!file_exists($capture_path) || filemtime($source_path) >= filemtime($capture_path)) {
            $seek = in_array('[SEEK]', $cmdv) ? $this->video_seek($source_path) : '';
            foreach ($cmdv as &$arg) {
                $arg = str_replace(['[SRC]', '[DEST]', '[SEEK]'], [$source_path, $capture_path, $seek], $arg);
            }

            Util::exec_cmdv($cmdv);
        }

        return file_exists($capture_path) ? $capture_path : null;
    }

    // Seconds into the video to capture: 10, or half of a video shorter than 20 seconds,
    // because seeking past the end captures no frame. Without a duration (no ffprobe) it stays 10.
    private function video_seek($source_path) {
        $cmdv = Thumb::$FFPROBE_CMDV;
        foreach ($cmdv as &$arg) {
            $arg = str_replace('[SRC]', $source_path, $arg);
        }

        $duration = trim(Util::exec_cmdv($cmdv));
        $seek = is_numeric($duration) && $duration > 0 ? min(Thumb::$VIDEO_SEEK, $duration / 2) : Thumb::$VIDEO_SEEK;

        return sprintf('%.2F', $seek);
    }
}

class Image {
    private $source_file;
    private $source;
    private $width;
    private $height;
    private $type;
    private $dest;

    public function __construct($filename = null) {
        $this->source_file = null;
        $this->source = null;
        $this->width = null;
        $this->height = null;
        $this->type = null;

        $this->dest = null;

        $this->set_source($filename);
    }

    public function __destruct() {
        $this->release_source();
        $this->release_dest();
    }

    public function set_source($filename) {
        $this->release_source();
        $this->release_dest();

        if (is_null($filename)) {
            return;
        }

        // only a file that GD can decode becomes the source; it reads a size from some it cannot, such as .ico
        $size = @getimagesize($filename);
        $source = $size && $size[0] && $size[1] ? @imagecreatefromstring(file_get_contents($filename)) : false;
        if (!$source) {
            return;
        }

        $this->source_file = $filename;
        list($this->width, $this->height, $this->type) = $size;
        $this->source = $source;
    }

    public function save_dest_jpeg($filename, $quality = 80) {
        if (!is_null($this->dest)) {
            @imagejpeg($this->dest, $filename, $quality);
            @chmod($filename, 0775);
        }
    }

    public function release_dest() {
        if (!is_null($this->dest)) {
            @imagedestroy($this->dest);
            $this->dest = null;
        }
    }

    public function release_source() {
        if (!is_null($this->source)) {
            @imagedestroy($this->source);
            $this->source_file = null;
            $this->source = null;
            $this->width = null;
            $this->height = null;
            $this->type = null;
        }
    }

    public function thumb($width, $height, $fit = false) {
        if (is_null($this->source)) {
            return;
        }

        $src_r = 1.0 * $this->width / $this->height;

        if ($height == 0) {
            if ($src_r >= 1) {
                $height = 1.0 * $width / $src_r;
            } else {
                $height = $width;
                $width = 1.0 * $height * $src_r;
            }
            if ($width > $this->width) {
                $width = $this->width;
                $height = $this->height;
            }
        }

        $ratio = 1.0 * $width / $height;

        if ($fit) {
            // the whole picture, scaled into the box; the interface centers it
            $scale = min($width / $this->width, $height / $this->height);
            $width = max(1, round($this->width * $scale));
            $height = max(1, round($this->height * $scale));
            $src_w = $this->width;
            $src_h = $this->height;
            $src_x = 0;
        } elseif ($src_r <= $ratio) {
            $src_w = $this->width;
            $src_h = $src_w / $ratio;
            $src_x = 0;
        } else {
            $src_h = $this->height;
            $src_w = $src_h * $ratio;
            $src_x = 0.5 * ($this->width - $src_w);
        }

        $width = intval($width);
        $height = intval($height);
        $src_x = intval($src_x);
        $src_w = intval($src_w);
        $src_h = intval($src_h);

        $this->dest = imagecreatetruecolor($width, $height);
        $icol = imagecolorallocate($this->dest, 255, 255, 255);
        imagefill($this->dest, 0, 0, $icol);
        imagecopyresampled($this->dest, $this->source, 0, 0, $src_x, 0, $width, $height, $src_w, $src_h);
    }

    public function rotate($angle) {
        if (is_null($this->source) || ($angle !== 90 && $angle !== 180 && $angle !== 270)) {
            return;
        }

        $this->source = imagerotate($this->source, $angle, 0);
        if ( $angle === 90 || $angle === 270 ) {
            list($this->width, $this->height) = [$this->height, $this->width];
        }
    }

    public function normalize_exif_orientation($exif_source_file = null) {
        if (is_null($this->source) || !function_exists('exif_read_data')) {
            return;
        }

        if ($exif_source_file === null) {
            $exif_source_file = $this->source_file;
        }

        $exif = exif_read_data($exif_source_file);
        switch (@$exif['Orientation']) {
            case 3:
                $this->rotate(180);
                break;
            case 6:
                $this->rotate(270);
                break;
            case 8:
                $this->rotate(90);
                break;
        }
    }
}
