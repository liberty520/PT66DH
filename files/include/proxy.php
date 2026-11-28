<?php
/*
 * [二次开发] 本文件在原版 LyLme Spage 基础上修改/新增，改动说明见 docs/修改清单.md
 * 原项目：https://github.com/LyLme/lylme_spage （Apache License 2.0）
 */
/**
 * ============================================================
 * 代理检测与图标抓取扩展（导航站二次开发）
 * ------------------------------------------------------------
 * 依赖：服务器上运行的 mihomo 本地代理（默认 127.0.0.1:7890）
 * 功能：
 *   1. proxy_http_request()  走代理请求 URL（不走 CURLOPT_RESOLVE）
 *   2. proxy_check_need_vpn() 直连失败 + 代理成功 => 判定需要 VPN
 *   3. proxy_get_icon()      通过代理抓取 favicon
 *   4. proxy_apply_config()  从订阅链接刷新 mihomo 节点（可选）
 * 说明：本文件由 common.php 末尾引入，函数统一以 proxy_ 前缀避免冲突
 * ============================================================
 */

if (!function_exists('proxy_config')) {
    /**
     * 读取代理配置（带缓存，配置来自 lylme_config 表）
     */
    function proxy_config()
    {
        static $cfg = null;
        if ($cfg !== null) { return $cfg; }
        $defaults = array(
            'enable'      => true,
            'url'         => 'http://127.0.0.1:7890',
            'subscribe'   => '',
            'subscribe_backup' => '',
            'auto_icon'   => true,
            'timeout'     => 12,
            'agent_url'   => 'http://172.19.0.1:7891',
            'agent_token' => '',
        );
        global $DB;
        if (isset($DB) && $DB instanceof DB) {
            $rows = $DB->query("SELECT `k`,`v` FROM `lylme_config` WHERE `k` LIKE 'proxy_%'");
            if ($rows) {
                while ($r = $DB->fetch($rows)) {
                    switch ($r['k']) {
                        case 'proxy_enable':    $defaults['enable']    = ($r['v'] === '1'); break;
                        case 'proxy_url':       $defaults['url']       = $r['v']; break;
                        case 'proxy_subscribe': $defaults['subscribe'] = $r['v']; break;
                        case 'proxy_subscribe_backup': $defaults['subscribe_backup'] = $r['v']; break;
                        case 'proxy_auto_icon': $defaults['auto_icon'] = ($r['v'] === '1'); break;
                        case 'proxy_agent_url':   $defaults['agent_url']   = $r['v']; break;
                        case 'proxy_agent_token': $defaults['agent_token'] = $r['v']; break;
                    }
                }
            }
        }
        $cfg = $defaults;
        return $cfg;
    }
}

if (!function_exists('proxy_http_request')) {
    /**
     * 走代理请求 URL，返回 array(code, body, time, error)
     * 关键点：不使用 CURLOPT_RESOLVE（那会强制 IP 直连，绕过代理）
     *
     * @param string $url
     * @param string|null $proxy 代理地址，null 则用配置
     * @param int $timeout 超时秒
     * @param bool $headOnly 只取响应头（用于快速探测）
     */
    function proxy_http_request($url, $proxy = null, $timeout = 12, $headOnly = false)
    {
        $result = array('code' => 0, 'body' => '', 'time' => 0, 'error' => '');
        if (!function_exists('curl_init') || !filter_var($url, FILTER_VALIDATE_URL)) {
            $result['error'] = 'invalid_url_or_no_curl';
            return $result;
        }
        $cfg = proxy_config();
        if ($proxy === null) { $proxy = $cfg['url']; }
        if ($timeout <= 0) { $timeout = $cfg['timeout']; }

        $ch = curl_init();
        $opts = array(
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 4,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => min(8, $timeout),
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36',
            CURLOPT_ENCODING => '',
            CURLOPT_HTTPHEADER => array(
                'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                'Accept-Language: zh-CN,zh;q=0.9,en;q=0.8',
            ),
        );
        if (!empty($proxy)) {
            $opts[CURLOPT_PROXY] = $proxy;
            $opts[CURLOPT_PROXYTYPE] = CURLPROXY_HTTP;
        }
        if ($headOnly) {
            $opts[CURLOPT_NOBODY] = true;
            $opts[CURLOPT_HEADER] = true;
        }
        curl_setopt_array($ch, $opts);

        $body = curl_exec($ch);
        $result['code']    = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $result['time']    = round((float) curl_getinfo($ch, CURLINFO_TOTAL_TIME), 2);
        if ($body === false) {
            $result['error'] = curl_error($ch);
        } else {
            $result['body'] = $body;
        }
        curl_close($ch);
        return $result;
    }
}

