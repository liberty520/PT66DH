<?php
/*
 * [二次开发] 本文件在原版 LyLme Spage 基础上修改/新增，改动说明见 docs/修改清单.md
 * 原项目：https://github.com/LyLme/lylme_spage （Apache License 2.0）
 */
/**
 * ============================================================
 * 横幅展示管理（二次开发）
 * 上传顶部横幅图片，自适应任意分辨率显示
 * 数据保存在 lylme_config.theme_config_{当前主题} 的
 *   banner_image / banner_link / banner_html 三个键
 * ============================================================
 */
include_once("../include/common.php");
include_once("../include/member.php");

if (!isset($islogin) || $islogin !== 1) {
    header("Location: ./login.php");
    exit;
}

/** 读取当前主题配置数组 */
function banner_get_config($conf)
{
    $key = "theme_config_" . $conf['template'];
    $raw = isset($conf[$key]) ? $conf[$key] : '';
    $arr = json_decode((string) $raw, true);
    return is_array($arr) ? $arr : array();
}

/** 写回主题配置数组 */
function banner_save_config($conf, $arr, $desc)
{
    $key = "theme_config_" . $conf['template'];
    return saveSetting($key, json_encode($arr, JSON_UNESCAPED_UNICODE), $desc);
}

$msg = '';
$msgType = 'success';

