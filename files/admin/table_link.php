<?php
/*
 * [二次开发] 本文件在原版 LyLme Spage 基础上修改/新增，改动说明见 docs/修改清单.md
 * 原项目：https://github.com/LyLme/lylme_spage （Apache License 2.0）
 */
include_once("../include/common.php");
if (!isset($islogin) || $islogin !== 1) {
  exit("<script>window.location.href='./login.php';</script>");
}
$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
// 二次开发：搜索链接（跨分组，按名称 / 网址 / 描述匹配）
$kw = isset($_GET['kw']) ? trim((string)$_GET['kw']) : '';
$kw = trim(preg_replace('/\s+/u', ' ', $kw));
if (function_exists('mb_substr') && mb_strlen($kw, 'UTF-8') > 60) $kw = mb_substr($kw, 0, 60, 'UTF-8');
$is_search = ($kw !== '');
$grouplists = array();
$group_lists = array();
$grows = $DB->query("SELECT * FROM `lylme_groups` ORDER BY `group_order` ASC, `group_id` ASC");
$all_group_rows = array();
while ($g = $DB->fetch($grows)) {
  $all_group_rows[intval($g['group_id'])] = $g;
}
// 二次开发：分组 tab 按「一级 → 其下二级」排序，与分组管理列表保持一致
$ordered_groups = array();
foreach ($all_group_rows as $g) {
  if (intval($g['parent_id']) === 0) {
    $ordered_groups[] = $g;
    foreach ($all_group_rows as $c) {
      if (intval($c['parent_id']) === intval($g['group_id'])) $ordered_groups[] = $c;
    }
  }
}
foreach ($all_group_rows as $g) {
  if (intval($g['parent_id']) !== 0 && !isset($all_group_rows[intval($g['parent_id'])])) $ordered_groups[] = $g;
}
$group_is_top = array();
foreach ($ordered_groups as $g) {
  $grouplists[] = $g;
  $group_lists[$g['group_id']] = $g['group_name'];
  $group_is_top[$g['group_id']] = (intval($g['parent_id']) === 0);
}
$gpwd = '';
foreach ($grouplists as $_g) {
  if ($_g['group_id'] == $page) {
    $gpwd = $_g['group_pwd'];
    break;
  }
}
// 二次开发：点一级分类时，把它下面所有二级分类的链接一起列出来
$page_children = array();
foreach ($grouplists as $_g) {
  if (intval($_g['parent_id']) === $page) $page_children[] = intval($_g['group_id']);
}
$is_agg = (!$is_search && !empty($group_is_top[$page]) && count($page_children) > 0);

if ($is_search) {
  // 先转义引号防注入，再把 LIKE 通配符（% _）转成字面量，避免搜 "%" 命中全部
  $kw_like = '%' . str_replace(array('%', '_'), array('\\%', '\\_'), daddslashes($kw)) . '%';
  $kw_where = "(`name` LIKE '$kw_like' OR `url` LIKE '$kw_like' OR `link_desc` LIKE '$kw_like' OR `link_keywords` LIKE '$kw_like')";
  $list_where = $kw_where;
  $list_order = "`group_id` ASC, `link_order` ASC";
} elseif ($is_agg) {
  $agg_ids = array_merge(array($page), $page_children);
  $list_where = "`group_id` IN (" . implode(',', $agg_ids) . ")";
  $list_order = "FIELD(`group_id`, " . implode(',', $agg_ids) . "), `link_order` ASC";
} else {
  $list_where = "`group_id` = " . $page;
  $list_order = "`link_order` ASC";
}
$list_sql = "SELECT * FROM `lylme_links` WHERE " . $list_where . " ORDER BY " . $list_order;
$rs = $DB->query($list_sql);
$grouprows = $DB->num_rows($rs);
$linksrows = $DB->num_rows($DB->query("SELECT * FROM `lylme_links`"));
?>
<div class="alert alert-info alert-stat" id="linkStatBar">
  <div><i class="mdi mdi-information-outline mdi-alert-icon"></i><span style="display:inline;min-width:0"><?php
    // 后台 .alert-stat > div 是 flex 容器，文字必须包在同一个元素里，否则手机上会一个字一行
    if ($is_search) {
      echo '系统收录：<b>' . $linksrows . '</b> 个链接 / 搜索「<b>' . htmlspecialchars($kw, ENT_QUOTES) . '</b>」命中：<b>' . $grouprows . '</b> 个链接';
    } elseif ($is_agg) {
      echo '系统收录：<b>' . $linksrows . '</b> 个链接 / 当前分类（含 <b>' . count($page_children) . '</b> 个子分类）：<b>' . $grouprows . '</b> 个链接';
    } else {
      echo '系统收录：<b>' . $linksrows . '</b> 个链接 / 当前分组：<b>' . $grouprows . '</b> 个链接';
    }
  ?></span></div>
  <i class="mdi mdi-help-circle tips"></i>
