<?php
/*
 * [二次开发] 本文件在原版 LyLme Spage 基础上修改/新增，改动说明见 docs/修改清单.md
 * 原项目：https://github.com/LyLme/lylme_spage （Apache License 2.0）
 */
/* 
 * @Description: 渲染页面
 * @Author: LyLme admin@lylme.com
 * @Date: 2024-01-23 12:25:35
 * @LastEditors: LyLme admin@lylme.com
 * @LastEditTime: 2024-04-14 05:43:14
 * @FilePath: /lylme_spage/include/lists.php
 * @Copyright (c) 2024 by LyLme, All Rights Reserved. 
 */
// +----------------------------------------------------------+
// | LyLme Spage                                              |
// +----------------------------------------------------------+
// | Copyright (c) 2022 LyLme                                 |
// +----------------------------------------------------------+
// | File: lists.php                                          |
// +----------------------------------------------------------+
// | Authors: LyLme <admin@lylme.com>                         |
// | date: 2022-06-10                                         |
// +----------------------------------------------------------+

// 初始化全局变量，防止未定义错误
if (!isset($conf)) {
    $conf = [];
}

if (!isset($GLOBALS['conf'])) {
    $GLOBALS['conf'] = &$conf;
}

/**
 * 渲染链接列表
 * @param array $htmls HTML模板数组
 * @return void
 */
function lists($htmls)
{
    global $DB, $conf;

    // 安全检查：确保$DB和$conf已定义
    if (!isset($DB) || !($DB instanceof DB)) {
        error_log("Database connection not initialized in lists() function");
        return;
    }

    $groups = $DB->query("SELECT * FROM `lylme_groups` ORDER BY `group_order` ASC");
    if ($groups === false) {
        error_log("Failed to query groups from database");
        return;
    }

    $i = 0;
    $sessionList = isset($_SESSION['list']) ? $_SESSION['list'] : [];

    while ($group = $DB->fetch($groups)) {
        if ($group === false) {
            continue;
        }

        $html = rearr($group, $htmls);

        if (isset($group["group_status"]) && $group["group_status"] == '0') {
            continue;
        }

        $groupPwd = isset($group['group_pwd']) ? $group['group_pwd'] : '';
        if (!empty($groupPwd) && !in_array((int)$groupPwd, $sessionList, true)) {
            continue;
        }

        $groupId = isset($group['group_id']) ? (int) $group['group_id'] : 0;
        $sql = "SELECT * FROM `lylme_links` WHERE `group_id` = " . $groupId . " ORDER BY `link_order` ASC;";
        $group_links = $DB->query($sql);

        if ($group_links === false) {
            if (isset($html['g1']) && isset($html['g2'])) {
                echo $html['g1'] . $html['g2'];
            }
            if (isset($html['g3'])) {
                echo $html['g3'] . "\n\n";
            }
            $i = 0;
            continue;
        }

        $link_num = $DB->num_rows($group_links);

        if (isset($html['g1']) && isset($html['g2'])) {
            echo $html['g1'] . $html['g2'];
        }

        if ($link_num == 0) {
            if (isset($html['g3'])) {
                echo $html['g3'] . "\n\n";
            }
            $i = 0;
            continue;
        }

        while ($link = $DB->fetch($group_links)) {
            if ($link === false) {
                break;
            }

            $html = rearr($link, $htmls);
            $lpwd = true;

            if ($link_num > $i) {
                $i++;

                $linkPwd = isset($link['link_pwd']) ? $link['link_pwd'] : '';
                if (empty($groupPwd) && !empty($linkPwd) && !in_array((int)$linkPwd, $sessionList, true)) {
                    $lpwd = false;
                }

                $linkStatus = isset($link['link_status']) ? $link['link_status'] : 1;
                if ($linkStatus && $lpwd && isset($html['l1']) && isset($html['l2']) && isset($html['l3'])) {
                    echo "\n" . $html['l1'] . $html['l2'] . $html['l3'];
                }
            }

            if ($link_num == $i) {
                if (isset($html['g3'])) {
                    echo $html['g3'] . "\n\n";
                }
                $i = 0;
                break;
            }
        }
    }
}

