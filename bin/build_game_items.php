<?php
declare(strict_types=1);

/*
 * Builds the list of every item that exists in the game from the client/server data files.
 *
 *   php bin/build_game_items.php                      (client data folder of the Unity project next to the server folder)
 *   php bin/build_game_items.php <client data dir>     (Assets/bundleresources/data: all three inputs are there)
 *   php bin/build_game_items.php <data_base.bytes> <data_path.bytes> <names dir> [--items-txt=<file>]
 *
 *   data_base.bytes   client Assets/bundleresources/data/ or server data/config/ (same file)
 *   data_path.bytes   client Assets/bundleresources/data/ (icon paths)
 *   names dir         folder with <lang>_data_name_essence.bytes (en, ru, zhcn ...)
 *   --items-txt=FILE  also write the old site's adm/items.txt format (id<TAB>name<TAB>icon; unknown icon = the old placeholder)
 *
 * Writes data/game_items.json: {"<itemid>": {"n": {"en": .., "ru": ..}, "q": quality 0-7, "i": "<folder>/<file>.png"|null,
 *                                            "ic": "<icon file name from the game>", "s": max stack, "t": data type,
 *                                            "eq": equipment base stats (see EQUIP_STATS), equipment only}},
 *   "mounts": {"<mount id>": {"n": {..}, "q": quality}}, "suits": {"<suit id>": {"n": {..}}}
 * (mount and suit names from <lang>_data_name_config.bytes in the names dir).
 *
 * File format (DataMan.cs): uint32 version(=1), uint32 dataVersion, then for data types 1..164:
 *   uint32 count, int32 recordSize, count * (uint32 id, uint16 compressedLen), uint32 blobSize, blob.
 * Each record is zlib data of recordSize bytes. Item ("essence") records start with uint32 id, uint32 nameId
 * and end with ITEM_PROP (12 x 4 bytes): quality, drop_model, icon_path, sell_price, pile_num_max, ...
 */

const ESSENCE_TYPES = [
    51 => 'equipment', 56 => 'mount_card', 57 => 'gift_bag', 58 => 'skill_matter', 59 => 'task_dice', 60 => 'enhance_item',
    61 => 'lucky_stone', 62 => 'material', 63 => 'gem', 75 => 'servant_stone', 76 => 'equip_material', 77 => 'minion_material',
    99 => 'mount_equip', 129 => 'equip_soul', 137 => 'random', 150 => 'military_medal', 156 => 'servant_equip',
];
const DT_MAX = 165;
/**
 * EQUIPMENT_ESSENCE (client EQUIPMENT_ESSENCE.cs), after id and nameId: 4-byte fields in this order. Kept: their index.
 *  0 equip_type 1 equip_mask 2-5 models 6 skin_id 7 can_change_color 8 show_suit_flag 9 level 10 combo_id
 *  11 require_gender 12 require_level 13 hp 14 mp 15 min_dmg 16 max_dmg 17 defence 18 hit 19 dodge 20 fight_power
 *  21 prop_ran_id 22 addon_num 23-27 refine/random 28-33 id_prop_storage[6] 34 id_spe_prop 35 id_suit_conf
 *  36 gem_slot_num 37 gem_slot_rand 38 max_enhance_level ... 53 max_advance_level (54 fields, 272-byte record)
 */
const EQUIP_STATS = ['rl' => 12, 'g' => 11, 'hp' => 13, 'mp' => 14, 'dmin' => 15, 'dmax' => 16, 'def' => 17, 'hit' => 18,
    'dodge' => 19, 'fp' => 20, 'suit' => 35, 'gems' => 36, 'slot' => 0];
// Not kept: 9 level (a 1-7 tier, not the level) and 38 max_enhance_level (0/1 in every record, not a level).
/** Configs that only need a name: MOUNT_CONFIG (48, first field mount_quality), SUITE_CONFIG (52). */
const NAMED_CONFIGS = [48 => 'mounts', 52 => 'suits'];
const ITEM_PROP_SIZE = 48;
const NAME_LANGS = ['en', 'ru', 'zhcn'];