// 图片存放目录（相对于站点根）
$relDir = '/assets/img/banner';
$absDir = dirname(__DIR__) . $relDir;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) ? $_POST['action'] : 'save';

    if ($action === 'delete') {
        $cfg = banner_get_config($conf);
        if (!empty($cfg['banner_image'])) {
            $old = dirname(__DIR__) . '/' . ltrim($cfg['banner_image'], '/');
            if (is_file($old) && strpos(realpath($old), realpath($absDir)) === 0) {
                @unlink($old);
            }
        }
        $cfg['banner_image'] = '';
        banner_save_config($conf, $cfg, '横幅展示');
        $msg = '横幅已删除';
    } else {
        $cfg = banner_get_config($conf);
        $cfg['banner_link'] = isset($_POST['banner_link']) ? trim((string) $_POST['banner_link']) : '';
        $cfg['banner_html'] = isset($_POST['banner_html']) ? (string) $_POST['banner_html'] : '';
        // 首页右侧时钟开关：'1' 显示（默认） / '0' 不显示，横幅自动占满整行
        $cfg['banner_clock'] = (isset($_POST['banner_clock']) && (string) $_POST['banner_clock'] === '1') ? '1' : '0';
        // 横幅按图片原比例显示（'' 关 / '1' 开），开启后不裁切，热区与图片 1:1
        $cfg['banner_fit'] = (isset($_POST['banner_fit']) && (string) $_POST['banner_fit'] === '1') ? '1' : '';

        // 图片热区（最多 6 个，坐标是图片宽高的百分比，0-100）
        $spots = array();
        $raw   = isset($_POST['banner_hotspots']) ? (string) $_POST['banner_hotspots'] : '';
        $arr   = json_decode($raw, true);
        if (is_array($arr)) {
            foreach ($arr as $sp) {
                if (count($spots) >= 6) { break; }
                if (!is_array($sp)) { continue; }
                $url = trim((string) (isset($sp['url']) ? $sp['url'] : ''));
                if ($url === '') { continue; } // 没链接的热区没有意义
                $x = max(0, min(100, (float) (isset($sp['x']) ? $sp['x'] : 0)));
                $y = max(0, min(100, (float) (isset($sp['y']) ? $sp['y'] : 0)));
                $w = max(1, min(100 - $x, (float) (isset($sp['w']) ? $sp['w'] : 0)));
                $h = max(1, min(100 - $y, (float) (isset($sp['h']) ? $sp['h'] : 0)));
                $title = trim((string) (isset($sp['title']) ? $sp['title'] : ''));
                if (function_exists('mb_substr')) { $title = mb_substr($title, 0, 40, 'UTF-8'); }
                $spots[] = array(
                    'x'      => round($x, 2),
                    'y'      => round($y, 2),
                    'w'      => round($w, 2),
                    'h'      => round($h, 2),
                    'url'    => substr($url, 0, 255),
                    'title'  => $title,
                    'target' => (!empty($sp['target']) && (string) $sp['target'] !== '0') ? 1 : 0,
                );
            }
        }
        $cfg['banner_hotspots'] = $spots;

        // 处理上传
        if (isset($_FILES['banner_file']) && is_array($_FILES['banner_file'])
            && $_FILES['banner_file']['error'] === UPLOAD_ERR_OK) {

            $f = $_FILES['banner_file'];
            $maxSize = 8 * 1024 * 1024;   // 8MB
            $maxW = 3840;                 // 最大宽度
            $maxH = 1600;                 // 最大高度

            if ($f['size'] > $maxSize) {
                $msg = '图片超过 8MB，请压缩后再上传';
                $msgType = 'danger';
            } else {
                $info = @getimagesize($f['tmp_name']);
                $allow = array(
                    IMAGETYPE_JPEG => 'jpg',
                    IMAGETYPE_PNG  => 'png',
                    IMAGETYPE_GIF  => 'gif',
                    IMAGETYPE_WEBP => 'webp',
                );

                if ($info === false || !isset($allow[$info[2]])) {
                    $msg = '仅支持 JPG / PNG / GIF / WEBP 格式的图片';
                    $msgType = 'danger';
                } elseif ($info[0] > $maxW || $info[1] > $maxH) {
                    $msg = '图片分辨率过大（当前 ' . $info[0] . '×' . $info[1] . '），请控制在 ' . $maxW . '×' . $maxH . ' 以内';
                    $msgType = 'danger';
                } else {
                    if (!is_dir($absDir)) { @mkdir($absDir, 0755, true); }
                    $ext  = $allow[$info[2]];
                    $name = 'banner_' . date('YmdHis') . '_' . substr(md5(uniqid('', true)), 0, 6) . '.' . $ext;
                    $dest = $absDir . '/' . $name;

                    if (@move_uploaded_file($f['tmp_name'], $dest)) {
                        // 删除旧图
                        if (!empty($cfg['banner_image'])) {
                            $old = dirname(__DIR__) . '/' . ltrim($cfg['banner_image'], '/');
                            if (is_file($old) && $old !== $dest) { @unlink($old); }
                        }
                        $cfg['banner_image'] = $relDir . '/' . $name;
                        $cfg['banner_ar'] = round($info[0] / max(1, $info[1]), 4);
                        $msg = '横幅已上传（' . $info[0] . '×' . $info[1] . '）';
                    } else {
                        $msg = '文件保存失败，请检查 ' . $relDir . ' 目录权限';
                        $msgType = 'danger';
                    }
                }
            }
        }

        if ($msg === '' || $msgType === 'success') {
            if (banner_save_config($conf, $cfg, '横幅展示')) {
                if ($msg === '') { $msg = '设置已保存'; }
            } else {
                $msg = '保存失败';
                $msgType = 'danger';
            }
        }
    }

    // 重新读取，保证界面显示最新
    $conf_rows = $DB->query("SELECT `v` FROM `lylme_config` WHERE `k`='theme_config_" . daddslashes($conf['template']) . "'");
    if ($conf_rows && ($r = $DB->fetch($conf_rows))) {
        $conf["theme_config_" . $conf['template']] = $r['v'];
    }
}

$cfg = banner_get_config($conf);
$curImg = isset($cfg['banner_image']) ? trim($cfg['banner_image']) : '';
$curLink = isset($cfg['banner_link']) ? trim($cfg['banner_link']) : '';
$curHtml = isset($cfg['banner_html']) ? $cfg['banner_html'] : '';
$curClock = isset($cfg['banner_clock']) ? (string) $cfg['banner_clock'] : '1';
$curFit   = (isset($cfg['banner_fit']) && (string) $cfg['banner_fit'] === '1');
$curAr    = isset($cfg['banner_ar']) ? (float) $cfg['banner_ar'] : 0;
if ($curAr <= 0 && $curImg !== '') {
    $__abs = dirname(__DIR__) . '/' . ltrim($curImg, '/');
    if (is_file($__abs)) {
        $__info = @getimagesize($__abs);
        if ($__info) { $curAr = round($__info[0] / max(1, $__info[1]), 4); }
    }
}
if ($curClock !== '0') { $curClock = '1'; }
$curSpots = array();
if (isset($cfg['banner_hotspots'])) {
    $sp = $cfg['banner_hotspots'];
    if (is_string($sp)) { $sp = json_decode($sp, true); }
    if (is_array($sp)) { $curSpots = $sp; }
}
if (count($curSpots) > 6) { $curSpots = array_slice($curSpots, 0, 6); }