/**
 * 二级分类 tab 渲染（二次开发）
 *
 * 与 lists() 的区别：一级分类（parent_id=0）下若有子分类，则渲染成
 * 「一级标题 + 下方横向 tab + 面板区」，点 tab 切换面板。
 * 无子分类的一级分类仍按原扁平方式渲染，视觉不变。
 * 只有显式调用本函数的主题（如 baisu）才启用，其它主题走 lists()，互不影响。
 *
 * @param array $htmls 模板数组，支持 g1/g2/g2_close/l1/l2/l3 及 tab 相关键
 * @return void
 */
function lists_tabs($htmls)
{
    global $DB;

    if (!isset($DB) || !($DB instanceof DB)) {
        error_log("Database connection not initialized in lists_tabs() function");
        return;
    }

    $sessionList = isset($_SESSION['list']) ? $_SESSION['list'] : array();
    if (!is_array($sessionList)) {
        $sessionList = array();
    }

    // 模板默认值：主题未定义时用这套，保证可用
    $t = array_merge(array(
        'g1'           => '<div class="site-category"><div class="site-name lycategory" id="category-{group_id}">{group_icon}{group_name}</div>',
        'g2'           => '<div class="site-list">',
        'g2_close'     => '<div class="list kongs"></div><div class="list kongs"></div></div>',
        'tabs_open'    => '<div class="site-tabs">',
        'tab'          => '<button type="button" class="site-tab" id="category-{group_id}" data-panel="panel-{group_id}">{group_name}</button>',
        'tab_all'      => '<button type="button" class="site-tab" data-panel="panel-{group_id}">{group_name}</button>',
        'tabs_close'   => '</div><div class="site-panels">',
        'panel_open'   => '<div class="site-panel" id="panel-{group_id}" data-gid="{group_id}">',
        'panel_close'  => '</div>',
        'panels_close' => '</div>',
        'g_close'      => '</div>',
        'all_label'    => '全部',
    ), is_array($htmls) ? $htmls : array());

    $res = $DB->query("SELECT * FROM `lylme_groups` WHERE `group_status` = 1 ORDER BY `group_order` ASC, `group_id` ASC");
    if ($res === false) {
        error_log("Failed to query groups in lists_tabs()");
        return;
    }

    $parents  = array();
    $children = array();
    while ($g = $DB->fetch($res)) {
        if ($g === false) {
            break;
        }
        $pid = isset($g['parent_id']) ? (int) $g['parent_id'] : 0;
        if ($pid > 0) {
            $children[$pid][] = $g;
        } else {
            $parents[] = $g;
        }
    }

    foreach ($parents as $p) {
        $pPwd = isset($p['group_pwd']) ? $p['group_pwd'] : '';
        // 一级分类设了密码且未解锁 → 整个分类（含子分类）都不显示
        if (!empty($pPwd) && !in_array((int) $pPwd, $sessionList, true)) {
            continue;
        }

        $pid = (int) $p['group_id'];

        // 过滤子分类：自身带锁且未解锁的跳过
        $kids = array();
        if (isset($children[$pid])) {
            foreach ($children[$pid] as $k) {
                $kPwd = isset($k['group_pwd']) ? $k['group_pwd'] : '';
                if (!empty($kPwd) && !in_array((int) $kPwd, $sessionList, true)) {
                    continue;
                }
                $kids[] = $k;
            }
        }

        $ownLinks = lists_tab_links($pid);
        $hasOwn   = ($ownLinks !== false && $DB->num_rows($ownLinks) > 0);

        // 情况一：没有子分类 → 老样子，扁平输出
        if (empty($kids)) {
            if (!$hasOwn) {
                continue;
            }
            echo rearr($p, $t['g1']);
            echo $t['g2'];
            lists_tab_print_links($ownLinks, $htmls, $sessionList, !empty($pPwd));
            echo $t['g2_close'] . $t['g_close'] . "\n";
            continue;
        }

        // 情况二：有子分类 → 标题 + tab + 面板
        // 第一个 tab 固定为「全部」，聚合该一级分类及其全部子分类的网站
        $allIds = array($pid);
        foreach ($kids as $k) {
            $allIds[] = (int) $k['group_id'];
        }
        $allLinks = lists_tab_links_all($allIds);
        $allCount = ($allLinks !== false) ? $DB->num_rows($allLinks) : 0;

        // 一级分类连同子分类都没有链接 → 整个分类不输出
        if ($allCount === 0) {
            continue;
        }

        echo rearr($p, $t['g1']);
        echo $t['tabs_open'];

        // 「全部」tab 永远排第一并默认选中
        $tabAll = str_replace('{group_id}', $pid, $t['tab_all']);
        $tabAll = str_replace('{group_name}', $t['all_label'], $tabAll);
        $tabAll = str_replace('class="site-tab"', 'class="site-tab active"', $tabAll);
        echo $tabAll;

        foreach ($kids as $k) {
            echo rearr($k, $t['tab']);
        }
        echo $t['tabs_close'];

        // 「全部」面板：默认展开，内容为聚合链接
        // 额外带 site-panel-all 标记，供搜索时只展开这一个面板（避免同一链接重复出现）
        $panelAll = str_replace('{group_id}', $pid, $t['panel_open']);
        $panelAll = str_replace('class="site-panel"', 'class="site-panel site-panel-all active"', $panelAll);
        echo $panelAll . $t['g2'];
        lists_tab_print_links($allLinks, $htmls, $sessionList, !empty($pPwd));
        echo $t['g2_close'] . $t['panel_close'];

        foreach ($kids as $k) {
            $kid = (int) $k['group_id'];
            $panel = str_replace('{group_id}', $kid, $t['panel_open']);
            echo $panel . $t['g2'];
            $kLinks = lists_tab_links($kid);
            if ($kLinks !== false) {
                lists_tab_print_links($kLinks, $htmls, $sessionList, false);
            }
            echo $t['g2_close'] . $t['panel_close'];
        }
        echo $t['panels_close'];
        echo $t['g_close'] . "\n";
    }
}

