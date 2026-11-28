<?php
/*
 * [二次开发] 本文件在原版 LyLme Spage 基础上修改/新增，改动说明见 docs/修改清单.md
 * 原项目：https://github.com/LyLme/lylme_spage （Apache License 2.0）
 */
/**
 * ============================================================
 * 代理检测 AJAX 端点（二次开发）
 * ------------------------------------------------------------
 * submit=check_one&id=     检测单个链接是否需要 VPN
 * submit=check_all         批量检测全部链接
 * submit=icon_one&id=      重抓单个链接图标（走代理）
 * submit=icon_all          重抓全部图标
 * submit=icon_failed       只重抓之前失败的图标
 * submit=refresh_sub       刷新订阅（主订阅失败自动切备用）
 * submit=select_best       测速并自动选最快节点
 * submit=sub_info          读取订阅信息（名称/流量/到期/节点/延迟）
 * ============================================================
 */
header('Content-Type:application/json; charset=utf-8');
set_time_limit(900);
include_once('../include/common.php');
include_once('../include/member.php');

if (!isset($islogin) || $islogin !== 1) {
    exit(json_encode(array('code' => 403, 'msg' => '未登录'), JSON_UNESCAPED_UNICODE));
}

$submit = isset($_GET['submit']) ? $_GET['submit'] : '';
$cfg = array('enable' => true, 'url' => 'http://127.0.0.1:7890', 'subscribe' => '', 'subscribe_backup' => '', 'auto_icon' => true, 'agent_url' => '', 'agent_token' => '');
$rows = $DB->query("SELECT `k`,`v` FROM `lylme_config` WHERE `k` LIKE 'proxy_%'");
while ($r = $DB->fetch($rows)) {
    switch ($r['k']) {
        case 'proxy_enable': $cfg['enable'] = ($r['v'] === '1'); break;
        case 'proxy_url': $cfg['url'] = $r['v']; break;
        case 'proxy_subscribe': $cfg['subscribe'] = $r['v']; break;
        case 'proxy_subscribe_backup': $cfg['subscribe_backup'] = $r['v']; break;
        case 'proxy_auto_icon': $cfg['auto_icon'] = ($r['v'] === '1'); break;
        case 'proxy_agent_url': $cfg['agent_url'] = $r['v']; break;
        case 'proxy_agent_token': $cfg['agent_token'] = $r['v']; break;
    }
}

function out($code, $msg, $data = null)
{
    $r = array('code' => $code, 'msg' => $msg);
    if ($data !== null) { $r['data'] = $data; }
    exit(json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

/** 调用宿主机代理服务 */
function agent($path, $method = 'GET', $payload = null, $timeout = 120)
{
    $res = array('ok' => false, 'code' => 0, 'data' => null, 'error' => '');
    if (!function_exists('curl_init')) {
        $res['error'] = 'no_curl';
        return $res;
    }
    global $cfg;
    $base = rtrim($cfg['agent_url'], '/');
    if ($base === '') { $res['error'] = '未配置代理管理服务地址'; return $res; }
    $ch = curl_init($base . $path);
    $headers = array('Accept: application/json');
    if ($cfg['agent_token'] !== '') { $headers[] = 'X-Agent-Token: ' . $cfg['agent_token']; }
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_CUSTOMREQUEST  => strtoupper($method),
        CURLOPT_HTTPHEADER     => $headers,
    ));
    if ($payload !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE));
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    $res['code'] = $code;
    if ($body === false) { $res['error'] = $err ?: '请求失败'; return $res; }
    $json = json_decode($body, true);
    if (!is_array($json)) { $res['error'] = '返回异常: ' . substr(strip_tags($body), 0, 200); return $res; }
    $res['ok'] = ($code >= 200 && $code < 300);
    $res['data'] = $json;
    return $res;
}

/** 检测单个链接并写库 */
function do_check_one($id)
{
    global $DB;
    $id = intval($id);
    $r = $DB->query("SELECT `id`,`name`,`url` FROM `lylme_links` WHERE `id`={$id} LIMIT 1");
    $row = $DB->fetch($r);
    if (!$row) { return "ID={$id} 不存在"; }
    $res = proxy_check_need_vpn($row['url']);
    $nv = $res['need_vpn'] ? 1 : 0;
    proxy_set_need_vpn($id, $nv);
    $flag = $nv ? '需VPN' : '直连';
    return "ID={$id} [{$flag}] {$row['name']} - {$row['url']} ({$res['reason']})";
}

/** 运行图标预热 CLI，返回输出行 */
function run_warm($args = '')
{
    $script = '/var/www/html/warm_icons.php';
    if (!is_file($script)) { return array('输出：未找到图标预热脚本'); }
    $cmd = 'php ' . escapeshellarg($script) . ($args !== '' ? ' ' . $args : '') . ' 2>&1';
    $out = array();
    @exec($cmd, $out);
    return $out;
}