$title = '横幅展示';
include './head.php';
?>
<main class="lyear-layout-content">
  <div class="container-fluid">
    <?php if ($msg !== '') { ?>
      <div class="alert alert-<?php echo $msgType; ?>"><?php echo htmlspecialchars($msg); ?></div>
    <?php } ?>

    <div class="row">
      <div class="col-lg-8">
        <div class="card">
          <div class="card-header">
            <h4 class="card-title"><i class="mdi mdi-image-area"></i> 顶部横幅</h4>
          </div>
          <div class="card-body">
            <p class="text-muted" style="margin-bottom:16px">
              横幅显示在首页时间区域的左侧，任意分辨率都会自动裁切铺满（不变形）。
              建议比例 16:6 ~ 3:1，宽度 1200px 以上更清晰，单张不超过 8MB。
            </p>

            <form method="post" enctype="multipart/form-data">
              <input type="hidden" name="action" value="save">

              <div class="form-group">
                <label>上传横幅图片</label>
                <div class="d-flex align-items-center flex-wrap" style="gap:8px">
                  <input type="file" class="form-control" style="flex:1 1 260px" id="bannerFile" name="banner_file"
                    accept="image/jpeg,image/png,image/gif,image/webp" onchange="hsOnPick(this)">
                  <button type="button" class="btn btn-sm btn-default" id="hsCancelFile" style="display:none">取消选择</button>
                  <span class="badge bg-warning text-dark" id="hsPending" style="display:none">新图待保存</span>
                </div>
                <small class="form-text text-muted">支持 JPG / PNG / GIF / WEBP，最大 3840×1600；选中后下方热区预览会立刻换成新图。</small>
              </div>

              <div class="form-group">
                <label>点击跳转链接（可选）</label>
                <input type="text" class="form-control" name="banner_link" value="<?php echo htmlspecialchars($curLink); ?>" placeholder="https://">
                <small class="form-text text-muted">填写后横幅可点击跳转，留空则不可点击</small>
              </div>

              <div class="form-group">
                <label>自定义内容（可选，未上传图片时生效）</label>
                <textarea class="form-control" name="banner_html" rows="3" placeholder="可填写公告文字或一段 HTML"><?php echo htmlspecialchars($curHtml); ?></textarea>
                <small class="form-text text-muted">例如：欢迎访问我的导航站，收藏不迷路</small>
              </div>

              <div class="form-group">
                <label>首页右侧时钟</label>
                <label style="font-weight:400;display:flex;align-items:center;gap:8px;margin:2px 0 0">
                  <input type="hidden" name="banner_clock" value="0">
                  <input type="checkbox" name="banner_clock" value="1" <?php echo $curClock === '1' ? 'checked' : ''; ?>>
                  <span>显示时钟 / 日期卡片</span>
                </label>
                <small class="form-text text-muted">关闭后首页横幅会占满整行（宽度拉长、高度不变），只留横幅与搜索框。</small>
              </div>

              <div class="form-group">
                <label>横幅显示方式</label>
                <label style="font-weight:400;display:flex;align-items:center;gap:8px;margin:2px 0 0">
                  <input type="hidden" name="banner_fit" value="">
                  <input type="checkbox" name="banner_fit" value="1" <?php echo $curFit ? 'checked' : ''; ?>>
                  <span>按图片原比例显示（不裁切，推荐）</span>
                </label>
                <small class="form-text text-muted">
                  勾选后横幅高度随图片比例自动计算，图片完整显示、热区与图片 1:1 对应；
                  不勾选则按固定高度裁切铺满（原效果），可用下方「显示裁切范围」预览哪些区域会被裁掉。
                  <?php if ($curAr > 0): ?>当前图片比例约 <b><?php echo $curAr; ?> : 1</b>。<?php endif; ?>
                </small>
              </div>

              <hr>

              <div class="form-group" style="margin-bottom:8px">
                <div class="d-flex align-items-center justify-content-between flex-wrap" style="gap:8px">
                  <label class="mb-0" style="margin:0">图片热区（点击跳转，最多 <b>6</b> 个）</label>
                  <div>
                    <button type="button" class="btn btn-sm btn-info" id="hsDrawBtn">＋ 框选热区</button>
                    <button type="button" class="btn btn-sm btn-default" id="hsClearBtn">清空全部</button>
                    <label class="btn btn-sm btn-outline-secondary mb-0" style="font-weight:400;display:inline-flex;align-items:center;gap:6px">
                      <input type="checkbox" id="hsGuideBtn" style="margin:0"> 显示裁切范围
                    </label>
                  </div>
                </div>
                <small class="form-text text-muted">
                  在下方图片上按住拖动即可画出可点击区域，每个热区可挂不同链接；手机端同样生效，热区按图片等比缩放，不会错位。
                  <?php if ($curLink !== ''): ?><br><b>注意：设置了热区后，上方「整图跳转链接」自动失效（避免链接嵌套）。</b><?php endif; ?>
                </small>
              </div>

              <div class="hs-stage<?php echo $curImg !== '' ? ' has-img' : ''; ?>" id="hsStage">
                <img src="<?php echo $curImg !== '' ? htmlspecialchars($curImg) . '?t=' . time() : ''; ?>" id="hsImg" alt="横幅"
                  <?php echo $curImg === '' ? 'style="display:none"' : ''; ?>
                  data-saved="<?php echo htmlspecialchars($curImg); ?>">
                <div class="hs-guides" id="hsGuides"></div>
                <div class="hs-placeholder" id="hsPlaceholder" <?php echo $curImg !== '' ? 'style="display:none"' : ''; ?>>
                  选择上方图片文件后，这里会立刻预览；保存后即可框选热区
                </div>
                <div class="hs-layer" id="hsLayer"></div>
              </div>
              <div class="hs-list" id="hsList"></div>
              <small class="form-text text-muted" id="hsCount" style="margin-top:6px"></small>

              <input type="hidden" name="banner_hotspots" id="hsInput" value="">

              <div style="height:16px"></div>
              <button type="submit" class="btn btn-primary">保存设置</button>
            </form>
          </div>
        </div>
      </div>

      <div class="col-lg-4">
        <div class="card">
          <div class="card-header">
            <h4 class="card-title"><i class="mdi mdi-eye"></i> 当前横幅</h4>
          </div>
          <div class="card-body">
            <?php if ($curImg !== '') { ?>
              <img src="<?php echo htmlspecialchars($curImg); ?>?t=<?php echo time(); ?>" alt="当前横幅"
                   style="width:100%;height:auto;border-radius:8px;border:1px solid #eee;display:block;margin-bottom:12px">
              <form method="post" onsubmit="return confirm('确定删除当前横幅？\n图片文件会一起被删除，无法恢复。');">
                <input type="hidden" name="action" value="delete">
                <button type="submit" class="btn btn-danger btn-sm">删除横幅</button>
              </form>
            <?php } elseif (trim($curHtml) !== '') { ?>
              <div class="alert alert-info">当前使用「自定义内容」模式，未上传图片</div>
            <?php } else { ?>
              <div class="alert alert-warning">尚未设置横幅，首页将显示占位提示</div>
            <?php } ?>
          </div>
        </div>
      </div>
    </div>
  </div>
