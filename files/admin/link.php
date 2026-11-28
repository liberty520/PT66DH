<?php
/*
 * [二次开发] 本文件在原版 LyLme Spage 基础上修改/新增，改动说明见 docs/修改清单.md
 * 原项目：https://github.com/LyLme/lylme_spage （Apache License 2.0）
 */
$set = isset($_GET['set']) ? $_GET['set'] : null;
$page = isset($_GET['page']) ? intval($_GET['page']) : 1;

// 新增链接已改为 iframe 弹窗（ajax_link.php?submit=add_form），旧的整页地址直接回到列表
if ($set === 'add') {
    header('Location: ./link.php' . ($page > 1 ? '?page=' . $page : ''));
    exit;
}

$title = '链接管理';
include './head.php';

// 预取分组、加密组数据（新增/编辑/列表共用，避免结果集被消费后二次读取为空）
$grouplists = array();
$pwd_lists  = array();
$gq = $DB->query("SELECT * FROM `lylme_groups`");
while ($g = $DB->fetch($gq)) $grouplists[] = $g;
$pq = $DB->query("SELECT * FROM `lylme_pwd`");
while ($p = $DB->fetch($pq)) $pwd_lists[] = $p;
?>
<main class="lyear-layout-content">
  <div class="container-fluid">
    <div class="row">
      <div class="col-lg-12">
        <div class="card">
          <div class="card-body">

            <?php if ($set == 'edit'): ?>
              <?php
              $id = intval($_GET['id']);
              $row2 = $DB->query("select * from lylme_links where id='$id' limit 1");
              $row = $DB->fetch($row2);
              if (!$row) exit('该条记录不存在！');
              preg_match_all('/<font color=[\"|\']+(.*?)[\"|\']>/i', $row['name'], $color);
              $link_color = isset($color[1][0]) ? $color[1][0] : '';
              ?>
              <h4>修改链接信息  <a  class="btn"  href="./link.php?page=<?php echo $page ?>"><i class="mdi mdi-chevron-left"></i>返回</a></h4>

              <form id="editLinkForm" action="./ajax_link.php?submit=edit_link&id=<?php echo $id; ?>" method="POST">
                <div class="form-group">
                  <label for="edit_url">*URL链接地址:</label>
                  <div class="input-group">
                    <input type="text" class="form-control" id="edit_url" name="url" placeholder="链接" value="<?php echo htmlspecialchars($row['url']); ?>" required>
                    <span class="input-group-btn">
                      <button class="btn btn-default" onclick="geturl()" type="button">获取</button>
                    </span>
                  </div>
                </div>

                <div class="form-group">
                  <label for="urlname">*网站名称:</label>
                  <input type="text" class="form-control" id="urlname" name="name" value="<?php echo htmlspecialchars(strip_tags($row['name'])); ?>" required>
                </div>

                <div class="form-group">
                  <label for="edit_color">链接颜色(留空默认):</label>
                  <input type="text" class="coloris form-control" id="edit_color" onchange="select_color()" name="color" value="<?php echo htmlspecialchars($link_color); ?>" placeholder="点击选择颜色">
                </div>

                <div class="form-group">
                  <label for="edit_icon">链接图标:</label>
                  <div class="input-group">
                    <textarea class="form-control" id="edit_icon" name="icon" placeholder="网站图标"><?php echo htmlspecialchars($row['icon']); ?></textarea>
                    <span class="input-group-btn">
                      <input type="file" id="edit_file" onchange="uploadimg(this)" accept="image/png, image/jpeg,image/gif,image/x-icon" style="display: none">
                      <button class="btn btn-default" id="edit_uploadImage" onclick="$('#edit_file').click();" type="button">选择</button>
                    </span>
                  </div>
                  <small class="help-block"><b>可选方案：</b><br>
                    1. 填写图标的<code>URL</code>地址，如<code>/img/logo.png</code>或<code>http://www.xxx.com/img/logo.png</code><br>
                    2. 粘贴图标的<code>SVG</code>代码，<a href="./help.php?doc=icon" target="_blank">查看教程</a><br>
                    3. 留空使用默认图标<br>
                    4. 从本地上传</small>
                </div>

                <div class="form-group">
                  <label for="edit_group">*分组:</label>
                  <select class="form-control" id="edit_group" name="group_id">
                    <?php foreach ($grouplists as $grouplist): ?>
                      <option value="<?php echo $grouplist['group_id']; ?>" <?php echo $grouplist['group_id'] == $row['group_id'] ? ' selected' : ''; ?>><?php echo $grouplist['group_id']; ?> - <?php echo $grouplist['group_name']; ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>

                <div class="form-group">
                  <label for="edit_vpn">VPN 标识:</label>
                  <label style="font-weight:400;display:flex;align-items:center;gap:8px;margin:2px 0 0">
                    <input type="hidden" name="need_vpn" value="0">
                    <input type="checkbox" id="edit_vpn" name="need_vpn" value="1" <?php echo (int) $row['need_vpn'] === 1 ? 'checked' : ''; ?>>
                    <span>需要 VPN / 代理才能访问（前台显示 VPN 图标）</span>
                  </label>
                  <small class="help-block">取消勾选后保存会重新自动检测；也可以在「代理检测」里批量检测。</small>
                </div>

                <div class="form-group">
                  <label for="edit_pwd">链接加密:</label>
                  <select class="form-control" id="edit_pwd" name="link_pwd" required>
                    <?php foreach ($pwd_lists as $pwd_list): ?>
                      <option value="<?php echo $pwd_list['pwd_id']; ?>" <?php echo $row['link_pwd'] == $pwd_list['pwd_id'] ? ' selected' : ''; ?>><?php echo $pwd_list['pwd_id']; ?> - <?php echo $pwd_list['pwd_name']; ?> | 密码[<?php echo $pwd_list['pwd_key']; ?>]</option>
                    <?php endforeach; ?>
                    <option value="0" <?php echo empty($row['link_pwd']) ? ' selected' : ''; ?>>0 - 不加密</option>
                  </select>
                  <small class="help-block"><code>注意：对链接所在的分组加密后，单独设置的链接加密将会失效</code><br>
                    加密后只能通过输入密码访问，使用该功能先配置加密组
                    <a href="./pwd.php" target="_blank">管理加密组</a></small>
                </div>

                <div class="form-group">
                  <label for="edit_desc">链接描述:</label>
                  <textarea rows="2" class="form-control" id="edit_desc" name="link_desc" maxlength="255" placeholder="仅部分主题支持，可不填"><?php echo link_desc_text($row['link_desc']); ?></textarea>
                  <small class="help-block">链接描述仅部分主题支持显示和详情页SEO，访问详情页时若为空将自动采集写入，采集失败写入"无"</small>
                </div>

                <div class="form-group">
                  <label for="edit_keywords">链接关键词:</label>
                  <input type="text" class="form-control" id="edit_keywords" name="link_keywords"  maxlength="512" placeholder="多个关键词用逗号分隔" value="<?php echo htmlspecialchars($row['link_keywords']); ?>">
                  <small class="help-block">关键词用于详情页 SEO，为空时访问详情页将自动采集写入</small>
                </div>

                <div class="form-group">
                  <input type="submit" class="btn btn-primary d-block w-100" value="修改">
                </div>
              </form>
              <a href="./link.php?page=<?php echo $page ?>">
                <i class="mdi mdi-chevron-left"></i>返回</a>

            <?php else: ?>
              <div id="listTable"></div>
            <?php endif; ?>

          </div>
        </div>
      </div>
    </div>
  </div>
