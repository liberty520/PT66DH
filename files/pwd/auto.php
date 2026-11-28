<?php
/*
 * [二次开发] 本文件在原版 LyLme Spage 基础上修改/新增，改动说明见 docs/修改清单.md
 * 原项目：https://github.com/LyLme/lylme_spage （Apache License 2.0）
 */
/*
 * 设备授权 / 免密解锁接口（二次开发 2026-11-28）
 * ------------------------------------------------------------
 * 授权链接由后台「授权管理」生成（可自定义、可设有效期与次数）
 * 1) 授权设备：浏览器打开 /pwd/auto.php?k=<授权链接里的 token>
 *    → 校验 token（状态/有效期/次数）→ 建一条设备记录 → 种 nav_owner cookie
 * 2) 手势解锁：首页侧栏「分组」连点 3 次 → POST /pwd/auto.php  action=unlock
 *    → 校验 cookie 签名 + 设备是否被后台删除/停用 → 放开所有加密分组
 * ------------------------------------------------------------
 */
include("../include/common.php");
session_start_safe();

$secretFile = dirname(__DIR__) . '/include/owner_key.php';
$secret     = is_file($secretFile) ? (string) (include $secretFile) : '';
if ($secret === '') {
    $secret = 'nav-owner-fallback-key';
}

$cookieName = 'nav_owner';

/* ---------------- 工具函数 ---------------- */

function auth_ip()
{
    $ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $parts = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
        $first = trim($parts[0]);
        if (filter_var($first, FILTER_VALIDATE_IP)) {
            $ip = $first;
        }
    }
    return substr($ip, 0, 64);
}

function auth_device_label($ua)
{
    $os = '未知设备';
    if (preg_match('/iPhone/i', $ua)) $os = 'iPhone';
    elseif (preg_match('/iPad/i', $ua)) $os = 'iPad';
    elseif (preg_match('/Android/i', $ua)) $os = 'Android';
    elseif (preg_match('/Windows/i', $ua)) $os = 'Windows';
    elseif (preg_match('/Macintosh|Mac OS X/i', $ua)) $os = 'Mac';
    elseif (preg_match('/Linux/i', $ua)) $os = 'Linux';

    $br = '';
    if (preg_match('/MicroMessenger/i', $ua)) $br = '微信';
    elseif (preg_match('/Edg\//i', $ua)) $br = 'Edge';
    elseif (preg_match('/OPR\/|Opera/i', $ua)) $br = 'Opera';
    elseif (preg_match('/Firefox/i', $ua)) $br = 'Firefox';
    elseif (preg_match('/Chrome\//i', $ua)) $br = 'Chrome';
    elseif (preg_match('/Safari/i', $ua)) $br = 'Safari';

    return $br !== '' ? ($os . ' · ' . $br) : $os;
}

function auth_set_cookie($cookieName, $uuid, $secret)
{
    if (headers_sent()) {
        return;
    }
    $https = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
    setcookie($cookieName, $uuid . '.' . hash_hmac('sha256', $uuid, $secret), array(
        'expires'  => time() + 31536000,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ));
}

/**
 * 按 cookie 找设备；兼容旧版单一签名 cookie（自动迁移为设备记录）
 * @return array|null
 */
