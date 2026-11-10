<?php
declare(strict_types=1);

/*
 * Cuts item icons out of the game client's NGUI atlases (Unity project export) and adds the ones the site lacks.
 *
 *   php bin/extract_icons.php <client Assets dir> [--all]
 *
 * For every atlas prefab under bundleresources/interface/atlas/** the sprite list (name, x, y, width, height)
 * is read, the atlas texture is found through material -> texture guids, and each sprite is saved as PNG.
 * Only icons that data/game_items.json needs and public/assets/items(_new) does not have are written
 * (to public/assets/items_new/), unless --all is given. Run bin/build_game_items.php afterwards.
 */

[$_, $assets] = $argv + [null, null];
if (!$assets || !is_dir($assets)) {
    fwrite(STDERR, "usage: php bin/extract_icons.php <client Assets dir> [--all]\n");
    exit(1);
}
$all = in_array('--all', $argv, true);
$root = dirname(__DIR__);
$assets = rtrim(str_replace('\\', '/', $assets), '/');

// guid -> file, for materials and textures
function guid_index(string $dir, string $ext): array
{
    $out = [];
    foreach (glob("$dir/*.$ext.meta") ?: [] as $meta) {
        if (preg_match('/^guid: ([a-f0-9]{32})/m', (string) file_get_contents($meta, false, null, 0, 300), $m)) {
            $out[$m[1]] = substr($meta, 0, -5);
        }
    }
    return $out;
}
$materials = guid_index("$assets/Material", 'mat');
$textures = guid_index("$assets/Texture2D", 'png');

// Which icons are wanted
$have = [];
foreach (['items', 'items_new'] as $d) {
    foreach (glob("$root/public/assets/$d/*.png") ?: [] as $f) {
        $have[strtolower(basename($f, '.png'))] = true;
    }
}
$wanted = [];
$game = json_decode((string) @file_get_contents("$root/data/game_items.json"), true)['items'] ?? [];
foreach ($game as $it) {
    $ic = (string) ($it['ic'] ?? '');
    if ($ic !== '' && !isset($have[strtolower($ic)])) {
        $wanted[strtolower($ic)] = $ic;
    }
}
echo count($wanted), " icon names are missing on the site\n";

$outDir = "$root/public/assets/items_new";
$written = 0;
$found = [];
foreach (glob("$assets/bundleresources/interface/atlas/*/*.prefab") ?: [] as $prefab) {
    $yaml = (string) file_get_contents($prefab);
    if (!preg_match('/^\s+material: \{fileID: \d+, guid: ([a-f0-9]{32})/m', $yaml, $mm) || !isset($materials[$mm[1]])) {
        continue;
    }
    if (!preg_match('/m_Texture: \{fileID: \d+, guid: ([a-f0-9]{32})/', (string) file_get_contents($materials[$mm[1]]), $tm) || !isset($textures[$tm[1]])) {
        continue;
    }
    $atlas = @imagecreatefrompng($textures[$tm[1]]);
    if ($atlas === false) {
        continue;
    }
    imagesavealpha($atlas, true);
    preg_match_all('/- name: (\S+)\s+x: (\d+)\s+y: (\d+)\s+width: (\d+)\s+height: (\d+)/', $yaml, $sprites, PREG_SET_ORDER);
    $n = 0;
    foreach ($sprites as [, $name, $x, $y, $w, $h]) {
        // Some sprites are named with the extension ("Korea_Item_SengDanShu_Ico.png"); the item data has the bare name.
        $name = preg_replace('/\.png$/i', '', $name) ?? $name;
        $key = strtolower($name);
        if ((!$all && !isset($wanted[$key])) || isset($found[$key]) || (int) $w < 8 || (int) $h < 8 || !preg_match('/^[\w\-.]+$/', $name)) {
            continue;
        }
        // NGUI keeps sprite rectangles in pixels from the top-left corner of the texture.
        $icon = imagecreatetruecolor((int) $w, (int) $h);
        imagealphablending($icon, false);
        imagesavealpha($icon, true);
        imagecopy($icon, $atlas, 0, 0, (int) $x, (int) $y, (int) $w, (int) $h);
        if (imagepng($icon, "$outDir/$name.png", 9)) {
            $found[$key] = true;
            $written++;
            $n++;
        }
        imagedestroy($icon);
    }
    imagedestroy($atlas);
    printf("%-28s %4d sprites, %3d written\n", basename($prefab), count($sprites), $n);
}
$still = array_diff_key($wanted, $found);
echo "written: $written, still missing: ", count($still), $still ? ' (' . implode(', ', array_slice(array_values($still), 0, 40)) . ')' : '', "\n";
