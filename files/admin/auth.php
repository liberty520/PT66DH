<?php
/*
 * [二次开发] 本文件在原版 LyLme Spage 基础上修改/新增，改动说明见 docs/修改清单.md
 * 原项目：https://github.com/LyLme/lylme_spage （Apache License 2.0）
 */
/*
 * 授权管理（二次开发 2026-11-28）
 * ------------------------------------------------------------
 * 管理「免密解锁」用的授权链接与已授权设备：
 *   - 授权链接：自定义 / 随机生成，可设有效期与可用次数，可停用、重置、删除
 *   - 已授权设备：查看设备 / 来源 / IP / 最近使用，可停用、删除、撤销全部
 * 前台手势：首页侧栏「分组」连点 3 次 → POST /pwd/auto.php
 * ------------------------------------------------------------
 */
include_once("../include/common.php");
include_once("../include/member.php");
if (!isset($islogin) || $islogin !== 1) {
    header('Location: ./login.php');
    exit;
}

$set = isset($_GET['set']) ? (string) $_GET['set'] : '';

// 数据表兜底（正常已由 SQL 建好，这里防止旧站点直接覆盖文件后报错）
$DB->query("CREATE TABLE IF NOT EXISTS `lylme_auth_tokens` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `token` varchar(64) NOT NULL,
  `name` varchar(64) NOT NULL DEFAULT '',
  `expire_at` int(11) NOT NULL DEFAULT 0,
  `max_uses` int(11) NOT NULL DEFAULT 0,
  `used_count` int(11) NOT NULL DEFAULT 0,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` int(11) NOT NULL DEFAULT 0,
  `last_used_at` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `token` (`token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$DB->query("CREATE TABLE IF NOT EXISTS `lylme_auth_devices` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uuid` varchar(64) NOT NULL,
  `token_id` int(11) NOT NULL DEFAULT 0,
  `token` varchar(64) NOT NULL DEFAULT '',
  `name` varchar(64) NOT NULL DEFAULT '',
  `ua` varchar(255) NOT NULL DEFAULT '',
  `ip` varchar(64) NOT NULL DEFAULT '',
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` int(11) NOT NULL DEFAULT 0,
  `last_seen_at` int(11) NOT NULL DEFAULT 0,
  `last_ip` varchar(64) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uuid` (`uuid`),
  KEY `token_id` (`token_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

/** 生成本站授权链接 */
function auth_link_url($token)
{
    $https = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
    $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
    return ($https ? 'https://' : 'http://') . $host . '/pwd/auto.php?k=' . $token;
}

/* ---------------- 动作处理（先处理再输出，方便 header 跳转） ---------------- */

if ($set !== '') {
    $back = './auth.php';
    $msg  = '';

    if ($set === 'add_token') {
        $name  = trim(isset($_POST['name']) ? (string) $_POST['name'] : '');
        $token = trim(isset($_POST['token']) ? (string) $_POST['token'] : '');
        $days  = intval(isset($_POST['days']) ? $_POST['days'] : 0);
        $max   = intval(isset($_POST['max_uses']) ? $_POST['max_uses'] : 0);
        if ($token === '') {
            $token = bin2hex(random_bytes(16));
        } else {
            $token = preg_replace('/[^A-Za-z0-9_\-]/', '', $token);
        }
        if (strlen($token) < 6) {
            $msg = 'err_token';
        } else {
            $exists = $DB->get_row("SELECT `id` FROM `lylme_auth_tokens` WHERE `token` = '" . $DB->escape($token) . "' LIMIT 1");
            if ($exists) {
                $msg = 'err_dup';
            } else {
                $now    = time();
                $expire = $days > 0 ? $now + $days * 86400 : 0;
                if ($name === '') {
                    $name = '授权链接';
                }
                $DB->query("INSERT INTO `lylme_auth_tokens` (`token`, `name`, `expire_at`, `max_uses`, `used_count`, `status`, `created_at`, `last_used_at`)"
                    . " VALUES ('" . $DB->escape($token) . "', '" . $DB->escape($name) . "', " . $expire . ", " . max(0, $max) . ", 0, 1, " . $now . ", 0)");
                $msg = 'added';
            }
        }
    } elseif ($set === 'toggle_token') {
        $id = intval(isset($_GET['id']) ? $_GET['id'] : 0);
        $DB->query("UPDATE `lylme_auth_tokens` SET `status` = 1 - `status` WHERE `id` = " . $id);
        $msg = 'toggled';
    } elseif ($set === 'reset_token') {
        $id = intval(isset($_GET['id']) ? $_GET['id'] : 0);
        $DB->query("UPDATE `lylme_auth_tokens` SET `used_count` = 0 WHERE `id` = " . $id);
        $msg = 'reset';
    } elseif ($set === 'del_token') {
        $id = intval(isset($_GET['id']) ? $_GET['id'] : 0);
        $DB->query("DELETE FROM `lylme_auth_devices` WHERE `token_id` = " . $id);
        $DB->query("DELETE FROM `lylme_auth_tokens` WHERE `id` = " . $id);
        $msg = 'deleted';
    } elseif ($set === 'rename_device') {
        $id   = intval(isset($_POST['id']) ? $_POST['id'] : 0);
        $name = trim(isset($_POST['name']) ? (string) $_POST['name'] : '');
        if ($name !== '') {
            $DB->query("UPDATE `lylme_auth_devices` SET `name` = '" . $DB->escape(mb_substr($name, 0, 30, 'UTF-8')) . "' WHERE `id` = " . $id);
        }
        $msg = 'renamed';
    } elseif ($set === 'toggle_device') {
        $id = intval(isset($_GET['id']) ? $_GET['id'] : 0);
        $DB->query("UPDATE `lylme_auth_devices` SET `status` = 1 - `status` WHERE `id` = " . $id);
        $msg = 'device_toggled';
    } elseif ($set === 'del_device') {
        $id = intval(isset($_GET['id']) ? $_GET['id'] : 0);
        $DB->query("DELETE FROM `lylme_auth_devices` WHERE `id` = " . $id);
        $msg = 'device_deleted';
    } elseif ($set === 'del_devices_all') {
        $DB->query("DELETE FROM `lylme_auth_devices`");
        $msg = 'devices_cleared';
    }

    header('Location: ' . $back . '?msg=' . $msg);
    exit;
}

$msgMap = array(
    'added'           => array('success', '授权链接已生成'),
    'toggled'         => array('success', '授权链接状态已切换'),
    'reset'           => array('success', '使用次数已重置'),
    'deleted'         => array('success', '授权链接及其设备已删除'),
    'renamed'         => array('success', '设备备注已更新'),
    'device_toggled'  => array('success', '设备状态已切换'),
    'device_deleted'  => array('success', '设备已撤销授权'),
    'devices_cleared' => array('success', '已撤销全部设备'),
    'err_token'       => array('danger', '授权码至少 6 位，只能包含字母、数字、下划线和中划线'),
    'err_dup'         => array('danger', '这个授权码已经存在，换一个吧'),
);
$msgKey = isset($_GET['msg']) ? (string) $_GET['msg'] : '';
$flash  = isset($msgMap[$msgKey]) ? $msgMap[$msgKey] : null;

/* ---------------- 数据 ---------------- */

$tokens = array();
$trs    = $DB->query("SELECT * FROM `lylme_auth_tokens` ORDER BY `id` DESC");
if ($trs) {
    while ($r = $DB->fetch($trs)) {
        $tokens[] = $r;
    }
}
$devices    = array();
$tokenNames = array();
foreach ($tokens as $t) {
    $tokenNames[(int) $t['id']] = $t['name'];
}
$drs = $DB->query("SELECT * FROM `lylme_auth_devices` ORDER BY `id` DESC");
if ($drs) {
    while ($r = $DB->fetch($drs)) {
        $devices[] = $r;
    }
}
$onlineCount = 0;
foreach ($devices as $d) {
    if ((int) $d['status'] === 1) {
        $onlineCount++;
    }
}

$title = '授权管理';
include './head.php';
?>
<style>
    .auth-link-cell code {
        display: inline-block;
        max-width: 214px;
        font-size: 12px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        vertical-align: middle;
    }

    .auth-token-form .form-group {
        margin-bottom: 10px
    }

    .auth-token-form label {
        font-weight: 600;
        font-size: 13px;
        margin-bottom: 4px
    }

    .auth-hint {
        color: #8892a0;
        font-size: 12px
    }

    .auth-table td {
        vertical-align: middle !important
    }

    .auth-device-ua {
        display: block;
        max-width: 240px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        color: #9aa4b2;
        font-size: 12px
    }

    .badge-soft {
        display: inline-block;
        padding: 1px 8px;
        border-radius: 10px;
        font-size: 12px;
        white-space: nowrap
    }

    .auth-table td.nowrap,
    .auth-table th.nowrap {
        white-space: nowrap
    }

    .auth-link-btns {
        display: inline-block;
        white-space: nowrap
    }

    .badge-soft.on {
        background: #e8f7ee;
        color: #0b7d45
    }

    .badge-soft.off {
        background: #f3f4f6;
        color: #8a94a2
    }

    @media only screen and (max-width: 768px) {
        #authStatBar {
            padding: 10px 12px;
            font-size: 13px;
            line-height: 1.55
        }

        #authStatBar .tips {
            display: none
        }
    }
</style>
<main class="lyear-layout-content">
    <div class="container-fluid">
        <div class="row">
            <div class="col-lg-12">

                <?php if ($flash): ?>
                    <div class="alert alert-<?php echo $flash[0]; ?> alert-dismissible fade show">
                        <?php echo htmlspecialchars($flash[1], ENT_QUOTES, 'UTF-8'); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <div class="alert alert-info alert-stat" id="authStatBar">
                    <div><i class="mdi mdi-account-key mdi-alert-icon"></i>
                        <span style="display:inline;min-width:0">
                            授权链接 <b><?php echo count($tokens); ?></b> 条 / 已授权设备 <b><?php echo $onlineCount; ?></b> 台（共 <?php echo count($devices); ?> 条记录）· 设备在首页连点侧栏「分组」3 次即可免密进入加密分组
                        </span>
                    </div>
                    <i class="mdi mdi-help-circle tips"></i>
                </div>

                <!-- 新建授权链接 -->
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title mb-3"><i class="mdi mdi-link-variant"></i> 新建授权链接</h5>
                        <form method="post" action="./auth.php?set=add_token">
                            <div class="row auth-token-form">
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>名称（备注）</label>
                                        <input type="text" class="form-control" name="name" maxlength="64" placeholder="如：我的 iPhone">
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>授权码（留空随机生成）</label>
                                        <div class="input-group">
                                            <input type="text" class="form-control" name="token" id="authTokenInput" maxlength="64"
                                                placeholder="自定义，或点右侧随机" autocomplete="off">
                                            <span class="input-group-btn">
                                                <button class="btn btn-default" type="button" onclick="authRandom()">随机</button>
                                            </span>
                                        </div>
                                        <small class="auth-hint">字母/数字/下划线/中划线，至少 6 位</small>
                                    </div>
                                </div>
                                <div class="col-md-2">
                                    <div class="form-group">
                                        <label>有效期（天）</label>
                                        <input type="number" min="0" class="form-control" name="days" value="0">
                                        <small class="auth-hint">0 = 永久</small>
                                    </div>
                                </div>
                                <div class="col-md-2">
                                    <div class="form-group">
                                        <label>可授权设备数</label>
                                        <input type="number" min="0" class="form-control" name="max_uses" value="0">
                                        <small class="auth-hint">0 = 不限</small>
                                    </div>
                                </div>
                                <div class="col-md-1">
                                    <div class="form-group">
                                        <label>&nbsp;</label>
                                        <button type="submit" class="btn btn-primary w-100">生成</button>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- 授权链接列表 -->
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title mb-3"><i class="mdi mdi-link-variant"></i> 授权链接
                            <small class="text-muted" style="font-size:12px">（链接等于钥匙，只发给你自己的设备）</small>
                        </h5>
                        <div class="table-responsive">
                            <table class="table table-striped auth-table">
                                <thead>
                                    <tr>
                                        <th>名称</th>
                                        <th>授权链接<span class="auth-hint">（token）</span></th>
                                        <th class="nowrap">状态</th>
                                        <th class="nowrap">有效期</th>
                                        <th class="nowrap">使用</th>
                                        <th class="nowrap">最近使用</th>
                                        <th style="width:210px">操作</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($tokens)): ?>
                                        <tr>
                                            <td colspan="7" class="text-center text-muted" style="padding:26px 0">还没有授权链接，先在上面生成一条</td>
                                        </tr>
                                    <?php endif; ?>
                                    <?php foreach ($tokens as $t):
                                        $tid      = (int) $t['id'];
                                        $url      = auth_link_url($t['token']);
                                        $expired  = (int) $t['expire_at'] > 0 && (int) $t['expire_at'] < time();
                                        $usedUp   = (int) $t['max_uses'] > 0 && (int) $t['used_count'] >= (int) $t['max_uses'];
                                        $usable   = (int) $t['status'] === 1 && !$expired && !$usedUp;
                                    ?>
                                        <tr>
                                            <td>
                                                <?php echo htmlspecialchars($t['name'], ENT_QUOTES, 'UTF-8'); ?>
                                                <div class="auth-hint">#<?php echo $tid; ?> · <?php echo date('Y-m-d H:i', (int) $t['created_at']); ?></div>
                                            </td>
                                            <td class="auth-link-cell">
                                                <code title="<?php echo htmlspecialchars($url, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars('k=' . $t['token'], ENT_QUOTES, 'UTF-8'); ?></code>
                                                <span class="auth-link-btns">
                                                    <button class="btn btn-xs btn-info my-1" type="button" onclick="authCopy(this)" data-url="<?php echo htmlspecialchars($url, ENT_QUOTES, 'UTF-8'); ?>">复制</button>
                                                    <a class="btn btn-xs btn-default my-1" href="<?php echo htmlspecialchars($url, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener">打开</a>
                                                </span>
                                            </td>
                                            <td class="nowrap">
                                                <?php if ($usable): ?>
                                                    <span class="badge-soft on">可用</span>
                                                <?php elseif ((int) $t['status'] !== 1): ?>
                                                    <span class="badge-soft off">已停用</span>
                                                <?php elseif ($expired): ?>
                                                    <span class="badge-soft off">已过期</span>
                                                <?php else: ?>
                                                    <span class="badge-soft off">次数用完</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="nowrap">
                                                <?php echo (int) $t['expire_at'] > 0 ? date('Y-m-d H:i', (int) $t['expire_at']) : '<span class="text-muted">永久</span>'; ?>
                                            </td>
                                            <td class="nowrap">
                                                <?php echo (int) $t['used_count']; ?> / <?php echo (int) $t['max_uses'] > 0 ? (int) $t['max_uses'] : '∞'; ?>
                                            </td>
                                            <td class="text-muted nowrap" style="font-size:12px">
                                                <?php echo (int) $t['last_used_at'] > 0 ? date('Y-m-d H:i', (int) $t['last_used_at']) : '—'; ?>
                                            </td>
                                            <td class="nowrap">
                                                <a class="btn btn-xs btn-warning my-1" href="./auth.php?set=toggle_token&id=<?php echo $tid; ?>"><?php echo (int) $t['status'] === 1 ? '停用' : '启用'; ?></a>
                                                <a class="btn btn-xs btn-default my-1" href="./auth.php?set=reset_token&id=<?php echo $tid; ?>" onclick="return confirm('把这条链接的使用次数清零？')">重置次数</a>
                                                <a class="btn btn-xs btn-danger my-1" href="./auth.php?set=del_token&id=<?php echo $tid; ?>" onclick="return confirm('删除这条授权链接？用它授权的设备会一起失效。')">删除</a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- 已授权设备 -->
                <div class="card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap">
                            <h5 class="card-title mb-0"><i class="mdi mdi-cellphone"></i> 已授权设备</h5>
                            <?php if (!empty($devices)): ?>
                                <a class="btn btn-sm btn-danger" href="./auth.php?set=del_devices_all" onclick="return confirm('撤销全部设备的免密权限？之后需要在每台设备上重新打开授权链接。')">撤销全部设备</a>
                            <?php endif; ?>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-striped auth-table">
                                <thead>
                                    <tr>
                                        <th>设备</th>
                                        <th>来源链接</th>
                                        <th>IP</th>
                                        <th class="nowrap">授权时间</th>
                                        <th class="nowrap">最近使用</th>
                                        <th class="nowrap">状态</th>
                                        <th style="width:170px">操作</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($devices)): ?>
                                        <tr>
                                            <td colspan="7" class="text-center text-muted" style="padding:26px 0">还没有设备授权，用上面的链接在手机上打开一次即可</td>
                                        </tr>
                                    <?php endif; ?>
                                    <?php foreach ($devices as $d):
                                        $did = (int) $d['id'];
                                        $src = (int) $d['token_id'] > 0 && isset($tokenNames[(int) $d['token_id']])
                                            ? $tokenNames[(int) $d['token_id']]
                                            : ((int) $d['token_id'] === 0 ? '旧版迁移' : '链接已删除');
                                    ?>
                                        <tr>
                                            <td>
                                                <b><?php echo htmlspecialchars($d['name'], ENT_QUOTES, 'UTF-8'); ?></b>
                                                <span class="auth-device-ua" title="<?php echo htmlspecialchars($d['ua'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($d['ua'], ENT_QUOTES, 'UTF-8'); ?></span>
                                            </td>
                                            <td><?php echo htmlspecialchars($src, ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td class="text-muted" style="font-size:12px">
                                                <?php echo htmlspecialchars($d['ip'], ENT_QUOTES, 'UTF-8'); ?>
                                                <?php if ($d['last_ip'] !== '' && $d['last_ip'] !== $d['ip']): ?>
                                                    <div class="auth-hint">最近 <?php echo htmlspecialchars($d['last_ip'], ENT_QUOTES, 'UTF-8'); ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-muted nowrap" style="font-size:12px"><?php echo date('Y-m-d H:i', (int) $d['created_at']); ?></td>
                                            <td class="text-muted nowrap" style="font-size:12px">
                                                <?php echo (int) $d['last_seen_at'] > 0 ? date('Y-m-d H:i', (int) $d['last_seen_at']) : '—'; ?>
                                            </td>
                                            <td class="nowrap">
                                                <?php if ((int) $d['status'] === 1): ?>
                                                    <span class="badge-soft on">有效</span>
                                                <?php else: ?>
                                                    <span class="badge-soft off">已停用</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="nowrap">
                                                <button class="btn btn-xs btn-default my-1" type="button"
                                                    onclick="authRename(<?php echo $did; ?>, '<?php echo htmlspecialchars(addslashes($d['name']), ENT_QUOTES, 'UTF-8'); ?>')">改名</button>
                                                <a class="btn btn-xs btn-warning my-1" href="./auth.php?set=toggle_device&id=<?php echo $did; ?>"><?php echo (int) $d['status'] === 1 ? '停用' : '启用'; ?></a>
                                                <a class="btn btn-xs btn-danger my-1" href="./auth.php?set=del_device&id=<?php echo $did; ?>" onclick="return confirm('撤销这台设备的免密权限？')">撤销</a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <p class="auth-hint mb-0">设备被删除或停用后，即使它的浏览器还留着 cookie，连点「分组」也不会再解锁；重新打开授权链接即可恢复。</p>
                    </div>
                </div>

                <form method="post" action="./auth.php?set=rename_device" id="authRenameForm" style="display:none">
                    <input type="hidden" name="id" id="authRenameId">
                    <input type="hidden" name="name" id="authRenameName">
                </form>

            </div>
        </div>
    </div>
</main>

<script type="text/javascript">
    function authRandom() {
        var s = 'abcdef0123456789', out = '';
        for (var i = 0; i < 32; i++) out += s.charAt(Math.floor(Math.random() * s.length));
        document.getElementById('authTokenInput').value = out;
    }

    function authCopy(btn) {
        var url = btn.getAttribute('data-url') || '';
        var done = function () {
            var old = btn.innerHTML;
            btn.innerHTML = '已复制';
            setTimeout(function () { btn.innerHTML = old; }, 1200);
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(url).then(done, function () { authCopyFallback(url, done); });
        } else {
            authCopyFallback(url, done);
        }
    }

    function authCopyFallback(text, done) {
        var ta = document.createElement('textarea');
        ta.value = text;
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        try { document.execCommand('copy'); done(); } catch (e) { alert(text); }
        document.body.removeChild(ta);
    }

    function authRename(id, name) {
        var v = prompt('给这台设备起个名字（方便以后认）', name || '');
        if (v === null) return;
        v = v.trim();
        if (!v) return;
        document.getElementById('authRenameId').value = id;
        document.getElementById('authRenameName').value = v;
        document.getElementById('authRenameForm').submit();
    }
</script>
<?php include './footer.php'; ?>
