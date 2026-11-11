<?php
declare(strict_types=1);

/*
 * Imports the hero class videos from a folder (e.g. D:\sam\vid_cn) into public/uploads/classes + storage/data/class_videos.json.
 *
 *   php bin/import_class_videos.php <folder>
 *
 * Names: <Class>.mp4 = the main video, <Class>_<element>.mp4 = attacks (the first two by name).
 * Classes as on the home page: Warrior 1, Assassin 2, Magician 3, Dancer 4, Archer 5, Nightblade 6.
 * Elements (pinyin in the names): huo fire, shui water, feng wind, bing ice, guang light, an dark, tu earth,
 * lei thunder, du poison. MP4 files get "faststart" (lossless). Originals are left as they are.
 * Posters: an image next to a video with the same name (Warrior.webp / .jpg / .png) is used; otherwise
 * Admin → Головна сторінка → Відео класів → «Створити постери» (frames grabbed in the browser).
 */

require dirname(__DIR__) . '/bootstrap.php';

use Sam\Repo\ClassVideos;

$dir = rtrim(str_replace('\\', '/', (string) ($argv[1] ?? '')), '/');
if ($dir === '' || !is_dir($dir)) {
    fwrite(STDERR, "usage: php bin/import_class_videos.php <folder>\n");
    exit(1);
}
const CLASS_IDS = ['warrior' => 1, 'assassin' => 2, 'magician' => 3, 'mage' => 3, 'dancer' => 4, 'archer' => 5, 'nightblade' => 6];
const ELEMENT_KEYS = ['huo' => 'fire', 'shui' => 'water', 'feng' => 'wind', 'bing' => 'ice', 'guang' => 'light', 'an' => 'dark',
    'tu' => 'earth', 'lei' => 'thunder', 'du' => 'poison'];

$found = [];
foreach (glob($dir . '/*.{mp4,webm,MP4,WEBM}', GLOB_BRACE) ?: [] as $f) {
    if (!preg_match('/^([a-z]+)(?:_([a-z]+))?\.(mp4|webm)$/i', basename($f), $m) || !isset(CLASS_IDS[strtolower($m[1])])) {
        echo "skipped: ", basename($f), "\n";
        continue;
    }
    $found[CLASS_IDS[strtolower($m[1])]][strtolower($m[2] ?? '')] = $f;
}
ksort($found);
foreach ($found as $class => $files) {
    ksort($files);
    $slots = [];
    if (isset($files[''])) {
        $slots['main'] = [$files[''], 'none'];
        unset($files['']);
    }
    $k = 1;
    foreach ($files as $el => $f) {
        if ($k > 2) {
            echo "class $class: extra attack video skipped: ", basename($f), "\n";
            continue;
        }
        $slots['a' . $k++] = [$f, ELEMENT_KEYS[$el] ?? 'none'];
    }
    foreach ($slots as $slot => [$f, $element]) {
        $t = microtime(true);
        $name = ClassVideos::setVideo($class, $slot, $f, false);
        if ($slot !== 'main') {
            ClassVideos::setElement($class, $slot, $element);
        }
        // A poster next to the video (same name, .webp / .jpg / .png) is used; otherwise «Створити постери» in the admin.
        foreach (['webp', 'jpg', 'png'] as $ext) {
            $poster = preg_replace('/\.(mp4|webm)$/i', '.' . $ext, $f);
            if (is_file($poster)) {
                ClassVideos::setPosterFromPath($class, $slot, $poster);
                break;
            }
        }
        printf("class %d %-4s %-22s -> %s (%s, %.1f MB, %.1fs)\n", $class, $slot, basename($f), $name, $element, filesize($f) / 1048576, microtime(true) - $t);
    }
}
echo "done: storage/data/class_videos.json\n";