</div>

<!-- 链接搜索：名称 / 网址 / 描述，跨全部分组 -->
<div class="mb-3">
  <div class="input-group" style="max-width:520px">
    <span class="input-group-addon" style="background:#fff"><i class="mdi mdi-magnify"></i></span>
    <input type="text" class="form-control" id="linkSearchInput" value="<?php echo htmlspecialchars($kw, ENT_QUOTES); ?>"
      placeholder="搜索链接：名称 / 网址 / 描述，回车即搜" autocomplete="off"
      onkeydown="if(event.keyCode===13){event.preventDefault();do_link_search();}">
    <span class="input-group-btn">
      <button class="btn btn-primary" type="button" onclick="do_link_search()">搜索</button>
      <?php if ($is_search): ?>
        <button class="btn btn-default" type="button" onclick="clear_link_search()">清空</button>
      <?php endif; ?>
    </span>
  </div>
  <?php if ($is_search): ?>
    <small class="text-muted d-block mt-1">搜索结果跨全部分组，可勾选后直接批量启用 / 禁用 / 移动 / 删除；<a href="javascript:clear_link_search()">返回分类浏览</a></small>
  <?php endif; ?>
</div>

<div class="toolbar-btn-action mb-2 d-flex flex-row flex-wrap justify-content-around d-md-block">
  <button class="my-1 btn btn-label btn-info" id="save_order" style="display:none" onclick="save_order()">
    <label><i class="mdi mdi-checkbox-marked-circle-outline"></i></label> 保存排序</button>
  <button type="button" class="my-1 btn btn-label btn-primary" onclick="add_link()">
    <label><i class="mdi mdi-plus" aria-hidden="true"></i></label>新增</button>
  <?php
  // 新增时的默认归属：一级分类→落到它的第一个子分类（挂在分类本身的话前台只有「全部」可见，容易被忽略）
  $add_group_id   = $is_agg ? $page_children[0] : $page;
  $add_group_name = isset($group_lists[$add_group_id]) ? $group_lists[$add_group_id] : '';
  ?>
  <input type="hidden" id="curLinkGroup" value="<?php echo $page; ?>"
    data-name="<?php echo htmlspecialchars(isset($group_lists[$page]) ? $group_lists[$page] : '', ENT_QUOTES); ?>"
    data-add-group="<?php echo $add_group_id; ?>"
    data-add-name="<?php echo htmlspecialchars($add_group_name, ENT_QUOTES); ?>">
  <button type="button" class="my-1 btn btn-label btn-success" onclick="on_link()">
    <label><i class="mdi mdi-check" aria-hidden="true"></i></label>启用</button>
  <button type="button" class="my-1 btn btn-label btn-warning" onclick="off_link()">
    <label><i class="mdi mdi-block-helper" aria-hidden="true"></i></label>禁用</button>
  <button type="button" class="my-1 btn btn-label btn-danger" onclick="del_link()">
    <label><i class="mdi mdi-window-close" aria-hidden="true"></i></label>删除</button>
  <button type="button" class="my-1 btn btn-label btn-cyan" onclick="edit_group(mv_group)">
    <label><i class="mdi mdi-account-edit" aria-hidden="true"></i></label>移动</button>
  <?php if (empty($gpwd)): ?>
    <button type="button" class="my-1 btn btn-label btn-pink" onclick="pwd_link(pwd_list)">
      <label><i class="mdi mdi-key-variant" aria-hidden="true"></i></label>加密</button>
  <?php else: ?>
    <button type="button" class="my-1 btn btn-label btn-pink" onclick="pwd_links()">
      <label><i class="mdi mdi-key-variant" aria-hidden="true"></i></label>分组已加密</button>
  <?php endif; ?>
  <a href="./batch_add.php" target="_blank" class="my-1 btn btn-label btn-purple">
    <label><i class="mdi mdi-import" aria-hidden="true"></i></label>批量导入</a>
  <button type="button" class="my-1 btn btn-label btn-dark" onclick="check_group_links()">
    <label><i class="mdi mdi-radar" aria-hidden="true"></i></label>失效检测</button>