/**
 * 取多个分组下的链接结果集（用于「全部」tab 的聚合展示）
 * 按传入的分组顺序排列，组内再按 link_order 排序
 * @param array $groupIds 分组 ID 数组（顺序即展示顺序）
 * @return mixed
 */
function lists_tab_links_all($groupIds)
{
    global $DB;

    $ids = array();
    foreach ($groupIds as $id) {
        $id = (int) $id;
        if ($id > 0) {
            $ids[] = $id;
        }
    }
    $ids = array_unique($ids);

    if (empty($ids)) {
        return false;
    }

    $inList  = implode(',', $ids);
    $fieldOf = implode(',', $ids);

    return $DB->query(
        "SELECT * FROM `lylme_links` WHERE `group_id` IN (" . $inList . ")"
        . " ORDER BY FIELD(`group_id`, " . $fieldOf . "), `link_order` ASC;"
    );
}

/**
 * 取某分组的链接结果集（按排序）
 * @param int $groupId
 * @return mixed
 */
function lists_tab_links($groupId)
{
    global $DB;
    return $DB->query("SELECT * FROM `lylme_links` WHERE `group_id` = " . (int) $groupId . " ORDER BY `link_order` ASC;");
}

/**
 * 输出一组链接卡片
 * @param mixed $links 查询结果集
 * @param array $htmls 模板数组
 * @param array $sessionList 已解锁的密码组
 * @param bool  $groupUnlocked 该分组是否已是密码分组（是则不再单独校验链接密码）
 * @return void
 */