</main>

<?php include './footer.php'; ?>

<script type="text/javascript" src="/assets/admin/js/jquery.dragsort-0.5.2.min.js"></script>
<script src="/assets/admin/js/layer.min.js" type="application/javascript"></script>
<link rel="stylesheet" type="text/css" href="/assets/admin/css/coloris.min.css" />
<script type="text/javascript" src="/assets/admin/js/coloris.min.js"></script>
<script type="text/javascript">
  Coloris({
    el: '.coloris',
    swatches: ['#000000', '#555555', '#666666', '#264653', '#2a9d8f', '#f4a261', '#e76f51', '#ff0000', '#d62828', '#023e8a', '#0077b6', '#0096c7']
  });
</script>
<style>
  .clr-alpha {
    display: none !important;
  }
</style>
<script type="text/javascript">
  function select_color() {
    var fontcolor = $('input[name="color"]').val();
    $('#urlname').css("color", fontcolor);
  }
  select_color();
</script>
<script type="text/javascript" src="/assets/admin/js/link.js?v=20261205"></script>
<script type="text/javascript">
  // 编辑表单 AJAX 提交（阻止默认跳转，弹窗显示服务端返回）
  function bindFormAjax(formId) {
    var form = document.getElementById(formId);
    if (!form) return;

    form.addEventListener('submit', function(event) {
      event.preventDefault();
      var xhr = new XMLHttpRequest();
      xhr.open('POST', form.action, true);
      xhr.onreadystatechange = function() {
        if (xhr.readyState === 4 && xhr.status === 200) {
          try {
            var resp = JSON.parse(xhr.responseText);
            // 成功
            if (resp.code == 200) {
              lightyear.notify(resp.msg, 'success', 1000);
              setTimeout(function() {
                location.reload();
              }, 1000);
              return;
            }
            // 链接已存在，询问是否更新
            if (resp.code == 201 && resp.data && resp.data.id) {
              var existId = resp.data.id;
              $.alert({
                title: '提示',
                content: '该链接已存在，是否覆盖更新？',
                buttons: {
                  confirm: {
                    text: '更新',
                    btnClass: 'btn-warning',
                    action: function() {
                      lightyear.loading('show');
                      $.ajax({
                        url: './ajax_link.php?submit=edit_link&id=' + existId,
                        method: 'POST',
                        data: new FormData(form),
                        processData: false,
                        contentType: false,
                        dataType: 'json',
                        success: function(data) {
                          lightyear.loading('hide');
                          if (data.code == 200) {
                            lightyear.notify(data.msg, 'success', 1000);
                            setTimeout(function() {
                              location.reload();
                            }, 1000);
                          } else {
                            lightyear.notify(data.msg, 'danger', 3000);
                          }
                        },
                        error: function() {
                          lightyear.loading('hide');
                          lightyear.notify('服务器错误', 'danger', 3000);
                        }
                      });
                    }
                  },
                  cancel: {
                    text: '取消',
                    action: function() {
                      lightyear.notify('已取消更新', 'info', 1500);
                    }
                  }
                }
              });
              return;
            }
            lightyear.notify(resp.msg || '操作失败', 'danger', 3000);
          } catch (e) {
            lightyear.notify(xhr.responseText, 'info', 2000);
          }
        }
      };
      xhr.send(new FormData(form));
    });
  }
  bindFormAjax('editLinkForm');
</script>
<script type="text/javascript">
  //分组移动
  var mv_group = '<form action="" class="formName">' + '<select class="form-control group_id" required><option value="">请选择分组...</option>' + '<?php foreach ($grouplists as $grouplist) echo '<option value="' . $grouplist['group_id'] . '">' . $grouplist['group_id'] . ' - ' . $grouplist['group_name'] . '</option>'; ?>' + '</select>';
  //链接加密
  var pwd_list = '<form action="" class="formName">' + '<select class="form-control pwd_id" required>' + '<?php foreach ($pwd_lists as $pwd_list) echo '<option value="' . $pwd_list['pwd_id'] . '">' . $pwd_list['pwd_id'] . ' - ' . $pwd_list['pwd_name'] . '</option>'; ?>' + '<option value="0">0 - 取消加密</option></select><br><a href="./pwd.php" target="_blank">管理加密组</a>';
</script>