</div>
<nav class="mb-3"<?php echo $is_search ? ' style="display:none"' : ''; ?>>
  <ul class="pagination">
    <?php foreach ($group_lists as $group_id => $group_name): ?>
      <li class="my-1 page-item<?php if ($page == $group_id) echo ' active'; ?>"><button class="page-link"<?php echo (empty($group_is_top[$group_id]) || $page == $group_id) ? '' : ' style="font-weight:700;background:#eef7ee;color:#0b7d45"'; ?> onclick="listTable('page=<?php echo $group_id; ?>')"><?php echo $group_name; ?></button></li>
    <?php endforeach; ?>
    <li class="my-1 page-item"> <button id="refreshBtn" class="page-link font-weight-bold text-success" type="button" title="刷新">
        <i class="mdi mdi-refresh"></i>刷新
      </button></li>
  </ul>
</nav>
<!-- 手机端：表格改为卡片式，名称 / 网址 / 分组 / 启用 / 操作 全部可见，不再横向滚动 -->
<style>
  .vpn-tag {
    display: inline-block;
    margin-left: 6px;
    padding: 0 6px;
    border-radius: 8px;
    background: #fff3e0;
    color: #c76a00;
    font-size: 11px;
    line-height: 17px;
    vertical-align: 2px;
    font-weight: 600;
  }
  @media only screen and (max-width: 768px) {
    #linkStatBar {
      padding: 10px 12px;
      font-size: 13px;
      line-height: 1.55;
    }
    #linkStatBar .tips {
      display: none;
    }
    #linkStatBar > div {
      align-items: flex-start;
    }
    #classlisttbody {
      display: block;
      border: 0;
      background: #fff;
      margin-bottom: 0;
    }
    #classlisttbody thead {
      display: none;
    }
    #classlisttbody tbody,
    #classlisttbody tr,
    #classlisttbody td {
      display: block;
      width: 100%;
    }
    #classlisttbody tr {
      position: relative;
      padding: 12px 12px 10px 44px;
      border: 0;
      border-bottom: 6px solid #f4f6f8;
      background: #fff;
    }
    #classlisttbody tr:last-child {
      border-bottom: 0;
    }
    #classlisttbody td {
      border: 0 !important;
      background: transparent !important;
      /* 主题的斑马纹是用 inset 阴影画的，会盖出灰块，手机端卡片布局里去掉 */
      box-shadow: none !important;
      padding: 0;
      margin: 0 0 3px;
      font-size: 13px;
    }
    #classlisttbody td.cell-check {
      position: absolute;
      left: 14px;
      top: 14px;
      width: auto;
      margin: 0;
    }
    #classlisttbody td.cell-name {
      font-size: 15px;
      font-weight: 600;
      line-height: 1.4;
      color: #2b3440;
    }
    #classlisttbody td.cell-url {
      font-size: 12px;
      color: #7f8b99;
      word-break: break-all;
    }
    #classlisttbody td.cell-group,
    #classlisttbody td.cell-status {
      display: inline-block;
      width: auto;
      margin: 2px 8px 2px 0;
    }
    #classlisttbody td.cell-group {
      font-size: 12px;
      color: #0b7d45;
      /* 上面的 td 规则用了 background:transparent !important，这里要同权重覆盖回来 */
      background: #eef7ee !important;
      border-radius: 10px;
      padding: 1px 9px;
    }
    #classlisttbody td.cell-status {
      font-size: 12px;
    }
    #classlisttbody td.cell-sort {
      margin: 4px 0;
    }
    #classlisttbody td.cell-sort .btn {
      padding: 3px 9px;
    }
    #classlisttbody td.cell-ops {
      margin-top: 6px;
    }
    #classlisttbody td.cell-ops .btn {
      padding: 4px 12px;
      font-size: 12px;
    }
  }