function lists_tab_print_links($links, $htmls, $sessionList, $groupUnlocked = false)
{
    global $DB;

    if ($links === false) {
        return;
    }

    while ($link = $DB->fetch($links)) {
        if ($link === false) {
            break;
        }

        $linkPwd = isset($link['link_pwd']) ? $link['link_pwd'] : '';
        if (!$groupUnlocked && !empty($linkPwd) && !in_array((int) $linkPwd, $sessionList, true)) {
            continue;
        }

        $linkStatus = isset($link['link_status']) ? $link['link_status'] : 1;
        if (!$linkStatus) {
            continue;
        }

        if (!isset($htmls['l1']) || !isset($htmls['l2']) || !isset($htmls['l3'])) {
            continue;
        }

        $h = rearr($link, $htmls);
        echo "\n" . $h['l1'] . $h['l2'] . $h['l3'];
    }
}

/**
 * 生成JSON格式的链接列表
 * @return array
 */
function listjson()
{
    global $DB, $conf;

    // 安全检查
    if (!isset($DB) || !($DB instanceof DB)) {
        error_log("Database connection not initialized in listjson() function");
        return [];
    }

    $groups = $DB->query("SELECT * FROM `lylme_groups` ORDER BY `group_order` ASC");
    if ($groups === false) {
        error_log("Failed to query groups from database in listjson()");
        return [];
    }

    $g = 0;
    $arr = [];
    $sessionList = isset($_SESSION['list']) ? $_SESSION['list'] : [];

    while ($group = $DB->fetch($groups)) {
        if ($group === false) {
            continue;
        }

        if (isset($group["group_status"]) && $group["group_status"] == '0') {
            continue;
        }

        $groupPwd = isset($group['group_pwd']) ? $group['group_pwd'] : '';
        if (!empty($groupPwd) && !in_array((int)$groupPwd, $sessionList, true)) {
            continue;
        }

        $groupId = isset($group['group_id']) ? (int) $group['group_id'] : 0;
        $sql = "SELECT * FROM `lylme_links` WHERE `group_id` = " . $groupId . " ORDER BY `link_order` ASC;";
        $group_links = $DB->query($sql);

        if ($group_links === false) {
            continue;
        }

        $arr[$g] = [
            "id" => $groupId,
            "title" => isset($group['group_name']) ? $group['group_name'] : '',
            "icon" => isset($group['group_icon']) ? $group['group_icon'] : '',
            "items" => []
        ];

        while ($link = $DB->fetch($group_links)) {
            if ($link === false) {
                break;
            }

            $linkPwd = isset($link['link_pwd']) ? $link['link_pwd'] : '';
            if (empty($groupPwd) && !empty($linkPwd) && !in_array((int)$linkPwd, $sessionList, true)) {
                continue;
            }

            $linkStatus = isset($link['link_status']) ? $link['link_status'] : 1;
            if (!$linkStatus) {
                continue;
            }

            $linkId = isset($link['id']) ? (int) $link['id'] : 0;
            $linkName = isset($link['name']) ? $link['name'] : '';
            $linkIcon = isset($link['icon']) ? $link['icon'] : '';
            $linkUrl = isset($link['url']) ? $link['url'] : '';

            $arr[$g]['items'][] = [
                "id" => $linkId,
                "title" => $linkName,
                "alias" => 'link' . $linkId,
                "keyword" => $linkName,
                "category_id" => $groupId,
                "icon" => $linkIcon,
                "url" => $linkUrl,
                "out" => true
            ];
        }
        $g++;
    }

    return $arr;
}

/**
 * 检查字符串是否包含子串
 * @param string $string 原始字符串
 * @param string $find 查找的子串
 * @return bool
 */
function strexists($string, $find)
{
    if (!is_string($string) || !is_string($find)) {
        return false;
    }
    return strpos($string, $find) !== false;
}

/**
 * 检查字符串是否包含数组中的任意子串
 * @param string $string 原始字符串
 * @param array $arr 子串数组
 * @return bool
 */