function auth_current_device($DB, $secret, $cookieName)
{
    $raw = isset($_COOKIE[$cookieName]) ? (string) $_COOKIE[$cookieName] : '';
    if ($raw === '') {
        return null;
    }

    // 新格式：uuid.signature
    if (strpos($raw, '.') !== false) {
        list($uuid, $sig) = explode('.', $raw, 2);
        if (!preg_match('/^[a-f0-9]{32}$/', $uuid)) {
            return null;
        }
        if (!hash_equals(hash_hmac('sha256', $uuid, $secret), $sig)) {
            return null;
        }
        $row = $DB->get_row("SELECT * FROM `lylme_auth_devices` WHERE `uuid` = '" . $DB->escape($uuid) . "' LIMIT 1");
        if (!$row || (int) $row['status'] !== 1) {
            return null;
        }
        return $row;
    }

    // 旧格式：校验通过后自动登记成设备并换新 cookie
    $legacySig = hash_hmac('sha256', 'nav-owner-v1', $secret);
    if (hash_equals($legacySig, $raw)) {
        $uuid = bin2hex(random_bytes(16));
        $ua   = substr(isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '', 0, 255);
        $ip   = auth_ip();
        $now  = time();
        $name = auth_device_label($ua) . '（迁移）';
        $sql  = "INSERT INTO `lylme_auth_devices` (`uuid`, `token_id`, `token`, `name`, `ua`, `ip`, `last_ip`, `status`, `created_at`, `last_seen_at`)"
            . " VALUES ('" . $DB->escape($uuid) . "', 0, '', '" . $DB->escape($name) . "', '" . $DB->escape($ua) . "',"
            . " '" . $DB->escape($ip) . "', '" . $DB->escape($ip) . "', 1, " . $now . ", " . $now . ")";
        if (!$DB->query($sql)) {
            return null;
        }
        auth_set_cookie($cookieName, $uuid, $secret);
        return $DB->get_row("SELECT * FROM `lylme_auth_devices` WHERE `uuid` = '" . $DB->escape($uuid) . "' LIMIT 1");
    }
    return null;
}

/** 放开全部加密分组 */
function auth_unlock_all($DB)
{
    $ids = array();
    $rs  = $DB->query("SELECT `pwd_id` FROM `lylme_pwd`");
    if ($rs) {
        while ($row = $DB->fetch($rs)) {
            $ids[] = (int) $row['pwd_id'];
        }
    }
    $_SESSION['list'] = $ids;
    $_SESSION['pass'] = 1;
    if (function_exists('session_regenerate_id')) {
        @session_regenerate_id(true);
        $_SESSION['list'] = $ids;
        $_SESSION['pass'] = 1;
    }
    return $ids;
}