</style>
<div class="table-responsive">
  <table class="table table-striped" id="classlisttbody">
    <thead>
      <tr style="cursor: pointer">
        <th><input type="checkbox" class="checkbox-parent" id="check_all" onclick="check_all()"></th>
        <?php if (!$is_search && !$is_agg): ?><th>排序</th><?php endif; ?>
        <th>名称</th>
        <th>链接</th>
        <th>分组</th>
        <th>启用</th>
        <th>操作</th>
      </tr>
    </thead>
    <tbody id="link"<?php echo $is_search ? ' data-search="1"' : ($is_agg ? ' data-nosort="1"' : ''); ?>>
      <?php
      // 搜索 / 一级分类聚合时行来自不同分组，不参与拖拽排序（排序号只对单个分组有意义）
      $rs = $DB->query($list_sql);
      $row_count = 0;
      while ($res = $DB->fetch($rs)) {
        $row_count++;
        $gname = isset($group_lists[$res['group_id']]) ? $group_lists[$res['group_id']] : '';
      ?>
        <tr>
          <td class="cell-check"><input type="checkbox" name="link-check" value="<?php echo $res['id']; ?>"></td>
   <?php if (!$is_search && !$is_agg): ?>
   <td class="cell-sort">
  <div class="btn-group btn-group-xs">
    <a class="btn btn-primary sort-goup" data-bs-toggle="tooltip" title="移到顶部">
      <i class="mdi mdi-arrow-collapse-up"></i>
    </a>
    <a class="btn btn-primary sort-up" data-bs-toggle="tooltip" title="上移">
      <i class="mdi mdi-arrow-up"></i>
    </a>
    <a class="btn btn-success sort-down" data-bs-toggle="tooltip" title="下移">
      <i class="mdi mdi-arrow-down"></i>
    </a>
    <a class="btn btn-success sort-godown" data-bs-toggle="tooltip" title="移到底部">
      <i class="mdi mdi-arrow-collapse-down"></i>
    </a>
  </div>
</td>
<?php endif; ?>
          <td class="lylme cell-name"><?php echo $res['name']; ?><?php if (intval($res['need_vpn']) === 1): ?><span class="vpn-tag" title="需要 VPN / 代理才能访问">VPN</span><?php endif; ?></td>
          <td class="link-url cell-url" data-url="<?php echo htmlspecialchars($res['url'], ENT_QUOTES); ?>">
            <?php if (!empty($res['link_pwd']) || !empty($gpwd)): ?><span style="color:#f96197"><?php echo $res['url']; ?></span><?php else: ?><?php echo $res['url']; ?><?php endif; ?>
          </td>
          <td class="cell-group"><?php echo $gname; ?></td>
          <td class="cell-status">
            <?php if ($res['link_status'] == "0"): ?><span style="color:red; cursor: pointer;" onclick="on_link('<?php echo $res['id']; ?>')">禁用</span><?php else: ?><span onclick="off_link('<?php echo $res['id']; ?>')" style="color:green; cursor: pointer;">启用</span><?php endif; ?>
          </td>
          <td class="cell-ops">
             <!-- <a href="./link.php?set=edit&id=<?php echo $res['id']; ?>&page=<?php echo $page ?>" class="btn btn-xs btn-info my-1">编辑</a> -->
            <button onclick="edit_link('<?php echo $res['id']; ?>')" class="btn btn-xs btn-info my-1">编辑</a> 
           
           <button class="btn btn-xs btn-danger" onclick="del_link('<?php echo $res['id']; ?>')">删除</button></td>
        </tr>
      <?php
      }
      if ($row_count === 0) {
      ?>
        <tr>
          <td colspan="<?php echo ($is_search || $is_agg) ? 6 : 7; ?>" class="text-center text-muted" style="padding:28px 0">
            <?php
            if ($is_search) {
              echo '没有匹配「' . htmlspecialchars($kw, ENT_QUOTES) . '」的链接，换个关键词试试';
            } elseif ($is_agg) {
              echo '该分类下还没有链接，点上方「新增」添加';
            } else {
              echo '当前分组还没有链接，点上方「新增」添加';
            }
            ?>
          </td>
        </tr>
      <?php
      }
      ?>
    </tbody>
  </table>
</div>