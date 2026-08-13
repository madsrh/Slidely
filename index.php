<?php
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');
header('Content-Type: text/html; charset=UTF-8');

// ===================================================================
// Display page. Sends every ENABLED slide together with its schedule
// (date + time of day). slideshow.js decides live which ones are in
// their window right now, so time-of-day scheduling works without any
// page reload.
// ===================================================================
$DEFAULTS = [
    'defaultDuration'    => 5,
    'transitionDuration' => 2,
    'transitionType'     => 'fade',
    'shuffle'            => false,
    'maxItems'           => 200,
    'location'           => '',
];
$config = $DEFAULTS;
if (is_file('config.json')) {
    $j = json_decode(file_get_contents('config.json'), true);
    if (is_array($j)) $config = array_merge($DEFAULTS, $j);
}

$countOverride = filter_input(INPUT_GET, 'count', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]);
if ($countOverride) $config['maxItems'] = $countOverride;

$IMG = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
$VID = ['mp4', 'webm', 'mov', 'm4v', 'ogv'];
$isVideo = fn($f) => in_array(strtolower(pathinfo($f, PATHINFO_EXTENSION)), $VID, true);
$isMedia = fn($f) => in_array(strtolower(pathinfo($f, PATHINFO_EXTENSION)), array_merge($IMG, $VID), true);

$all = glob('*') ?: [];
$lower = [];
foreach ($all as $f) $lower[strtolower($f)] = $f;

// ---- Items from playlist, or a plain folder scan as fallback -------
$items = [];
if (is_file('playlist.json')) {
    $j = json_decode(file_get_contents('playlist.json'), true);
    if (is_array($j)) $items = $j;
} else {
    foreach ($all as $f) {
        if (is_file($f) && $isMedia($f)) $items[] = ['file' => $f, 'enabled' => true];
    }
}

// ---- Keep enabled + existing; pass schedule through to the browser -
$slides = [];
foreach ($items as $it) {
    $f = $it['file'] ?? '';
    if ($f === '' || !is_file($f) || !$isMedia($f)) continue;
    if (array_key_exists('enabled', $it) && !$it['enabled']) continue;

    if ($isVideo($f)) {
        $slides[] = [
            'type' => 'video', 'src' => $f, 'duration' => 0,      // video always plays in full
            'start' => $it['start'] ?? '', 'startTime' => $it['startTime'] ?? '',
            'end'   => $it['end'] ?? '',   'endTime'   => $it['endTime'] ?? '',
        ];
    } else {
        $webp = null;
        if (strtolower(pathinfo($f, PATHINFO_EXTENSION)) !== 'webp') {
            $twin = preg_replace('/\.(jpe?g|png|gif)$/i', '.webp', $f);
            if (isset($lower[strtolower($twin)])) $webp = $lower[strtolower($twin)];
        }
        $dur = isset($it['duration']) ? (int) $it['duration'] : 0;
        $slides[] = [
            'type' => 'image', 'src' => $f, 'webp' => $webp,
            'duration' => $dur > 0 ? $dur : (int) $config['defaultDuration'],
            'start' => $it['start'] ?? '', 'startTime' => $it['startTime'] ?? '',
            'end'   => $it['end'] ?? '',   'endTime'   => $it['endTime'] ?? '',
        ];
    }
}

$settings = [
    'transition'     => (float)  $config['transitionDuration'],
    'transitionType' => (string) $config['transitionType'],
    'shuffle'        => (bool)   $config['shuffle'],
    'maxItems'       => (int)    $config['maxItems'],
];
$loc = trim((string) ($config['location'] ?? ''));
$pageTitle = $loc !== '' ? 'Slidely · ' . $loc : 'Slidely';
$flags = JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
?>
<!DOCTYPE html>
<html lang="da">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
  <link rel="stylesheet" href="slideshow.css">
</head>
<body>
  <div id="slideshow"></div>
  <script>
    window.SLIDES   = <?= json_encode($slides,   $flags) ?>;
    window.SETTINGS = <?= json_encode($settings, $flags) ?>;
  </script>
  <script src="slideshow.js"></script>
</body>
</html>
