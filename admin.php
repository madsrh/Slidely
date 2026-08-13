<?php
declare(strict_types=1);
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE & ~E_WARNING);
session_start();

// ===================================================================
// Slidely dashboard — login + backend actions + UI in one file.
// ===================================================================

// >>> Change this password. Anyone with it can manage the screen. <<<
const ADMIN_PASSWORD = 'slidely';

const IMG_EXT  = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
const VID_EXT  = ['mp4', 'webm', 'mov', 'm4v', 'ogv'];
const PLAYLIST = 'playlist.json';
const CONFIG   = 'config.json';

$DEFAULT_CONFIG = [
    'defaultDuration'    => 5,
    'transitionDuration' => 2,
    'transitionType'     => 'fade',
    'shuffle'            => false,
    'maxItems'           => 200,
    'location'           => '',
    'theme'              => 'light',
];

// -------------------------------------------------------------------
// Login
// -------------------------------------------------------------------
if (isset($_GET['logout'])) { session_destroy(); header('Location: admin.php'); exit; }

$loginError = false;
if (isset($_POST['login_password'])) {
    if (hash_equals(ADMIN_PASSWORD, (string) $_POST['login_password'])) {
        $_SESSION['auth'] = true;
        header('Location: admin.php');
        exit;
    }
    $loginError = true;
}
$authed = !empty($_SESSION['auth']);

// -------------------------------------------------------------------
// Helpers
// -------------------------------------------------------------------
function ext_of(string $f): string { return strtolower(pathinfo($f, PATHINFO_EXTENSION)); }
function is_media(string $f): bool { $e = ext_of($f); return in_array($e, IMG_EXT, true) || in_array($e, VID_EXT, true); }
function type_of(string $f): string { return in_array(ext_of($f), VID_EXT, true) ? 'video' : 'image'; }
function date_ok($v): bool { return is_string($v) && (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $v); }
function time_ok($v): bool { return is_string($v) && (bool) preg_match('/^\d{2}:\d{2}$/', $v); }

