<?php
/*
 * [二次开发] 本文件在原版 LyLme Spage 基础上修改/新增，改动说明见 docs/修改清单.md
 * 原项目：https://github.com/LyLme/lylme_spage （Apache License 2.0）
 */
/**
 * ============================================================
 * 代理检测管理页（二次开发）
 * ------------------------------------------------------------
 * 功能：
 *   1. 配置本地代理与主/备用订阅
 *   2. 一键刷新订阅（主订阅失败自动切换备用）
 *   3. 一键测速并自动选择最快且可用的节点
 *   4. 批量检测哪些链接需要 VPN
 *   5. 抓取全部图标 / 只重新抓取失败图标
 *   6. 订阅信息面板（名称、流量、到期、当前节点、延迟）
 * ============================================================
 */
include_once("../include/common.php");
include_once("../include/member.php");
if (!isset($islogin) || $islogin !== 1) {
    header("Location: ./login.php");
    exit;
}

$msg = '';
if (isset($_GET['save']) && $_GET['save'] === '1') {
    $items = array(
        'proxy_enable'            => isset($_POST['proxy_enable']) && $_POST['proxy_enable'] === '1' ? '1' : '0',
        'proxy_url'               => trim((string) ($_POST['proxy_url'] ?? '')),
        'proxy_subscribe'         => trim((string) ($_POST['proxy_subscribe'] ?? '')),
        'proxy_subscribe_backup'  => trim((string) ($_POST['proxy_subscribe_backup'] ?? '')),
        'proxy_auto_icon'         => isset($_POST['proxy_auto_icon']) && $_POST['proxy_auto_icon'] === '1' ? '1' : '0',
        'proxy_agent_url'         => trim((string) ($_POST['proxy_agent_url'] ?? '')),
        'proxy_agent_token'       => trim((string) ($_POST['proxy_agent_token'] ?? '')),
    );
    $okAll = true;
    foreach ($items as $k => $v) {
        if (!saveSetting($k, $v, '代理检测配置')) { $okAll = false; }
    }
    $msg = $okAll
        ? '<div class="alert alert-success">配置已保存</div>'
        : '<div class="alert alert-danger">部分配置保存失败，请重试</div>';
}

// 直接读库，避免 static 缓存读到旧值
$cfg = array('enable' => true, 'url' => 'http://127.0.0.1:7890', 'subscribe' => '', 'subscribe_backup' => '', 'auto_icon' => true, 'agent_url' => 'http://172.19.0.1:7891', 'agent_token' => '');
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

// 统计数据
$totalLinks = 0; $vpnLinks = 0;
$r1 = $DB->query("SELECT COUNT(*) AS c FROM `lylme_links`");
if ($r1 && ($x = $DB->fetch($r1))) { $totalLinks = (int) $x['c']; }
$r2 = $DB->query("SELECT COUNT(*) AS c FROM `lylme_links` WHERE `need_vpn`=1");
if ($r2 && ($x = $DB->fetch($r2))) { $vpnLinks = (int) $x['c']; }