if (!function_exists('proxy_direct_request')) {
    /**
     * 直连请求（复用走代理的函数，但 proxy 设为空字符串）
     */
    function proxy_direct_request($url, $timeout = 8)
    {
        return proxy_http_request($url, '', $timeout, true);
    }
}

if (!function_exists('proxy_check_need_vpn')) {
    /**
     * 检测某 URL 是否需要 VPN 才能访问
     * 判定逻辑：
     *   - 直连成功(2xx/3xx) => need_vpn=0
     *   - 直连失败 且 代理成功 => need_vpn=1
     *   - 两者都失败 => need_vpn=0（标记为不可达，但不算需要VPN）
     *
     * @return array('need_vpn'=>0|1, 'direct'=>..., 'via_proxy'=>..., 'reason'=>string)
     */
    function proxy_check_need_vpn($url, $force = false)
    {
        $cfg = proxy_config();
        if (!$cfg['enable'] && !$force) {
            return array('need_vpn' => 0, 'reason' => 'proxy_disabled');
        }

        // 已知国内可访问域名白名单：即使直连超时也不标 VPN（避免误报）
        $whiteHosts = array(
            'qq.com', 'tencent.com', 'baidu.com', 'alibaba.com', 'aliyun.com',
            'taobao.com', 'jd.com', 'douyin.com', 'bilibili.com', 'zhihu.com',
            'csdn.net', 'gitee.com', 'github.com.cn', 'justlikemaki.vip',
        );
        $host = parse_url($url, PHP_URL_HOST);
        $host = $host ? strtolower($host) : '';

        // 直连探测（HEAD，快速）
        $direct = proxy_direct_request($url, 8);
        $directOk = ($direct['code'] >= 200 && $direct['code'] < 400);

        if ($directOk) {
            return array('need_vpn' => 0, 'direct' => $direct, 'reason' => 'direct_ok');
        }

        // 白名单域名直连失败：判为暂时不可达，不标 VPN
        foreach ($whiteHosts as $w) {
            if ($host === $w || substr($host, -(strlen($w) + 1)) === '.' . $w) {
                return array('need_vpn' => 0, 'direct' => $direct, 'reason' => 'whitelist_direct_fail');
            }
        }

        // 代理探测
        $via = proxy_http_request($url, null, 12, true);
        $viaOk = ($via['code'] >= 200 && $via['code'] < 400);
        if ($viaOk) {
            return array('need_vpn' => 1, 'direct' => $direct, 'via_proxy' => $via, 'reason' => 'proxy_ok_direct_fail');
        }
        return array('need_vpn' => 0, 'direct' => $direct, 'via_proxy' => $via, 'reason' => 'both_fail');
    }
}

if (!function_exists('proxy_get_icon')) {
    /**
     * 通过代理抓取网站图标（返回可用于 icon 字段的值）
     * 先抓 HTML 里的 <link rel=icon>，失败则探测 /favicon.ico
     *
     * @return string 图标 URL 或空串
     */
    function proxy_get_icon($url)
    {
        $cfg = proxy_config();
        $res = proxy_http_request($url, null, 15, false);
        if (empty($res['body'])) { return ''; }
        $html = $res['body'];

        $icon = '';
        // 探测 charset 并转换（简化：仅 UTF-8/GBK）
        if (preg_match('/charset\s*=\s*["\']?([\w-]+)/i', $html, $m)) {
            $cs = strtoupper($m[1]);
            if ($cs !== 'UTF-8' && function_exists('iconv') && $cs !== 'ASCII') {
                $html = @iconv($cs, 'UTF-8//IGNORE', $html) ?: $html;
            }
        }
        if (preg_match('/<link[^>]*rel=["\']?(?:icon|shortcut icon|apple-touch-icon)["\']?[^>]*>/i', $html, $lm)) {
            if (preg_match('/href=["\']?([^"\'\s>]+)/i', $lm[0], $hm)) {
                $icon = $hm[1];
            }
        }
        if (!empty($icon)) {
            // 补全相对路径
            if (!preg_match('#^https?://#i', $icon)) {
                $p = parse_url($url);
                $base = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
                $icon = (strpos($icon, '/') === 0) ? $base . $icon : rtrim($base . '/' . dirname($p['path'] ?? ''), '/') . '/' . $icon;
            }
            return $icon;
        }
        // 回退 favicon.ico（通过代理验证可达）
        $p = parse_url($url);
        if (!empty($p['scheme']) && !empty($p['host'])) {
            $fv = $p['scheme'] . '://' . $p['host'] . '/favicon.ico';
            $chk = proxy_http_request($fv, null, 10, true);
            if ($chk['code'] > 0 && $chk['code'] < 400) { return $fv; }
        }
        return '';
    }
}