$args = array_values(array_filter(array_slice($argv, 1), static fn ($a) => !str_starts_with($a, '--')));
$opts = [];
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--([\w-]+)=(.*)$/', $a, $m)) {
        $opts[$m[1]] = $m[2];
    }
}
$root = dirname(__DIR__);
// One argument = the client data folder (Assets/bundleresources/data: data_base.bytes, data_path.bytes and the name files
// are all there). No argument = that folder of the Unity project next to the server folder (D:\sam\SwordAndMagic3_...).
if (count($args) <= 1) {
    $dir = $args[0] ?? dirname($root, 4) . '/SwordAndMagic3_0_0_full_assets_Unity6/Assets/bundleresources/data';
    if (is_dir($dir)) {
        $args = [$dir . '/data_base.bytes', $dir . '/data_path.bytes', $dir];
        echo "client data: $dir\n";
    }
}
if (count($args) < 3) {
    fwrite(STDERR, "usage: php bin/build_game_items.php [<client data dir> | <data_base.bytes> <data_path.bytes> <names dir>] [--items-txt=FILE]\n");
    exit(1);
}
[$baseFile, $pathFile, $namesDir] = $args;
$before = is_file($root . '/data/game_items.json') ? array_keys((array) (json_decode((string) file_get_contents($root . '/data/game_items.json'), true)['items'] ?? [])) : [];

/** <id> => string, from an IDStringMap file (int32 count; uint32 id, int32 chars, UTF-16LE). */
function read_string_map(string $file): array
{
    $b = (string) file_get_contents($file);
    $pos = 0;
    $n = unpack('V', $b, $pos)[1];
    $pos += 4;
    $out = [];
    for ($i = 0; $i < $n; $i++) {
        ['id' => $id, 'len' => $len] = unpack('Vid/Vlen', $b, $pos);
        $pos += 8;
        $text = mb_convert_encoding(substr($b, $pos, $len * 2), 'UTF-8', 'UTF-16LE');
        $pos += $len * 2;
        $out[$id] = trim(rtrim($text, "\0"));
    }
    return $out;
}

$b = file_get_contents($baseFile);
if ($b === false) {
    fwrite(STDERR, "cannot read $baseFile\n");
    exit(1);
}
$pos = 0;
['ver' => $ver, 'dv' => $dataVersion] = unpack('Vver/Vdv', $b, $pos);
$pos += 8;
if ($ver !== 1) {
    fwrite(STDERR, "unexpected data_base version $ver\n");
    exit(1);
}

$paths = read_string_map($pathFile);
$names = [];
foreach (NAME_LANGS as $lang) {
    $f = rtrim($namesDir, '/\\') . "/{$lang}_data_name_essence.bytes";
    if (is_file($f)) {
        $names[$lang] = read_string_map($f);
    }
}

$iconDirs = ['items', 'items_new'];
$iconIndex = [];
foreach ($iconDirs as $dir) {
    foreach (glob("$root/public/assets/$dir/*.png") ?: [] as $file) {
        $iconIndex[strtolower(basename($file))] ??= "$dir/" . basename($file);
    }
}

$configNames = [];
foreach (NAME_LANGS as $lang) {
    $f = rtrim($namesDir, '/\\') . "/{$lang}_data_name_config.bytes";
    if (is_file($f)) {
        $configNames[$lang] = read_string_map($f);
    }
}
$configs = ['mounts' => [], 'suits' => []];