function load_config(array $def): array {
    if (is_file(CONFIG)) {
        $j = json_decode((string) file_get_contents(CONFIG), true);
        if (is_array($j)) return array_merge($def, $j);
    }
    return $def;
}
function save_config(array $c): void {
    file_put_contents(CONFIG, json_encode($c, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
}

function scan_files(): array {
    $all = glob('*') ?: [];
    $lower = [];
    foreach ($all as $f) $lower[strtolower($f)] = $f;
    $out = [];
    foreach ($all as $f) {
        if (!is_file($f) || !is_media($f)) continue;
        if (ext_of($f) === 'webp') {
            $base = preg_replace('/\.webp$/i', '', $f);
            foreach (['jpg', 'jpeg', 'png', 'gif'] as $e) {
                if (isset($lower[strtolower("$base.$e")])) continue 2;
            }
        }
        $out[] = $f;
    }
    return $out;
}

function normalize_item(array $it, string $f): array {
    return [
        'file'      => $f,
        'type'      => type_of($f),
        'ext'       => ext_of($f),
        'size'      => is_file($f) ? (int) filesize($f) : 0,
        'enabled'   => array_key_exists('enabled', $it) ? (bool) $it['enabled'] : true,
        'start'     => date_ok($it['start'] ?? null)     ? $it['start']     : '',
        'startTime' => time_ok($it['startTime'] ?? null) ? $it['startTime'] : '',
        'end'       => date_ok($it['end'] ?? null)       ? $it['end']       : '',
        'endTime'   => time_ok($it['endTime'] ?? null)   ? $it['endTime']   : '',
        'duration'  => isset($it['duration']) ? max(0, (int) $it['duration']) : 0,
    ];
}

function new_item(string $f, array $config): array {
    $it = normalize_item([], $f);
    $it['start'] = (new DateTime('today'))->format('Y-m-d');
    $it['end']   = (new DateTime('tomorrow'))->format('Y-m-d');
    $it['duration'] = type_of($f) === 'video' ? 0 : (int) $config['defaultDuration'];
    return $it;
}

function sync_playlist(array $config): array {
    $stored = [];
    if (is_file(PLAYLIST)) {
        $j = json_decode((string) file_get_contents(PLAYLIST), true);
        if (is_array($j)) $stored = $j;
    }
    $files = scan_files();
    $result = [];
    foreach ($stored as $it) {
        $f = $it['file'] ?? '';
        if ($f !== '' && in_array($f, $files, true)) $result[] = normalize_item($it, $f);
    }
    $known = array_column($result, 'file');
    foreach ($files as $f) {
        if (!in_array($f, $known, true)) $result[] = new_item($f, $config);
    }
    return $result;
}

function persist_playlist(array $config): array {
    $synced = sync_playlist($config);
    save_playlist($synced);
    return $synced;
}

function save_playlist(array $items): array {
    $clean = [];
    foreach ($items as $it) {
        $f = $it['file'] ?? '';
        if ($f === '') continue;
        $clean[] = [
            'file'      => $f,
            'enabled'   => (bool) ($it['enabled'] ?? true),
            'start'     => date_ok($it['start'] ?? null)     ? $it['start']     : '',
            'startTime' => time_ok($it['startTime'] ?? null) ? $it['startTime'] : '',
            'end'       => date_ok($it['end'] ?? null)       ? $it['end']       : '',
            'endTime'   => time_ok($it['endTime'] ?? null)   ? $it['endTime']   : '',
            'duration'  => max(0, (int) ($it['duration'] ?? 0)),
        ];
    }
    file_put_contents(PLAYLIST, json_encode($clean, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    return $clean;
}

function sanitize_filename(string $name): string {
    $name = basename($name);
    $name = preg_replace('/[^\p{L}\p{N}._ -]/u', '_', $name) ?? 'fil';
    $name = trim($name);
    if ($name === '' || $name === '.' || $name === '..') $name = 'fil';
    return $name;
}
function unique_name(string $name): string {
    if (!file_exists($name)) return $name;
    $ext  = pathinfo($name, PATHINFO_EXTENSION);
    $base = pathinfo($name, PATHINFO_FILENAME);
    $i = 1;
    do { $cand = $base . '-' . $i . ($ext ? '.' . $ext : ''); $i++; } while (file_exists($cand));
    return $cand;
}

$config = load_config($DEFAULT_CONFIG);

// -------------------------------------------------------------------
// JSON API (requires login)
// -------------------------------------------------------------------
$action = $_GET['action'] ?? '';
if ($action !== '') {
    header('Content-Type: application/json; charset=UTF-8');
    if (!$authed) { http_response_code(401); echo json_encode(['ok' => false, 'error' => 'auth']); exit; }

    if ($action === 'state') {
        echo json_encode(['ok' => true, 'playlist' => persist_playlist($config), 'config' => $config, 'writable' => is_writable('.')]);
        exit;
    }

    if ($action === 'upload') {
        $saved = [];
        $errors = [];
        if (!empty($_FILES['files']) && is_array($_FILES['files']['name'])) {
            $F = $_FILES['files'];
            $n = count($F['name']);
            for ($i = 0; $i < $n; $i++) {
                if ($F['error'][$i] !== UPLOAD_ERR_OK) { $errors[] = $F['name'][$i]; continue; }
                $orig = (string) $F['name'][$i];
                if (!is_media($orig)) { $errors[] = $orig . ' — filtype ikke tilladt'; continue; }
                $name = unique_name(sanitize_filename($orig));
                if (move_uploaded_file($F['tmp_name'][$i], $name)) $saved[] = $name;
                else $errors[] = $orig . ' — kunne ikke gemmes';
            }
        }
        echo json_encode(['ok' => true, 'saved' => $saved, 'errors' => $errors, 'playlist' => persist_playlist($config)]);
        exit;
    }

    if ($action === 'save') {
        $in = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($in)) { http_response_code(400); echo json_encode(['ok' => false, 'error' => 'Ugyldige data']); exit; }

        if (isset($in['config']) && is_array($in['config'])) {
            $c = array_merge($config, $in['config']);
            $c['defaultDuration']    = max(1, (int) $c['defaultDuration']);
            $c['transitionDuration'] = max(0, (float) $c['transitionDuration']);
            $c['transitionType']     = in_array($c['transitionType'] ?? '', ['fade', 'slide', 'overexpose', 'random', 'none'], true) ? $c['transitionType'] : 'fade';
            $c['shuffle']            = (bool) $c['shuffle'];
            $c['maxItems']           = max(1, (int) $c['maxItems']);
            $c['theme']              = in_array($c['theme'] ?? '', ['light', 'dark'], true) ? $c['theme'] : 'light';
            $loc = trim(strip_tags((string) ($c['location'] ?? '')));
            $loc = preg_replace('/^(.{0,60}).*$/us', '$1', $loc);
            $c['location'] = is_string($loc) ? $loc : '';
            save_config($c);
            $config = $c;
        }

        if (isset($in['playlist']) && is_array($in['playlist'])) {
            $existing = scan_files();
            $ordered  = [];
            foreach ($in['playlist'] as $it) {
                $f = $it['file'] ?? '';
                if ($f !== '' && in_array($f, $existing, true)) $ordered[] = normalize_item($it, $f);
            }
            $known = array_column($ordered, 'file');
            foreach ($existing as $f) if (!in_array($f, $known, true)) $ordered[] = new_item($f, $config);
            save_playlist($ordered);
        }
        echo json_encode(['ok' => true, 'config' => $config]);
        exit;
    }

    if ($action === 'delete') {
        $in = json_decode((string) file_get_contents('php://input'), true);
        $f  = basename((string) ($in['file'] ?? ''));
        if ($f !== '' && is_file($f) && is_media($f)) {
            @unlink($f);
            if (ext_of($f) !== 'webp') {
                $twin = preg_replace('/\.(jpe?g|png|gif)$/i', '.webp', $f);
                if ($twin !== $f && is_file($twin)) @unlink($twin);
            }
        }
        echo json_encode(['ok' => true, 'playlist' => persist_playlist($config)]);
        exit;
    }

    echo json_encode(['ok' => false, 'error' => 'Ukendt handling']);
    exit;
}

// -------------------------------------------------------------------
// Shared theme (light + dark palettes)
// -------------------------------------------------------------------
$THEME = <<<CSS
  :root, html.theme-light {
    color-scheme: light;
    --bg:#eceef2; --panel:#ffffff; --row:#ffffff; --row-hover:#f5f6f9; --line:#e4e6ec;
    --ink:#1b1f27; --ink-dim:#5b636e; --ink-faint:#98a0ab;
    --brand:#6d4bff; --brand-soft:rgba(109,75,255,.10); --brand-line:rgba(109,75,255,.45);
    --on:#2fb673; --danger:#dc4a3f; --danger-soft:rgba(220,74,63,.10);
    --input-bg:#ffffff; --switch-off:#cdd2da; --thumb-bg:#eaecf0;
    --header-bg:rgba(255,255,255,.9); --glow:rgba(109,75,255,.05); --shadow:rgba(20,24,33,.16);
  }
  html.theme-dark {
    color-scheme: dark;
    --bg:#15121d; --panel:#1e1a29; --row:#262135; --row-hover:#2d2740; --line:#352e47;
    --ink:#efeaf6; --ink-dim:#a99fbe; --ink-faint:#7b7291;
    --brand:#9b7bff; --brand-soft:rgba(155,123,255,.16); --brand-line:rgba(155,123,255,.55);
    --on:#3ecf8e; --danger:#e2574c; --danger-soft:rgba(226,87,76,.15);
    --input-bg:#120f1a; --switch-off:#3a3350; --thumb-bg:#0c0a12;
    --header-bg:rgba(21,18,29,.85); --glow:rgba(155,123,255,.10); --shadow:rgba(0,0,0,.8);
  }
  * { box-sizing:border-box; }
  html,body { margin:0; }
  body {
    background: radial-gradient(1100px 620px at 82% -12%, var(--glow), transparent 60%), var(--bg);
    color:var(--ink); font-family:system-ui,-apple-system,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;
    line-height:1.45; -webkit-font-smoothing:antialiased; min-height:100vh;
  }
  a { color:inherit; }
  .btn {
    font:inherit; font-size:13.5px; font-weight:600; cursor:pointer;
    border:1px solid var(--line); background:var(--row); color:var(--ink);
    padding:9px 14px; border-radius:9px; text-decoration:none; display:inline-flex; align-items:center; gap:7px;
    transition:background .15s,border-color .15s; white-space:nowrap;
  }
  .btn:hover { background:var(--row-hover); border-color:var(--brand-line); }
  .btn:focus-visible { outline:2px solid var(--brand); outline-offset:2px; }
  .btn.ghost { background:transparent; }
  .wordmark { font-weight:800; letter-spacing:-.01em; font-size:19px; }
  .wordmark .dot { color:var(--brand); }
CSS;

$themeClass = 'theme-' . ($config['theme'] === 'dark' ? 'dark' : 'light');

// -------------------------------------------------------------------
// Login screen
// -------------------------------------------------------------------
if (!$authed) {
    ?>
    <!DOCTYPE html>
    <html lang="da" class="<?= $themeClass ?>">
    <head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Slidely — log ind</title>
    <style>
      <?= $THEME ?>
      .wrap { min-height:100vh; display:grid; place-items:center; padding:24px; }
      .login {
        width:100%; max-width:340px; background:var(--panel); border:1px solid var(--line);
        border-radius:16px; padding:32px 28px; text-align:center;
        box-shadow:0 20px 60px -30px var(--shadow);
      }
      .login .wordmark { font-size:26px; margin-bottom:4px; }
      .login p { color:var(--ink-dim); font-size:14px; margin:0 0 22px; }
      .login input {
        width:100%; font:inherit; font-size:15px; color:var(--ink); background:var(--input-bg);
        border:1px solid var(--line); border-radius:10px; padding:12px 14px; text-align:center; margin-bottom:12px;
      }
      .login input:focus-visible { outline:2px solid var(--brand); outline-offset:1px; }
      .login button {
        width:100%; font:inherit; font-size:15px; font-weight:700; cursor:pointer; color:#fff;
        background:var(--brand); border:none; border-radius:10px; padding:12px 14px;
      }
      .login button:hover { filter:brightness(1.07); }
      .err { color:var(--danger); font-size:13px; margin:2px 0 12px; min-height:1em; }
    </style>
    </head>
    <body>
      <div class="wrap">
        <form class="login" method="post" autocomplete="off">
          <div class="wordmark">Slide<span class="dot">ly</span></div>
          <p>Log ind for at styre skærmen</p>
          <input type="password" name="login_password" placeholder="Adgangskode" autofocus>
          <?php if ($loginError): ?><div class="err">Forkert adgangskode</div><?php endif; ?>
          <button type="submit">Log ind</button>
        </form>
      </div>
    </body>
    </html>
    <?php
    exit;
}

// -------------------------------------------------------------------
// Dashboard
// -------------------------------------------------------------------
?>
<!DOCTYPE html>
<html lang="da" class="<?= $themeClass ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Slidely</title>
<style>
  <?= $THEME ?>

  header {
    display:flex; align-items:center; justify-content:space-between; gap:12px;
    padding:16px clamp(14px,4vw,36px); border-bottom:1px solid var(--line);
    position:sticky; top:0; z-index:20; backdrop-filter:blur(8px); background:var(--header-bg);
  }
  .brand { display:flex; align-items:center; gap:10px; min-width:0; }
  .live-dot { width:10px; height:10px; border-radius:50%; background:var(--on); box-shadow:0 0 0 0 rgba(47,182,115,.55); animation:pulse 2.4s ease-out infinite; flex:none; }
  @keyframes pulse { 0%{box-shadow:0 0 0 0 rgba(47,182,115,.45);} 70%{box-shadow:0 0 0 8px rgba(47,182,115,0);} 100%{box-shadow:0 0 0 0 rgba(47,182,115,0);} }
  .loc { color:var(--ink-dim); font-size:13px; font-weight:600; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
  .header-right { display:flex; align-items:center; gap:8px; flex:none; }
  .save-state { font-size:12.5px; color:var(--ink-dim); min-width:92px; text-align:right; transition:color .2s; }
  .save-state.saving { color:var(--brand); }
  .icon-btn { font-size:15px; padding:9px 11px; }

  main { max-width:1180px; margin:0 auto; padding:clamp(14px,3vw,28px) clamp(14px,4vw,36px) 60px; }
  .card { background:var(--panel); border:1px solid var(--line); border-radius:14px; padding:6px; box-shadow:0 1px 2px var(--shadow); }

  .notice { margin:8px 8px 0; padding:10px 12px; border-radius:9px; font-size:13px;
    background:var(--danger-soft); color:var(--danger); border:1px solid var(--brand-line); border-color:rgba(220,74,63,.4); }

  .dropzone {
    margin:8px; padding:18px; text-align:center; cursor:pointer;
    border:1.5px dashed var(--line); border-radius:10px; color:var(--ink-dim);
    transition:border-color .15s,background .15s,color .15s;
  }
  .dropzone:hover, .dropzone.over { border-color:var(--brand-line); background:var(--brand-soft); color:var(--ink); }
  .dropzone strong { color:var(--ink); font-weight:600; }
  .dropzone small { display:block; margin-top:4px; font-size:12px; color:var(--ink-faint); }
  .dropzone.uploading { border-style:solid; border-color:var(--brand-line); color:var(--brand); }

  #list { padding:2px 8px 8px; }

  /* one clean row; wraps controls to a new line only when space runs out */
  .row {
    display:flex; align-items:center; gap:13px; flex-wrap:wrap; row-gap:11px;
    padding:11px 13px; border-radius:11px; border:1px solid var(--line); border-left:3px solid transparent;
    background:var(--row); margin:9px 0; transition:background .12s,opacity .12s;
  }
  .row:hover { background:var(--row-hover); }
  .row.dragging { opacity:.45; }
  .row.st-live { border-left-color:var(--on); }
  .row.st-scheduled { border-left-color:var(--brand); }
  .row.st-ended { border-left-color:var(--danger); }
  .row.st-off { opacity:.6; }

  .handle { cursor:grab; color:var(--ink-faint); font-size:17px; user-select:none; flex:none; padding:2px; }
  .handle:active { cursor:grabbing; }
  .thumb { width:78px; height:50px; border-radius:7px; overflow:hidden; background:var(--thumb-bg); position:relative; border:1px solid var(--line); flex:none; }
  .thumb img, .thumb video { width:100%; height:100%; object-fit:cover; display:block; }
  .thumb .vbadge { position:absolute; left:4px; bottom:4px; font-size:9.5px; font-weight:700; letter-spacing:.06em; background:rgba(0,0,0,.66); color:#fff; padding:1px 5px; border-radius:4px; }

  .meta { flex:1 1 200px; min-width:0; }
  .name { font-weight:600; font-size:14px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
  .sub { margin-top:3px; font-size:12px; color:var(--ink-faint); display:flex; align-items:center; gap:8px; flex-wrap:wrap; }
  .sub .status { display:inline-flex; align-items:center; gap:5px; font-weight:600; }
  .sub .status .dot { width:7px; height:7px; border-radius:50%; }
  .st-live .status { color:var(--on); } .st-live .status .dot { background:var(--on); }
  .st-scheduled .status { color:var(--brand); } .st-scheduled .status .dot { border:1.5px solid var(--brand); }
  .st-off .status { color:var(--ink-faint); } .st-off .status .dot { background:var(--ink-faint); }
  .st-ended .status { color:var(--danger); } .st-ended .status .dot { background:var(--danger); }

  .controls { display:flex; align-items:flex-end; gap:11px; flex:none; }
  .field { display:flex; flex-direction:column; gap:3px; }
  .field > label { font-size:10px; letter-spacing:.06em; text-transform:uppercase; color:var(--ink-faint); font-weight:700; }
  .field.sw { align-items:center; }
  .pair { display:flex; gap:5px; }
  input[type=date], input[type=time], input[type=number], select, input[type=text] {
    font:inherit; font-size:12.5px; color:var(--ink); background:var(--input-bg);
    border:1px solid var(--line); border-radius:7px; padding:6px 7px;
  }
  input[type=date] { width:120px; }
  input[type=time] { width:78px; }
  .field.dur input[type=number] { width:56px; }
  input:focus-visible, select:focus-visible { outline:2px solid var(--brand); outline-offset:1px; }

  .switch { position:relative; width:38px; height:22px; flex:none; }
  .switch input { opacity:0; width:0; height:0; }
  .slider { position:absolute; inset:0; cursor:pointer; background:var(--switch-off); border-radius:999px; transition:background .15s; }
  .slider::before { content:""; position:absolute; width:16px; height:16px; left:3px; top:3px; background:#fff; border-radius:50%; transition:transform .15s; box-shadow:0 1px 2px rgba(0,0,0,.25); }
  .switch input:checked + .slider { background:var(--on); }
  .switch input:checked + .slider::before { transform:translateX(16px); }
  .switch input:focus-visible + .slider { outline:2px solid var(--on); outline-offset:2px; }

  .del { background:none; border:none; color:var(--ink-faint); cursor:pointer; font-size:16px; padding:7px; border-radius:7px; line-height:1; transition:color .12s,background .12s; align-self:center; }
  .del:hover { color:var(--danger); background:var(--danger-soft); }
  .del:focus-visible { outline:2px solid var(--danger); outline-offset:1px; }

  .empty { padding:34px 20px; text-align:center; color:var(--ink-dim); }
  .empty strong { display:block; color:var(--ink); font-size:15px; margin-bottom:4px; }

  @media (max-width:560px){
    .thumb { width:64px; height:42px; }
    .save-state { display:none; }
    .meta { flex-basis:120px; }
    .controls { flex-wrap:wrap; }
  }

  /* settings modal */
  .modal { position:fixed; inset:0; z-index:50; display:grid; place-items:center; padding:18px; }
  .modal[hidden] { display:none; }
  .modal-backdrop { position:absolute; inset:0; background:rgba(9,7,14,.5); backdrop-filter:blur(3px); }
  .modal-card {
    position:relative; width:100%; max-width:430px; background:var(--panel);
    border:1px solid var(--line); border-radius:16px; box-shadow:0 24px 70px -30px var(--shadow);
    animation:pop .14s ease-out; max-height:90vh; overflow:auto;
  }
  @keyframes pop { from{transform:translateY(6px) scale(.99); opacity:0;} to{transform:none; opacity:1;} }
  .modal-head { display:flex; align-items:center; justify-content:space-between; padding:16px 18px; border-bottom:1px solid var(--line); font-weight:700; position:sticky; top:0; background:var(--panel); }
  .modal-close { background:none; border:none; color:var(--ink-dim); font-size:16px; cursor:pointer; padding:6px; border-radius:7px; }
  .modal-close:hover { color:var(--ink); background:var(--row-hover); }
  .set-list { padding:6px 18px 16px; display:flex; flex-direction:column; }
  .set-row { display:flex; align-items:center; justify-content:space-between; gap:14px; padding:13px 0; border-bottom:1px solid var(--line); }
  .set-row:last-child { border-bottom:none; }
  .set-row .lab { font-size:14px; min-width:0; }
  .set-row .lab small { display:block; color:var(--ink-faint); font-size:11.5px; margin-top:2px; }
  .set-row.stack { flex-direction:column; align-items:stretch; gap:8px; }
  .set-row input[type=number] { width:78px; }
  .set-row input[type=text] { width:100%; }
  .set-row select { min-width:140px; }
</style>
</head>
<body>
<header>
  <div class="brand">
    <span class="live-dot" aria-hidden="true"></span>
    <span class="wordmark">Slide<span class="dot">ly</span></span>
    <span class="loc" id="locLabel"></span>
  </div>
  <div class="header-right">
    <span class="save-state" id="saveState">Alt er gemt</span>
    <button class="btn ghost icon-btn" id="settingsBtn" aria-haspopup="dialog" title="Indstillinger" aria-label="Indstillinger">⚙</button>
    <a class="btn" href="index.php" target="_blank" rel="noopener">Åbn skærm ↗</a>
    <a class="btn ghost" href="admin.php?logout=1">Log ud</a>
  </div>
</header>

<main>
  <section class="card">
    <div id="notice"></div>
    <div class="dropzone" id="dropzone" tabindex="0" role="button" aria-label="Tilføj billeder eller video">
      <strong>Tilføj billeder eller video</strong>
      <small>Træk filer hertil, eller klik for at vælge · JPG, PNG, GIF, WEBP, MP4, WEBM</small>
      <input type="file" id="fileInput" multiple accept="image/*,video/*" hidden>
    </div>
    <div id="list"><div class="empty">Indlæser…</div></div>
  </section>
</main>

<div class="modal" id="settingsModal" hidden>
  <div class="modal-backdrop" data-close></div>
  <div class="modal-card" role="dialog" aria-modal="true" aria-label="Indstillinger">
    <div class="modal-head"><span>Indstillinger</span><button class="modal-close" data-close aria-label="Luk">✕</button></div>
    <div class="set-list" id="settings"></div>
  </div>
</div>

<script src="admin.js"></script>
</body>
</html>