if (!function_exists('proxy_set_need_vpn')) {
    /**
     * 设置链接的 need_vpn 标记
     */
    function proxy_set_need_vpn($id, $value)
    {
        global $DB;
        $id = intval($id);
        $value = $value ? 1 : 0;
        if ($id <= 0 || !isset($DB)) { return false; }
        return $DB->query("UPDATE `lylme_links` SET `need_vpn` = {$value} WHERE `id` = {$id}");
    }
}

if (!function_exists('proxy_agent_request')) {
    /**
     * 调用宿主机代理管理服务（nav-proxy-agent）
     * 该服务负责：拉取订阅、改写 mihomo 配置、重启 mihomo、查询节点/延迟、读取订阅流量信息
     *
     * @param string $path   例如 /status、/subinfo、/refresh
     * @param string $method GET|POST
     * @param array|null $payload
     * @param int $timeout
     * @return array array(ok=>bool, code=>int, data=>mixed, error=>string)
     */
    function proxy_agent_request($path, $method = 'GET', $payload = null, $timeout = 60)
    {
        $res = array('ok' => false, 'code' => 0, 'data' => null, 'error' => '');
        if (!function_exists('curl_init')) {
            $res['error'] = 'no_curl';
            return $res;
        }
        $cfg = proxy_config();
        $base = rtrim($cfg['agent_url'], '/');
        if ($base === '') {
            $res['error'] = 'agent_url_empty';
            return $res;
        }
        $url = $base . $path;
        $ch = curl_init($url);
        $headers = array('Accept: application/json');
        if ($cfg['agent_token'] !== '') {
            $headers[] = 'X-Agent-Token: ' . $cfg['agent_token'];
        }
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_CUSTOMREQUEST  => strtoupper($method),
        ));
        if ($payload !== null) {
            $body = json_encode($payload, JSON_UNESCAPED_UNICODE);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            curl_setopt($ch, CURLOPT_HTTPHEADER, array_merge($headers, array('Content-Type: application/json')));
        }
        $out = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        $res['code'] = $code;
        if ($out === false) {
            $res['error'] = $err !== '' ? $err : 'request_failed';
            return $res;
        }
        $json = json_decode($out, true);
        if (!is_array($json)) {
            $res['error'] = 'bad_json: ' . substr(strip_tags($out), 0, 160);
            return $res;
        }
        $res['ok'] = ($code >= 200 && $code < 300);
        $res['data'] = $json;
        if (!$res['ok'] && isset($json['error'])) { $res['error'] = $json['error']; }
        return $res;
    }
}

if (!function_exists('proxy_get_head')) {
    /**
     * 通过代理抓取网页 标题/描述/图标（链接管理「获取」按钮的兜底通道）
     * 返回 array(title, description, icon)，与 get_head() 结构兼容
     */
    function proxy_get_head($url)
    {
        $out = array('title' => '', 'description' => '', 'icon' => '');
        $r = proxy_http_request($url, null, 15, false);
        if ($r['code'] < 200 || $r['code'] >= 400 || $r['body'] === '') {
            return $out;
        }
        $html = $r['body'];

        if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $m)) {
            $out['title'] = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8'));
        }
        if ($out['title'] === '' && preg_match('/<meta[^>]+property=["\']og:title["\'][^>]+content=["\']([^"\']+)/i', $html, $m)) {
            $out['title'] = trim(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'));
        }
        if (preg_match('/<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']*)/i', $html, $m)) {
            $out['description'] = trim(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'));
        } elseif (preg_match('/<meta[^>]+property=["\']og:description["\'][^>]+content=["\']([^"\']*)/i', $html, $m)) {
            $out['description'] = trim(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'));
        }

        // 图标交给本地图标服务（内部会用代理抓取并缓存）
        $host = parse_url($url, PHP_URL_HOST);
        if (!empty($host)) {
            $out['icon'] = '/icon.php?d=' . $host;
        }
        return $out;
    }
}