function auth_page($title, $html)
{
    header('Content-Type:text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</title>'
        . '<style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;'
        . 'background:#f5f7f9;color:#2b3440;font:15px/1.7 -apple-system,"Segoe UI",sans-serif;padding:20px}'
        . '.box{background:#fff;border-radius:14px;padding:28px 26px;max-width:460px;width:100%;box-shadow:0 8px 30px rgba(0,0,0,.07)}'
        . 'h1{font-size:18px;margin:0 0 12px}p{margin:6px 0;color:#5f6b7a}a.btn{display:inline-block;margin-top:16px;'
        . 'background:#07C160;color:#fff;text-decoration:none;padding:10px 18px;border-radius:10px}'
        . 'code{background:#f2f6f3;border-radius:6px;padding:1px 6px}</style></head><body>'
        . '<div class="box"><h1>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h1>' . $html
        . '<a class="btn" href="../">返回首页</a></div></body></html>';
    exit;
}

/* ---------------- 1. 用授权链接授权设备 ---------------- */

if (isset($_GET['k'])) {
    $token = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $_GET['k']);

    if ($token === '') {
        http_response_code(403);
        auth_page('授权链接无效', '<p>链接里没有有效的授权码。</p>');
    }

    $row = $DB->get_row("SELECT * FROM `lylme_auth_tokens` WHERE `token` = '" . $DB->escape($token) . "' LIMIT 1");
    if (!$row) {
        http_response_code(403);
        auth_page('授权链接无效', '<p>该链接不存在或已被删除，请到后台「授权管理」重新生成。</p>');
    }
    if ((int) $row['status'] !== 1) {
        http_response_code(403);
        auth_page('授权链接已停用', '<p>该链接已被管理员停用。</p>');
    }
    if ((int) $row['expire_at'] > 0 && (int) $row['expire_at'] < time()) {
        http_response_code(403);
        auth_page('授权链接已过期', '<p>有效期到 ' . date('Y-m-d H:i', (int) $row['expire_at']) . '，请重新生成。</p>');
    }
    if ((int) $row['max_uses'] > 0 && (int) $row['used_count'] >= (int) $row['max_uses']) {
        http_response_code(403);
        auth_page('授权次数已用完', '<p>该链接最多授权 ' . (int) $row['max_uses'] . ' 台设备。</p>');
    }

    // 同一台设备重复打开同一条链接 → 复用原记录，不重复计数
    $exist = auth_current_device($DB, $secret, $cookieName);
    if ($exist && (int) $exist['token_id'] === (int) $row['id']) {
        $ids = auth_unlock_all($DB);
        $DB->query("UPDATE `lylme_auth_devices` SET `last_seen_at` = " . time()
            . ", `last_ip` = '" . $DB->escape(auth_ip()) . "' WHERE `id` = " . (int) $exist['id']);
        auth_page('设备已授权', '<p>这台设备之前已经用该链接授权过，已直接放行 <code>' . count($ids) . '</code> 个加密分组。</p>'
            . '<p>回首页后连点侧栏「分组」3 次即可免密进入。</p>');
    }

    $uuid = bin2hex(random_bytes(16));
    $ua   = substr(isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '', 0, 255);
    $ip   = auth_ip();
    $now  = time();
    $name = auth_device_label($ua);
    $sql  = "INSERT INTO `lylme_auth_devices` (`uuid`, `token_id`, `token`, `name`, `ua`, `ip`, `last_ip`, `status`, `created_at`, `last_seen_at`)"
        . " VALUES ('" . $DB->escape($uuid) . "', " . (int) $row['id'] . ", '" . $DB->escape($row['token']) . "',"
        . " '" . $DB->escape($name) . "', '" . $DB->escape($ua) . "', '" . $DB->escape($ip) . "',"
        . " '" . $DB->escape($ip) . "', 1, " . $now . ", " . $now . ")";

    if (!$DB->query($sql)) {
        http_response_code(500);
        auth_page('授权失败', '<p>设备记录写入失败，请稍后再试。</p>');
    }

    $DB->query("UPDATE `lylme_auth_tokens` SET `used_count` = `used_count` + 1, `last_used_at` = " . $now
        . " WHERE `id` = " . (int) $row['id']);

    auth_set_cookie($cookieName, $uuid, $secret);
    $ids = auth_unlock_all($DB);

    $usedTip = (int) $row['max_uses'] > 0
        ? '（该链接已用 ' . ((int) $row['used_count'] + 1) . '/' . (int) $row['max_uses'] . ' 次）'
        : '';
    auth_page('此设备已授权', '<p>设备：<code>' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '</code>'
        . ($row['name'] !== '' ? ' · 来源：' . htmlspecialchars($row['name'], ENT_QUOTES, 'UTF-8') : '') . $usedTip . '</p>'
        . '<p>已放开 <code>' . count($ids) . '</code> 个加密分组。回到首页后，连点侧栏「分组」标题 3 次即可免密进入。</p>'
        . '<p>不要在别人的设备上打开这个链接。</p>');
}

/* ---------------- 2. 手势解锁 ---------------- */

$isPost = (isset($_SERVER['REQUEST_METHOD']) && strtoupper($_SERVER['REQUEST_METHOD']) === 'POST');
$action = isset($_POST['action']) ? (string) $_POST['action'] : '';

if ($isPost && $action === 'unlock') {
    header('Content-Type:application/json; charset=utf-8');
    $device = auth_current_device($DB, $secret, $cookieName);
    if (!$device) {
        http_response_code(403);
        echo json_encode(array('ok' => 0, 'msg' => 'device_not_authorized'));
        exit;
    }
    $ids = auth_unlock_all($DB);
    $DB->query("UPDATE `lylme_auth_devices` SET `last_seen_at` = " . time()
        . ", `last_ip` = '" . $DB->escape(auth_ip()) . "' WHERE `id` = " . (int) $device['id']);
    echo json_encode(array('ok' => 1, 'groups' => count($ids), 'device' => $device['name']));
    exit;
}

/* ---------------- 3. 自检 ---------------- */

header('Content-Type:application/json; charset=utf-8');
$device = auth_current_device($DB, $secret, $cookieName);
echo json_encode(array(
    'ok'     => $device ? 1 : 0,
    'device' => $device ? $device['name'] : '',
));