switch ($submit) {

    case 'check_one':
        $lines = array(do_check_one(isset($_GET['id']) ? $_GET['id'] : 0));
        out(200, '检测完成', implode("\n", $lines));

    case 'check_all':
        $rs = $DB->query("SELECT `id` FROM `lylme_links` ORDER BY `id` ASC");
        $ids = array();
        while ($row = $DB->fetch($rs)) { $ids[] = $row['id']; }
        $lines = array(); $vpnCount = 0;
        foreach ($ids as $id) {
            $line = do_check_one($id);
            $lines[] = $line;
            if (strpos($line, '[需VPN]') !== false) { $vpnCount++; }
        }
        out(200, "检测完成，共 " . count($ids) . " 个，需 VPN {$vpnCount} 个", implode("\n", $lines));

    case 'icon_one':
        $id = intval(isset($_GET['id']) ? $_GET['id'] : 0);
        $r = $DB->query("SELECT `name`,`url` FROM `lylme_links` WHERE `id`={$id} LIMIT 1");
        $row = $DB->fetch($r);
        if (!$row) { out(400, '链接不存在'); }
        $host = parse_url($row['url'], PHP_URL_HOST);
        // 统一走本地图标服务（内部会用代理 + 缓存 + 字母兜底）
        $icon = './icon.php?d=' . $host;
        $DB->query("UPDATE `lylme_links` SET `icon`='" . addslashes($icon) . "' WHERE `id`={$id}");
        out(200, '图标已切换为本地图标服务，访问后自动抓取', $icon);

    case 'icon_all':
        $lines = run_warm('--force');
        out(200, '全部图标已重新抓取', implode("\n", array_slice($lines, -60)));

    case 'icon_failed':
        $lines = run_warm('--failed');
        out(200, '失败图标已重新抓取', implode("\n", array_slice($lines, -60)));

    case 'quick_setup':
        // 简单设置：只给订阅链接，其余自动识别（补默认值 → 拉订阅 → 选最快节点 → 验证代理）
        $sub = trim(isset($_GET['sub']) ? (string) $_GET['sub'] : '');
        if ($sub === '') { out(400, '请先填写订阅链接'); }
        if (!preg_match('#^https?://#i', $sub)) { out(400, '订阅链接需要以 http:// 或 https:// 开头'); }

        saveSetting('proxy_subscribe', $sub, '代理检测配置');
        saveSetting('proxy_enable', '1', '代理检测配置');

        // 备用订阅（可选）：只有前端明确传了 backup 参数才改动，避免误清空
        if (isset($_GET['backup'])) {
            $backup = trim((string) $_GET['backup']);
            if ($backup !== '' && !preg_match('#^https?://#i', $backup)) {
                out(400, '备用订阅链接需要以 http:// 或 https:// 开头');
            }
            if ($backup === $sub) {
                out(400, '备用订阅不能和主订阅是同一个链接');
            }
            saveSetting('proxy_subscribe_backup', $backup, '代理检测配置');
            $cfg['subscribe_backup'] = $backup;
        }

        if (trim($cfg['url']) === '') {
            $cfg['url'] = 'http://172.19.0.1:7890';
            saveSetting('proxy_url', $cfg['url'], '代理检测配置');
        }
        if (trim($cfg['agent_url']) === '') {
            $cfg['agent_url'] = 'http://172.19.0.1:7891';
            saveSetting('proxy_agent_url', $cfg['agent_url'], '代理检测配置');
        }

        $data = array('sub' => $sub, 'nodes' => 0, 'node' => '', 'delay' => 0,
            'probe_ok' => false, 'probe_code' => 0, 'steps' => array());

        // 1) 拉取订阅
        $r1 = agent('/refresh', 'POST', array('url' => $sub, 'backup_url' => $cfg['subscribe_backup']), 180);
        if (!$r1['ok'] || empty($r1['data']['ok'])) {
            $err = isset($r1['data']['error']) ? $r1['data']['error'] : ($r1['error'] !== '' ? $r1['error'] : '未知错误');
            $data['steps'][] = '拉取订阅失败：' . $err;
            out(200, '订阅拉取失败：' . $err, $data);
        }
        $data['nodes']   = isset($r1['data']['nodes']) ? (int) $r1['data']['nodes'] : 0;
        $data['source']  = isset($r1['data']['source']) ? (string) $r1['data']['source'] : '';
        $data['steps'][] = '订阅已更新（来源：' . ($data['source'] !== '' ? $data['source'] : '主订阅') . '），共 ' . $data['nodes'] . ' 个节点';

        // 2) 测速并选最快节点
        $r2 = agent('/select_best', 'POST', array(), 300);
        if ($r2['ok'] && !empty($r2['data']['ok'])) {
            $data['node']    = isset($r2['data']['node']) ? (string) $r2['data']['node'] : '';
            $data['delay']   = isset($r2['data']['delay']) ? (int) $r2['data']['delay'] : 0;
            $data['steps'][] = '已选择节点：' . $data['node'] . '（' . $data['delay'] . ' ms）';
        } else {
            $e2 = isset($r2['data']['error']) ? $r2['data']['error'] : ($r2['error'] !== '' ? $r2['error'] : '未知错误');
            $data['steps'][] = '测速选节点失败：' . $e2 . '（沿用当前节点）';
        }

        // 3) 通过本地代理探测连通性
        $probe = proxy_http_request('https://www.gstatic.com/generate_204', $cfg['url'], 12, true);
        $data['probe_code'] = (int) $probe['code'];
        $data['probe_ok']   = ($probe['code'] >= 200 && $probe['code'] < 400);
        $data['steps'][]    = $data['probe_ok']
            ? '本地代理连通（' . $cfg['url'] . ' → HTTP ' . $probe['code'] . '）'
            : '本地代理不通（' . $cfg['url'] . ' → ' . ($probe['error'] !== '' ? $probe['error'] : 'HTTP ' . $probe['code']) . '）';

        $msg = $data['probe_ok']
            ? '已启用：' . $data['nodes'] . ' 个节点' . ($data['source'] !== '' ? '（' . $data['source'] . '）' : '')
                . '，当前 ' . ($data['node'] !== '' ? $data['node'] : '默认节点')
            : '订阅已保存，但本地代理不通，请检查代理服务或到「高级设置」调整代理地址';
        out(200, $msg, $data);

    case 'refresh_sub':
        $main = trim($cfg['subscribe']);
        $backup = trim($cfg['subscribe_backup']);
        if ($main === '' && $backup === '') { out(400, '请先配置主订阅或备用订阅'); }
        $res = agent('/refresh', 'POST', array('url' => $main, 'backup_url' => $backup), 180);
        if (!$res['ok'] || empty($res['data']['ok'])) {
            $detail = isset($res['data']['error']) ? $res['data']['error'] : $res['error'];
            $tried = isset($res['data']['tried']) ? $res['data']['tried'] : array();
            out(200, '刷新订阅失败：' . $detail, $tried);
        }
        $d = $res['data'];
        out(200, '订阅已更新（来源：' . $d['source'] . '，共 ' . $d['nodes'] . ' 个节点）', $d);

    case 'select_best':
        $res = agent('/select_best', 'POST', array(), 300);
        if (!$res['ok'] || empty($res['data']['ok'])) {
            $detail = isset($res['data']['error']) ? $res['data']['error'] : $res['error'];
            out(200, '选择节点失败：' . $detail, isset($res['data']['results']) ? $res['data']['results'] : null);
        }
        $d = $res['data'];
        out(200, '已选择最快节点：' . $d['node'] . '（' . intval($d['delay']) . ' ms）', $d);

    case 'sub_info':
        $status = agent('/status', 'GET', null, 30);
        $data = array(
            'source' => '主订阅',
            'name' => '—',
            'used' => 0,
            'total' => 0,
            'expire' => 0,
            'nodes' => 0,
            'config_updated' => 0,
            'version' => '',
            'node' => '',
            'delay' => 0,
        );
        if ($status['ok'] && isset($status['data'])) {
            $s = $status['data'];
            $data['version'] = isset($s['version']) ? $s['version'] : '';
            $data['node'] = isset($s['node']) ? $s['node'] : '';
            $data['delay'] = isset($s['delay']) ? (int) $s['delay'] : 0;
            $data['config_updated'] = isset($s['config_updated']) ? (int) $s['config_updated'] : 0;
        } elseif (!$status['ok']) {
            $data['error'] = $status['error'];
        }

        if ($cfg['subscribe'] !== '') {
            $si = agent('/subinfo?url=' . urlencode($cfg['subscribe']), 'GET', null, 40);
            if ($si['ok'] && !empty($si['data']['ok'])) {
                $x = $si['data'];
                $data['name'] = $x['name'] !== '' ? $x['name'] : '主订阅';
                $data['used'] = (int) $x['upload'] + (int) $x['download'];
                $data['total'] = (int) $x['total'];
                $data['expire'] = (int) $x['expire'];
                $data['nodes'] = (int) $x['nodes'];
            } else {
                $data['source'] = '主订阅（读取失败）';
            }
        } elseif ($cfg['subscribe_backup'] !== '') {
            $data['source'] = '备用订阅';
        }

        out(200, 'ok', $data);

    default:
        out(400, '未知操作');
}