$title = '代理检测';
include './head.php';
?>
<main class="lyear-layout-content">
  <div class="container-fluid">
    <div class="row">
      <div class="col-12">
        <?php echo $msg; ?>

        <!-- 概览 -->
        <div class="row" style="margin-bottom:4px">
          <div class="col-md-3 col-6">
            <div class="card"><div class="card-body">
              <p class="text-muted" style="margin:0">链接总数</p>
              <h3 style="margin:4px 0 0"><?php echo $totalLinks; ?></h3>
            </div></div>
          </div>
          <div class="col-md-3 col-6">
            <div class="card"><div class="card-body">
              <p class="text-muted" style="margin:0">需 VPN</p>
              <h3 style="margin:4px 0 0;color:#4b6ef5"><?php echo $vpnLinks; ?></h3>
            </div></div>
          </div>
          <div class="col-md-3 col-6">
            <div class="card"><div class="card-body">
              <p class="text-muted" style="margin:0">当前节点</p>
              <h5 style="margin:6px 0 0" id="curNode">读取中…</h5>
            </div></div>
          </div>
          <div class="col-md-3 col-6">
            <div class="card"><div class="card-body">
              <p class="text-muted" style="margin:0">节点延迟</p>
              <h5 style="margin:6px 0 0" id="curDelay">—</h5>
            </div></div>
          </div>
        </div>

        <!-- 简单设置 -->
        <div class="card" style="margin-top:16px" id="simpleCard">
          <div class="card-header d-flex justify-content-between align-items-center">
            <h4 class="card-title" style="margin:0"><i class="mdi mdi-flash"></i> 简单设置</h4>
            <span class="badge bg-<?php echo $cfg['enable'] && $cfg['subscribe'] !== '' ? 'success' : 'secondary'; ?>" id="simpleState">
              <?php echo $cfg['enable'] && $cfg['subscribe'] !== '' ? '已启用' : '未启用'; ?>
            </span>
          </div>
          <div class="card-body">
            <p class="text-muted" style="margin-bottom:12px">
              只填一条订阅链接就行：系统会自动拉取节点、测速选最快的节点、再验证本地代理是否连通，其它参数用服务器默认值。
            </p>
            <div class="d-flex flex-wrap" style="gap:8px">
              <input type="text" class="form-control" id="simpleSub" style="flex:1 1 320px"
                placeholder="https://… 订阅链接（Clash 格式）"
                value="<?php echo htmlspecialchars($cfg['subscribe']); ?>">
              <button type="button" class="btn btn-primary" id="btn-simple-save" style="flex:0 0 auto">保存并自动识别</button>
            </div>
            <div class="mt-2" style="font-size:13px">
              <a href="javascript:;" id="simpleBackupToggle" class="text-decoration-none">＋ 添加备用订阅（可选）</a>
              <div id="simpleBackupBox" style="display:none;margin-top:8px">
                <input type="text" class="form-control" id="simpleSubBackup"
                  placeholder="https://… 备用订阅链接（主订阅失效时自动切换，留空不用）"
                  value="<?php echo htmlspecialchars($cfg['subscribe_backup']); ?>">
                <small class="text-muted d-block" style="margin-top:4px">两个链接不能相同；留空保存＝删除备用订阅。</small>
              </div>
            </div>

            <div id="simpleStatus" class="mt-2" style="display:none;font-size:13px;line-height:1.6"></div>
            <small class="text-muted d-block mt-2">
              识别过程大约 10–60 秒；本地代理地址 / 管理服务地址 / 通信令牌已自动使用默认值，需要改请展开下方「高级设置」。
            </small>
          </div>
        </div>

        <!-- 订阅信息 -->
        <div class="card" style="margin-top:8px">
          <div class="card-header d-flex justify-content-between align-items-center">
            <h4 class="card-title" style="margin:0"><i class="mdi mdi-card-account-details-outline"></i> 订阅信息</h4>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="btn-subinfo">刷新信息</button>
          </div>
          <div class="card-body">
            <div class="table-responsive">
              <table class="table table-sm" style="margin:0">
                <tbody>
                  <tr><th style="width:130px">订阅来源</th><td id="infoSource">—</td></tr>
                  <tr><th>订阅链接</th><td id="infoSubLink" style="word-break:break-all">
                    <?php
                    $subShow = $cfg['subscribe'] !== '' ? $cfg['subscribe'] : $cfg['subscribe_backup'];
                    if ($subShow === '') {
                        echo '<span class="text-muted">未配置</span>';
                    } else {
                        $len = strlen($subShow);
                        echo htmlspecialchars($len > 68 ? substr($subShow, 0, 34) . ' … ' . substr($subShow, -24) : $subShow);
                    }
                    ?>
                  </td></tr>
                  <tr><th>订阅名称</th><td id="infoName">—</td></tr>
                  <tr><th>流量使用</th><td id="infoTraffic">—</td></tr>
                  <tr><th>到期时间</th><td id="infoExpire">—</td></tr>
                  <tr><th>节点数量</th><td id="infoNodes">—</td></tr>
                  <tr><th>配置更新时间</th><td id="infoUpdated">—</td></tr>
                  <tr><th>内核版本</th><td id="infoVersion">—</td></tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <!-- 高级设置 -->
        <div class="card" style="margin-top:16px">
          <div class="card-header d-flex justify-content-between align-items-center">
            <h4 class="card-title" style="margin:0"><i class="mdi mdi-tune"></i> 高级设置</h4>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="btn-adv-toggle" aria-expanded="false">展开</button>
          </div>
          <div class="card-body" id="advBox" style="display:none">
            <p class="text-muted" style="margin-bottom:14px">
              一般无需修改。只有在换了部署环境（容器网关 IP 变了）、要用备用订阅、或要关掉自动抓图标时，才需要动这里。
            </p>
            <form method="post" action="?save=1">
              <div class="form-group">
                <label>启用代理检测模式</label>
                <div>
                  <label class="radio-inline"><input type="radio" name="proxy_enable" value="1" <?php echo $cfg['enable'] ? 'checked' : ''; ?>> 开启</label>
                  <label class="radio-inline" style="margin-left:16px"><input type="radio" name="proxy_enable" value="0" <?php echo !$cfg['enable'] ? 'checked' : ''; ?>> 关闭</label>
                </div>
                <small class="form-text text-muted">开启后，后台可自动识别需 VPN 的站点，并通过代理抓取图标</small>
              </div>

              <div class="form-group">
                <label>本地代理地址</label>
                <input type="text" class="form-control" name="proxy_url" value="<?php echo htmlspecialchars($cfg['url']); ?>" placeholder="http://172.19.0.1:7890">
                <small class="form-text text-muted">容器访问宿主机 mihomo 的地址，通常为 Docker 网关 IP + 7890</small>
              </div>

              <div class="form-group">
                <label>主订阅链接</label>
                <input type="text" class="form-control" name="proxy_subscribe" value="<?php echo htmlspecialchars($cfg['subscribe']); ?>" placeholder="https://...">
                <small class="form-text text-muted">用于刷新节点，需支持 Clash 格式</small>
              </div>

              <div class="form-group">
                <label>备用订阅链接 <span class="badge badge-info">容灾</span></label>
                <input type="text" class="form-control" name="proxy_subscribe_backup" value="<?php echo htmlspecialchars($cfg['subscribe_backup']); ?>" placeholder="主订阅失效时自动使用">
                <small class="form-text text-muted">刷新订阅时若主订阅失败，会自动改用备用订阅</small>
              </div>

              <div class="form-group">
                <label>自动抓取图标</label>
                <div>
                  <label class="radio-inline"><input type="radio" name="proxy_auto_icon" value="1" <?php echo $cfg['auto_icon'] ? 'checked' : ''; ?>> 开启</label>
                  <label class="radio-inline" style="margin-left:16px"><input type="radio" name="proxy_auto_icon" value="0" <?php echo !$cfg['auto_icon'] ? 'checked' : ''; ?>> 关闭</label>
                </div>
              </div>

              <div class="form-group">
                <label>代理管理服务地址</label>
                <input type="text" class="form-control" name="proxy_agent_url" value="<?php echo htmlspecialchars($cfg['agent_url']); ?>" placeholder="http://172.19.0.1:7891">
                <small class="form-text text-muted">宿主机上 nav-proxy-agent 的地址，负责拉订阅、重启内核、测速</small>
              </div>

              <div class="form-group">
                <label>服务通信令牌</label>
                <input type="text" class="form-control" name="proxy_agent_token" value="<?php echo htmlspecialchars($cfg['agent_token']); ?>" placeholder="与宿主机 /opt/nav-proxy-agent/token.txt 一致">
              </div>

              <button type="submit" class="btn btn-primary">保存配置</button>
            </form>
          </div>
        </div>

        <!-- 操作 -->
        <div class="card" style="margin-top:16px">
          <div class="card-header">
            <h4 class="card-title"><i class="mdi mdi-refresh"></i> 订阅与批量操作</h4>
          </div>
          <div class="card-body">
            <p class="text-muted">批量检测会逐个访问所有链接：直连可达标记为正常；直连失败但代理可达，自动标记为需 VPN。</p>
            <div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:14px">
              <button type="button" class="btn btn-primary" id="btn-refresh-sub">刷新订阅（主备自动切换）</button>
              <button type="button" class="btn btn-info" id="btn-select-best">测速并选最快节点</button>
              <button type="button" class="btn btn-secondary" id="btn-check-all">批量检测全部链接</button>
              <button type="button" class="btn btn-success" id="btn-icon-all">重新抓取全部图标</button>
              <button type="button" class="btn btn-warning" id="btn-icon-failed">只重抓失败图标</button>
            </div>
            <div id="progress" class="alert alert-info" style="display:none"></div>
            <pre id="result" style="white-space:pre-wrap;max-height:380px;overflow:auto;background:#f7f8fa;padding:12px;border-radius:6px;font-size:12px;margin:0"></pre>
          </div>
        </div>

      </div>
    </div>
  </div>