$items = [];
$stats = ['records' => 0, 'bad' => 0, 'no_name' => 0, 'no_icon' => 0, 'by_type' => []];
for ($dt = 1; $dt < DT_MAX; $dt++) {
    ['n' => $count, 'size' => $size] = unpack('Vn/lsize', $b, $pos);
    $pos += 8;
    if ($count === 0) {
        continue;
    }
    $index = substr($b, $pos, $count * 6);
    $pos += $count * 6;
    $blobSize = unpack('V', $b, $pos)[1];
    $pos += 4;
    $blobStart = $pos;
    $pos += $blobSize;
    if (isset(NAMED_CONFIGS[$dt])) {
        $off = $blobStart;
        for ($i = 0; $i < $count; $i++) {
            ['id' => $id, 'len' => $len] = unpack('Vid/vlen', $index, $i * 6);
            $raw = @gzuncompress(substr($b, $off, $len));
            $off += $len;
            if ($raw === false || strlen($raw) < 12) {
                continue;
            }
            ['name' => $nameId, 'q' => $q] = unpack('x4/Vname/lq', $raw);
            $n = [];
            foreach ($configNames as $lang => $map) {
                if (($map[$nameId] ?? '') !== '') {
                    $n[$lang] = $map[$nameId];
                }
            }
            $configs[NAMED_CONFIGS[$dt]][$id] = ['n' => $n] + ($dt === 48 ? ['q' => max(0, min(7, $q))] : []);
        }
        continue;
    }
    if (!isset(ESSENCE_TYPES[$dt])) {
        continue;
    }
    $off = $blobStart;
    for ($i = 0; $i < $count; $i++) {
        ['id' => $id, 'len' => $len] = unpack('Vid/vlen', $index, $i * 6);
        $raw = @gzuncompress(substr($b, $off, $len));
        $off += $len;
        $stats['records']++;
        if ($raw === false || strlen($raw) < 8 + ITEM_PROP_SIZE) {
            $stats['bad']++;
            continue;
        }
        ['rid' => $rid, 'name' => $nameId] = unpack('Vrid/Vname', $raw);
        $p = unpack('lquality/Vdrop/Vicon/lsell/lpile', $raw, strlen($raw) - ITEM_PROP_SIZE);
        $n = [];
        foreach ($names as $lang => $map) {
            if (($map[$nameId] ?? '') !== '') {
                $n[$lang] = $map[$nameId];
            }
        }
        $iconPath = (string) ($paths[$p['icon']] ?? '');
        // Paths look like "Interface&AtlasSource&Source_Item&gem_dmg_3": the sprite name is the last part.
        $iconName = $iconPath === '' ? '' : basename(str_replace(['\\', '&'], '/', $iconPath));
        $iconName = preg_replace('/\.(png|tga|dds|jpg)$/i', '', $iconName) ?? $iconName;
        $site = $iconName === '' ? null : ($iconIndex[strtolower($iconName . '.png')] ?? null);
        if ($n === []) {
            $stats['no_name']++;
        }
        if ($site === null) {
            $stats['no_icon']++;
        }
        $stats['by_type'][ESSENCE_TYPES[$dt]] = ($stats['by_type'][ESSENCE_TYPES[$dt]] ?? 0) + 1;
        $items[$id] = [
            'n' => $n,
            'q' => max(0, min(7, $p['quality'])),
            'i' => $site,
            'ic' => $iconName,
            's' => max(1, $p['pile']),
            't' => ESSENCE_TYPES[$dt],
        ];
        if ($dt === 51 && strlen($raw) >= 8 + 54 * 4 + ITEM_PROP_SIZE) {
            $v = array_values(unpack('l54', $raw, 8));
            $items[$id]['eq'] = array_map(static fn ($i) => $v[$i], EQUIP_STATS);
        }
        if ($rid !== $id) {
            $items[$id]['rid'] = $rid; // should never happen; kept to notice a broken file
        }
    }
}
ksort($items);

$out = $root . '/data/game_items.json';
@mkdir(dirname($out), 0775, true);
file_put_contents($out, json_encode([
    'source' => basename($baseFile),
    'data_version' => $dataVersion,
    'built_at' => gmdate('c'),
    'items' => $items,
    'mounts' => $configs['mounts'],
    'suits' => $configs['suits'],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

if (!empty($opts['items-txt'])) {
    // The old site's adm/items.txt: header + EXP/Gold/Diamonds pseudo items + id<TAB>name (ru, else en)<TAB>icon file.
    $lines = ["id\tname\tico_path", "-3\tEXP\tEXP.png", "-2\tGold\tGold.png", "-1\tBlue Diamonds\tItem_Diamond_Blue.png"];
    foreach ($items as $id => $it) {
        $name = str_replace(["\t", "\r", "\n"], ' ', $it['n']['ru'] ?? $it['n']['en'] ?? ('#' . $id));
        $lines[] = $id . "\t" . $name . "\t" . ($it['i'] !== null ? basename($it['i']) : 'Korea_Item_World_Ico.png');
    }
    file_put_contents($opts['items-txt'], implode("\n", $lines) . "\n");
}

printf("data version %d: %d items (%d records, %d unreadable), without name: %d, icon missing on the site: %d\n",
    $dataVersion, count($items), $stats['records'], $stats['bad'], $stats['no_name'], $stats['no_icon']);
printf("  mounts (names) %d, suits %d\n", count($configs['mounts']), count($configs['suits']));
foreach ($stats['by_type'] as $t => $c) {
    printf("  %-16s %d\n", $t, $c);
}
echo "-> $out\n";
// What changed since the previous file: new item ids with their names (the shop form and searches see them at once).
if ($before !== []) {
    $new = array_diff(array_keys($items), $before);
    printf("new items: %d, gone: %d\n", count($new), count(array_diff($before, array_keys($items))));
    foreach ($new as $id) {
        printf("  %d  %s / %s%s\n", $id, $items[$id]['n']['en'] ?? '', $items[$id]['n']['ru'] ?? '',
            $items[$id]['i'] === null ? '  (no icon on the site: run bin/extract_icons.php)' : '');
    }
}