function dstrpos($string, $arr)
{
    if (!is_string($string) || empty($string) || !is_array($arr) || empty($arr)) {
        return false;
    }

    foreach ($arr as $v) {
        if (is_string($v) && strpos($string, $v) !== false) {
            return true;
        }
    }
    return false;
}

/**
 * 判断是否为移动端
 * @return bool
 */
function checkmobile()
{
    // 检查是否通过命令行访问
    if (php_sapi_name() === 'cli' || !isset($_SERVER['HTTP_USER_AGENT'])) {
        return false;
    }

    $useragent = strtolower($_SERVER['HTTP_USER_AGENT']);
    $ualist = ['android', 'midp', 'nokia', 'mobile', 'iphone', 'ipod', 'blackberry', 'windows phone'];

    // 检查HTTP_ACCEPT
    $httpAccept = isset($_SERVER['HTTP_ACCEPT']) ? strtolower($_SERVER['HTTP_ACCEPT']) : '';

    // 检查HTTP_VIA
    $httpVia = isset($_SERVER['HTTP_VIA']) ? strtolower($_SERVER['HTTP_VIA']) : '';

    if (
        dstrpos($useragent, $ualist) ||
        strexists($httpAccept, "vnd.wap") ||
        strexists($httpVia, "wap")
    ) {
        return true;
    }

    // 额外检查：触摸屏设备
    if (
        isset($_SERVER['HTTP_X_WAP_PROFILE']) ||
        isset($_SERVER['HTTP_PROFILE']) ||
        (isset($_SERVER['HTTP_ACCEPT']) &&
            (strpos($_SERVER['HTTP_ACCEPT'], 'text/vnd.wap.wml') !== false ||
                strpos($_SERVER['HTTP_ACCEPT'], 'application/vnd.wap.xhtml+xml') !== false))
    ) {
        return true;
    }

    return false;
}

/**
 * 获取CDN公共路径
 * @param string|null $cdnpublic CDN配置
 * @return string
 */
function cdnpublic($cdnpublic = null)
{
    global $conf;

    // 如果未传入参数，尝试从全局配置获取
    if ($cdnpublic === null && isset($conf['cdnpublic'])) {
        $cdnpublic = $conf['cdnpublic'];
    }

    if (empty($cdnpublic)) {
        return '.';
    }

    // 获取版本号
    $version = '';
    if (isset($GLOBALS['version'])) {
        $version = $GLOBALS['version'];
    } elseif (defined('VERSION')) {
        $version = VERSION;
    }

    return rtrim($cdnpublic, '/') . '/' . ltrim($version, '/');
}

// === 初始化变量 ===
// 使用更安全的变量初始化方式

// 初始化全局变量
if (!isset($GLOBALS['version'])) {
    $GLOBALS['version'] = defined('VERSION') ? VERSION : '1.0.0';
}

// 获取CDN路径
$cdnpublic = cdnpublic(isset($conf['cdnpublic']) ? $conf['cdnpublic'] : null);

// 获取模板路径
$template = isset($conf["template"]) ? $conf["template"] : 'default';
$templatepath = './template/' . $template;

// 检查模板目录是否存在
if (!is_dir($templatepath) && defined('DEBUG') && DEBUG === true) {
    error_log("Template directory not found: {$templatepath}");
}

$templateFile = $templatepath . '/index.php';

// 检查模板文件是否存在
if (!file_exists($templateFile) && defined('DEBUG') && DEBUG === true) {
    error_log("Template file not found: {$templateFile}");
}

// 设置背景图片
$background = isset($conf["background"]) ? $conf["background"] : '';
$wap_background = isset($conf["wap_background"]) ? $conf["wap_background"] : '';
$background_img = '';

if (checkmobile()) {
    if (!empty($wap_background)) {
        $background_img = $wap_background;
    } else {
        $background_img = $background;
    }
} else {
    $background_img = $background;
}

// 确保背景图片变量被定义
if (empty($background_img) && isset($conf["background"])) {
    $background_img = $conf["background"];
}