</main>

<script>
(function () {
  var $ = function (id) { return document.getElementById(id); };

  function setText(id, v) { var el = $(id); if (el) { el.textContent = v; } }

  function formatBytes(n) {
    n = Number(n) || 0;
    if (n <= 0) { return '—'; }
    var u = ['B', 'KB', 'MB', 'GB', 'TB'];
    var i = 0;
    while (n >= 1024 && i < u.length - 1) { n = n / 1024; i++; }
    return n.toFixed(n >= 100 ? 0 : 2) + ' ' + u[i];
  }

  function formatTime(ts) {
    ts = Number(ts) || 0;
    if (ts <= 0) { return '—'; }
    var d = new Date(ts * 1000);
    var p = function (x) { return x < 10 ? '0' + x : x; };
    return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()) + ' ' + p(d.getHours()) + ':' + p(d.getMinutes());
  }

  function request(url, method, body) {
    return new Promise(function (resolve) {
      var xhr = new XMLHttpRequest();
      xhr.open(method || 'GET', url, true);
      xhr.setRequestHeader('Content-Type', 'application/json');
      xhr.onreadystatechange = function () {
        if (xhr.readyState !== 4) { return; }
        try { resolve(JSON.parse(xhr.responseText)); }
        catch (e) { resolve({ ok: false, error: xhr.responseText.slice(0, 300) }); }
      };
      xhr.send(body ? JSON.stringify(body) : null);
    });
  }

  // ---- 订阅信息 ----
  function loadSubInfo(silent) {
    request('./ajax_proxy.php?submit=sub_info').then(function (d) {
      if (!d || !d.data) { return; }
      var i = d.data;
      setText('infoSource', i.source || '—');
      setText('infoName', i.name || '—');
      var used = (Number(i.used) || 0);
      var total = (Number(i.total) || 0);
      var left = total > 0 ? Math.max(total - used, 0) : 0;
      setText('infoTraffic', total > 0
        ? formatBytes(used) + ' / ' + formatBytes(total) + '（剩余 ' + formatBytes(left) + '）'
        : (used > 0 ? formatBytes(used) + ' / 未知总量' : '—'));
      setText('infoExpire', i.expire ? formatTime(i.expire) : (i.expire_text || '—'));
      setText('infoNodes', i.nodes ? (i.nodes + ' 个') : '—');
      setText('infoUpdated', i.config_updated ? formatTime(i.config_updated) : '—');
      setText('infoVersion', i.version || '—');
      setText('curNode', i.node || '未连接');
      setText('curDelay', i.delay ? (i.delay + ' ms') : '—');
      if (!silent && i.error) { $('result').textContent = '订阅信息：' + i.error; }
    });
  }

  // ---- 批量操作 ----
  function run(url, btn, label, payload) {
    if (!confirm('确定执行「' + label + '」？可能需要几分钟。')) { return; }
    var p = $('progress'), r = $('result');
    p.style.display = 'block';
    p.textContent = '正在执行 ' + label + ' …';
    r.textContent = '';
    btn.disabled = true;
    request(url, payload ? 'POST' : 'GET', payload).then(function (d) {
      btn.disabled = false;
      p.textContent = label + ' 执行完毕';
      r.textContent = (d && d.msg ? d.msg : '') + '\n' + (d && d.data ? (typeof d.data === 'string' ? d.data : JSON.stringify(d.data, null, 2)) : '');
      loadSubInfo(true);
    });
  }

  // ---- 高级设置展开 / 收起 ----
  var advBtn = $('btn-adv-toggle'), advBox = $('advBox');
  if (advBtn && advBox) {
    advBtn.onclick = function () {
      var open = advBox.style.display === 'none';
      advBox.style.display = open ? '' : 'none';
      advBtn.textContent = open ? '收起' : '展开';
      advBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (!open) { advBtn.blur(); }
    };
  }

  // ---- 简单设置：可选备用订阅折叠 ----
  var backupToggle = $('simpleBackupToggle'), backupBox = $('simpleBackupBox'), backupInput = $('simpleSubBackup');
  function setBackupOpen(open) {
    if (!backupBox || !backupToggle) { return; }
    backupBox.style.display = open ? '' : 'none';
    backupToggle.textContent = open ? '－ 收起备用订阅' : '＋ 添加备用订阅（可选）';
  }
  if (backupToggle) {
    backupToggle.onclick = function () { setBackupOpen(backupBox.style.display === 'none'); };
  }
  // 已经配置过备用订阅 → 默认展开
  if (backupInput && backupInput.value.trim() !== '') { setBackupOpen(true); }

  // ---- 简单设置：一条订阅链接自动识别 ----
  var simpleBtn = $('btn-simple-save');
  if (simpleBtn) {
    simpleBtn.onclick = function () {
      var sub = ($('simpleSub').value || '').trim();
      var box = $('simpleStatus');
      box.style.display = '';
      if (!sub) {
        box.className = 'mt-2 text-danger';
        box.textContent = '请先填写订阅链接';
        return;
      }
      if (!/^https?:\/\//i.test(sub)) {
        box.className = 'mt-2 text-danger';
        box.textContent = '订阅链接需要以 http:// 或 https:// 开头';
        return;
      }
      var bk = (backupBox && backupBox.style.display !== 'none' && backupInput) ? (backupInput.value || '').trim() : '';
      if (bk !== '' && !/^https?:\/\//i.test(bk)) {
        box.className = 'mt-2 text-danger';
        box.textContent = '备用订阅链接需要以 http:// 或 https:// 开头';
        return;
      }
      if (bk !== '' && bk === sub) {
        box.className = 'mt-2 text-danger';
        box.textContent = '备用订阅不能和主订阅是同一个链接';
        return;
      }
      var t0 = Date.now();
      simpleBtn.disabled = true;
      box.className = 'mt-2 text-muted';
      box.textContent = '正在识别：拉取订阅 → 测速选节点 → 验证本地代理…';
      var timer = setInterval(function () {
        box.textContent = '正在识别…已用 ' + Math.round((Date.now() - t0) / 1000) + ' 秒（首次拉订阅会久一点）';
      }, 1000);

      var qs = ['submit=quick_setup', 'sub=' + encodeURIComponent(sub)];
      // 只有展开过备用订阅时才提交该字段，避免把已有的备用订阅清掉
      if (backupBox && backupBox.style.display !== 'none' && backupInput) {
        qs.push('backup=' + encodeURIComponent((backupInput.value || '').trim()));
      }
      fetch('./ajax_proxy.php?' + qs.join('&'), { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          clearInterval(timer);
          simpleBtn.disabled = false;
          var ok = d && d.code == 200;
          box.className = 'mt-2 ' + (ok ? 'text-success' : 'text-danger');
          var html = (d && d.msg ? d.msg : '识别失败');
          var info = d && d.data ? d.data : null;
          if (info) {
            var parts = [];
            if (info.nodes) { parts.push('节点 ' + info.nodes + ' 个'); }
            if (info.source) { parts.push('来源 ' + info.source); }
            if (info.node) { parts.push('当前 ' + info.node + (info.delay ? '（' + info.delay + ' ms）' : '')); }
            parts.push(info.probe_ok ? '代理连通' : '代理不通');
            html += '　·　' + parts.join(' · ');
          }
          box.innerHTML = html + (info && info.steps && info.steps.length
            ? '<div class="text-muted" style="font-size:12px;margin-top:4px">' + info.steps.join('；') + '</div>' : '');
          try { box.scrollIntoView({ block: 'center' }); } catch (e) { }
          if (ok && info) {
            // 不整页刷新，保留识别结果；就地更新订阅链接与订阅信息
            var linkCell = $('infoSubLink');
            if (linkCell && info.sub) {
              var sTxt = info.sub.length > 68
                ? info.sub.slice(0, 34) + ' … ' + info.sub.slice(-24)
                : info.sub;
              linkCell.textContent = sTxt;
            }
            var badge = $('simpleState');
            if (badge) {
              badge.className = 'badge bg-' + (info.probe_ok ? 'success' : 'warning');
              badge.textContent = info.probe_ok ? '已启用' : '已保存·待排查';
            }
            loadSubInfo(true);
            if (info.probe_ok) {
              setTimeout(function () { loadSubInfo(true); }, 1200);
            }
          }
        })
        .catch(function (e) {
          clearInterval(timer);
          simpleBtn.disabled = false;
          box.className = 'mt-2 text-danger';
          box.textContent = '请求失败：' + e;
        });
    };
  }

  $('btn-subinfo').onclick = function () { loadSubInfo(false); };
  $('btn-refresh-sub').onclick = function () { run('./ajax_proxy.php?submit=refresh_sub', this, '刷新订阅'); };
  $('btn-select-best').onclick = function () { run('./ajax_proxy.php?submit=select_best', this, '测速选节点'); };
  $('btn-check-all').onclick = function () { run('./ajax_proxy.php?submit=check_all', this, '批量检测全部链接'); };
  $('btn-icon-all').onclick = function () { run('./ajax_proxy.php?submit=icon_all', this, '重新抓取全部图标'); };
  $('btn-icon-failed').onclick = function () { run('./ajax_proxy.php?submit=icon_failed', this, '重抓失败图标'); };

  loadSubInfo(true);
})();
</script>
<?php include './footer.php'; ?>