</main>

<style>
    .hs-stage {
        position: relative;
        width: 100%;
        border: 1px solid #e6eaef;
        border-radius: 8px;
        overflow: hidden;
        background: #f7f9fb;
        user-select: none;
        touch-action: none;
    }

    .hs-stage.drawing {
        cursor: crosshair;
    }

    .hs-stage img {
        display: block;
        width: 100%;
        height: auto;
    }

    .hs-layer {
        position: absolute;
        left: 0;
        top: 0;
        right: 0;
        bottom: 0;
    }

    .hs-box {
        position: absolute;
        border: 2px solid #2f8fef;
        background: rgba(47, 143, 239, .16);
        border-radius: 4px;
        cursor: pointer;
        overflow: hidden;
    }

    .hs-box b {
        display: inline-block;
        background: #2f8fef;
        color: #fff;
        font-size: 11px;
        font-weight: 600;
        line-height: 16px;
        padding: 0 5px;
        border-radius: 0 0 6px 0;
    }

    .hs-box.pick {
        box-shadow: 0 0 0 3px rgba(47, 143, 239, .35);
        background: rgba(47, 143, 239, .26);
    }

    .hs-temp {
        position: absolute;
        border: 2px dashed #2f8fef;
        background: rgba(47, 143, 239, .10);
        border-radius: 4px;
        pointer-events: none;
    }

    .hs-list {
        margin-top: 12px;
        display: flex;
        flex-direction: column;
        gap: 8px;
    }

    .hs-row {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
        background: #f8fafc;
        border: 1px solid #e6eaef;
        border-radius: 8px;
        padding: 8px 10px;
    }

    .hs-row.pick {
        border-color: #2f8fef;
        background: #f2f8ff;
    }

    .hs-row .idx {
        width: 22px;
        height: 22px;
        flex: 0 0 auto;
        border-radius: 50%;
        background: #2f8fef;
        color: #fff;
        font-size: 12px;
        line-height: 22px;
        text-align: center;
    }

    .hs-row .geo {
        display: flex;
        align-items: center;
        gap: 10px;
        flex: 1 1 100%;
        flex-wrap: wrap;
    }

    .hs-row .u {
        flex: 1 1 200px;
        min-width: 160px;
    }

    .hs-row .t {
        flex: 0 1 150px;
        min-width: 120px;
    }

    .hs-row .mini {
        font-size: 12px;
        color: #8892a0;
        display: inline-flex;
        align-items: center;
        gap: 4px;
        white-space: nowrap;
    }

    .hs-row .mini input[type=number] {
        width: 68px;
        text-align: center;
        padding: 2px 4px;
        -moz-appearance: textfield;
    }

    .hs-row .mini input[type=number]::-webkit-outer-spin-button,
    .hs-row .mini input[type=number]::-webkit-inner-spin-button {
        -webkit-appearance: none;
        margin: 0;
    }

    .hs-row .err {
        border-color: #e35d5d;
        background: #fff7f7;
    }

    .hs-placeholder {
        display: flex;
        align-items: center;
        justify-content: center;
        min-height: 180px;
        color: #8b95a5;
        font-size: 13px;
        background: repeating-linear-gradient(45deg, #f7f9fb, #f7f9fb 10px, #f1f4f8 10px, #f1f4f8 20px);
    }

    .hs-guides {
        position: absolute;
        left: 0;
        top: 0;
        right: 0;
        bottom: 0;
        pointer-events: none;
    }

    .hs-guide {
        position: absolute;
        border: 1.5px dashed #ff8f1f;
        background: rgba(255, 143, 31, .06);
    }

    .hs-guide.hs-guide-mobile {
        border-color: #2f8fef;
        background: rgba(47, 143, 239, .05);
    }

    .hs-guide::after {
        content: attr(data-label);
        position: absolute;
        left: 0;
        top: 0;
        background: #ff8f1f;
        color: #fff;
        font-size: 11px;
        line-height: 16px;
        padding: 0 5px;
        border-radius: 0 0 6px 0;
        white-space: nowrap;
    }

    .hs-guide.hs-guide-mobile::after {
        background: #2f8fef;
        left: auto;
        right: 0;
        border-radius: 0 0 0 6px;
    }
</style>

<script type="text/javascript">
    (function () {
        var MAX = 6;
        var HS = <?php echo json_encode(array_values($curSpots), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
        var stage = document.getElementById('hsStage');
        var layer = document.getElementById('hsLayer');
        var list = document.getElementById('hsList');
        var input = document.getElementById('hsInput');
        var drawBtn = document.getElementById('hsDrawBtn');
        var clearBtn = document.getElementById('hsClearBtn');
        var countEl = document.getElementById('hsCount');
        var fileInput = document.getElementById('bannerFile');
        var cancelBtn = document.getElementById('hsCancelFile');
        var pendingTag = document.getElementById('hsPending');
        var hsImg = document.getElementById('hsImg');
        var placeholder = document.getElementById('hsPlaceholder');
        var guideLayer = document.getElementById('hsGuides');
        var guideBtn = document.getElementById('hsGuideBtn');

        if (!input) { return; }
        if (!Array.isArray(HS)) { HS = []; }

        function round2(n) { return Math.round(n * 100) / 100; }

        function imgReady() { return !!(hsImg && hsImg.src && hsImg.style.display !== 'none'); }

        /** 前台可见范围参考线：桌面约 4.3:1、手机约 2.5:1 */
        function drawGuides() {
            if (!guideLayer) { return; }
            guideLayer.innerHTML = '';
            if (!guideBtn || !guideBtn.checked || !imgReady()) { return; }
            var iw = hsImg.naturalWidth, ih = hsImg.naturalHeight;
            if (!iw || !ih) { return; }
            [{ r: 4.3, label: '桌面可见' }, { r: 2.5, label: '手机可见' }].forEach(function (g, idx) {
                var w = iw, h = iw / g.r;
                if (h > ih) { h = ih; w = ih * g.r; }
                var d = document.createElement('div');
                d.className = 'hs-guide' + (idx === 1 ? ' hs-guide-mobile' : '');
                d.style.left = ((100 - (w / iw) * 100) / 2) + '%';
                d.style.top = ((100 - (h / ih) * 100) / 2) + '%';
                d.style.width = (w / iw) * 100 + '%';
                d.style.height = (h / ih) * 100 + '%';
                d.setAttribute('data-label', g.label);
                guideLayer.appendChild(d);
            });
        }

        function setPending(on) {
            if (pendingTag) { pendingTag.style.display = on ? '' : 'none'; }
            if (cancelBtn) { cancelBtn.style.display = on ? '' : 'none'; }
        }

        /** 选择文件后立刻预览（不提交）；换图会清空已有热区，避免坐标错位 */
        window.hsOnPick = function (inp) {
            if (!inp || !inp.files || !inp.files[0]) { return; }
            var f = inp.files[0];
            if (!/^image\//.test(f.type)) {
                alert('请选择图片文件');
                inp.value = '';
                return;
            }
            if (HS.length && !confirm('换图后原有热区坐标会对不上，是否清空已画的 ' + HS.length + ' 个热区？')) {
                inp.value = '';
                return;
            }
            if (HS.length) { HS = []; renderAll(); }
            var fr = new FileReader();
            fr.onload = function (e) {
                hsImg.src = e.target.result;
                hsImg.style.display = '';
                if (placeholder) { placeholder.style.display = 'none'; }
                stage.classList.add('has-img');
                setPending(true);
                setTimeout(drawGuides, 60);
            };
            fr.readAsDataURL(f);
        };

        if (cancelBtn) {
            cancelBtn.addEventListener('click', function () {
                if (fileInput) { fileInput.value = ''; }
                var saved = hsImg ? (hsImg.getAttribute('data-saved') || '') : '';
                if (hsImg) {
                    if (saved) {
                        hsImg.src = saved + (saved.indexOf('?') > -1 ? '' : '?t=' + Date.now());
                        hsImg.style.display = '';
                        if (placeholder) { placeholder.style.display = 'none'; }
                        stage.classList.add('has-img');
                    } else {
                        hsImg.removeAttribute('src');
                        hsImg.style.display = 'none';
                        if (placeholder) { placeholder.style.display = ''; }
                        stage.classList.remove('has-img');
                    }
                }
                setPending(false);
                drawGuides();
            });
        }

        if (guideBtn) {
            guideBtn.addEventListener('change', drawGuides);
        }
        if (hsImg) {
            hsImg.addEventListener('load', drawGuides);
        }

        function sync() {
            input.value = JSON.stringify(HS);
            if (countEl) {
                countEl.textContent = HS.length
                    ? '已设置 ' + HS.length + ' / ' + MAX + ' 个热区（坐标按图片百分比存储，换屏幕不会错位）'
                    : '还没有热区';
                countEl.style.color = HS.length >= MAX ? '#e35d5d' : '';
            }
            if (drawBtn) {
                drawBtn.disabled = HS.length >= MAX;
                if (HS.length >= MAX && stage && stage.classList.contains('drawing')) {
                    stage.classList.remove('drawing');
                    drawBtn.textContent = '＋ 框选热区';
                }
            }
        }

        function boxStyle(el, s) {
            el.style.left = s.x + '%';
            el.style.top = s.y + '%';
            el.style.width = s.w + '%';
            el.style.height = s.h + '%';
        }

        function drawBoxes() {
            if (!layer) { return; }
            layer.innerHTML = '';
            HS.forEach(function (s, i) {
                var d = document.createElement('div');
                d.className = 'hs-box';
                d.setAttribute('data-i', i);
                boxStyle(d, s);
                d.innerHTML = '<b>' + (i + 1) + '</b>';
                d.addEventListener('click', function (e) {
                    e.stopPropagation();
                    pick(i, true);
                });
                layer.appendChild(d);
            });
        }

        function pick(i, scroll) {
            Array.prototype.forEach.call(document.querySelectorAll('.hs-box'), function (b) {
                b.classList.toggle('pick', b.getAttribute('data-i') === String(i));
            });
            Array.prototype.forEach.call(document.querySelectorAll('.hs-row'), function (r) {
                r.classList.toggle('pick', r.getAttribute('data-i') === String(i));
            });
            var row = document.querySelector('.hs-row[data-i="' + i + '"]');
            if (row && scroll) { row.scrollIntoView({ block: 'nearest' }); }
        }

        function renderList() {
            if (!list) { return; }
            list.innerHTML = '';
            HS.forEach(function (s, i) {
                var row = document.createElement('div');
                row.className = 'hs-row';
                row.setAttribute('data-i', i);
                row.innerHTML =
                    '<span class="idx">' + (i + 1) + '</span>' +
                    '<input class="form-control input-sm u" type="text" placeholder="https:// 点击后跳转的地址" value="">' +
                    '<input class="form-control input-sm t" type="text" maxlength="40" placeholder="提示文字(可选)" value="">' +
                    '<span class="geo">' +
                    '<span class="mini">X<input class="form-control input-sm" type="number" step="0.1" min="0" max="99" data-k="x"></span>' +
                    '<span class="mini">Y<input class="form-control input-sm" type="number" step="0.1" min="0" max="99" data-k="y"></span>' +
                    '<span class="mini">W<input class="form-control input-sm" type="number" step="0.1" min="1" max="100" data-k="w"></span>' +
                    '<span class="mini">H<input class="form-control input-sm" type="number" step="0.1" min="1" max="100" data-k="h"></span>' +
                    '<span class="mini"><label style="margin:0;font-weight:400"><input type="checkbox" data-k="target"> 新窗口</label></span>' +
                    '<button type="button" class="btn btn-sm btn-danger" data-act="del">删除</button>' +
                    '</span>';

                var u = row.querySelector('.u');
                var t = row.querySelector('.t');
                var tg = row.querySelector('[data-k="target"]');
                u.value = s.url || '';
                t.value = s.title || '';
                tg.checked = String(s.target) === '1';

                u.addEventListener('input', function () { HS[i].url = u.value; sync(); row.classList.remove('err'); });
                t.addEventListener('input', function () { HS[i].title = t.value; sync(); });
                tg.addEventListener('change', function () { HS[i].target = tg.checked ? 1 : 0; sync(); });

                Array.prototype.forEach.call(row.querySelectorAll('input[type=number][data-k]'), function (inp) {
                    inp.value = s[inp.getAttribute('data-k')];
                    inp.addEventListener('input', function () {
                        var k = inp.getAttribute('data-k');
                        var v = parseFloat(inp.value);
                        if (isNaN(v)) { return; }
                        HS[i][k] = round2(Math.max(0, Math.min(100, v)));
                        var box = document.querySelector('.hs-box[data-i="' + i + '"]');
                        if (box) { boxStyle(box, HS[i]); }
                        sync();
                    });
                });

                row.querySelector('[data-act="del"]').addEventListener('click', function () {
                    HS.splice(i, 1);
                    renderAll();
                });
                row.addEventListener('click', function (e) {
                    if (e.target.tagName === 'INPUT' || e.target.tagName === 'BUTTON' || e.target.tagName === 'LABEL') { return; }
                    pick(i, false);
                });

                list.appendChild(row);
            });
        }

        function renderAll() {
            drawBoxes();
            renderList();
            sync();
        }

        /* ---- 拖拽框选 ---- */
        var drag = null;
        var temp = null;

        function pct(evt) {
            var r = stage.getBoundingClientRect();
            var x = ((evt.clientX - r.left) / r.width) * 100;
            var y = ((evt.clientY - r.top) / r.height) * 100;
            return { x: Math.max(0, Math.min(100, x)), y: Math.max(0, Math.min(100, y)) };
        }

        if (stage) {
            stage.addEventListener('pointerdown', function (e) {
                if (!stage.classList.contains('drawing')) { return; }
                if (!imgReady()) { return; }
                if (HS.length >= MAX) { return; }
                e.preventDefault();
                var p = pct(e);
                drag = { x0: p.x, y0: p.y };
                temp = document.createElement('div');
                temp.className = 'hs-temp';
                layer.appendChild(temp);
                try { stage.setPointerCapture(e.pointerId); } catch (err) { }
            });

            stage.addEventListener('pointermove', function (e) {
                if (!drag) { return; }
                var p = pct(e);
                var s = {
                    x: Math.min(drag.x0, p.x),
                    y: Math.min(drag.y0, p.y),
                    w: Math.abs(p.x - drag.x0),
                    h: Math.abs(p.y - drag.y0)
                };
                boxStyle(temp, s);
            });

            stage.addEventListener('pointerup', function (e) {
                if (!drag) { return; }
                var p = pct(e);
                var s = {
                    x: Math.min(drag.x0, p.x),
                    y: Math.min(drag.y0, p.y),
                    w: Math.abs(p.x - drag.x0),
                    h: Math.abs(p.y - drag.y0)
                };
                drag = null;
                if (temp && temp.parentNode) { temp.parentNode.removeChild(temp); }
                temp = null;
                if (s.w < 2 || s.h < 2) { return; }
                HS.push({
                    x: round2(s.x), y: round2(s.y), w: round2(s.w), h: round2(s.h),
                    url: '', title: '', target: 1
                });
                renderAll();
                var last = HS.length - 1;
                pick(last, false);
                var u = document.querySelector('.hs-row[data-i="' + last + '"] .u');
                if (u) { u.focus(); }
            });
        }

        if (drawBtn) {
            drawBtn.addEventListener('click', function () {
                if (!imgReady()) { alert('先上传横幅图片（保存后）再框选热区'); return; }
                if (HS.length >= MAX) { alert('最多只能设置 ' + MAX + ' 个热区，请先删除一个'); return; }
                var on = stage.classList.toggle('drawing');
                drawBtn.textContent = on ? '× 退出框选' : '＋ 框选热区';
            });
        }

        if (clearBtn) {
            clearBtn.addEventListener('click', function () {
                if (!HS.length) { return; }
                if (!confirm('清空全部 ' + HS.length + ' 个热区？')) { return; }
                HS = [];
                renderAll();
            });
        }

        /* 提交前校验：每个热区都要有链接 */
        var form = input.closest('form');
        if (form) {
            form.addEventListener('submit', function (e) {
                var bad = -1;
                HS.forEach(function (s, i) {
                    if (!String(s.url || '').trim() && bad < 0) { bad = i; }
                });
                if (bad >= 0) {
                    e.preventDefault();
                    var row = document.querySelector('.hs-row[data-i="' + bad + '"]');
                    if (row) {
                        row.classList.add('err');
                        row.scrollIntoView({ block: 'center' });
                    }
                    alert('第 ' + (bad + 1) + ' 个热区还没填跳转链接');
                    return;
                }
                sync();
            });
        }

        // 初始化：把已有数据写进隐藏域，方便未改动时直接保存
        renderAll();
    })();
</script>

<?php include './footer.php'; ?>
