-- ============================================================
-- 把站点默认主题切换为 baisu-wx（本包适配的主题）
-- ------------------------------------------------------------
-- 说明：
--   1. 原版安装向导默认可能是 default 主题，覆盖本包文件后需要把
--      当前主题切到 baisu-wx，否则前台的夜间模式 / 分类 tab /
--      横幅热区等改动都不会生效；
--   2. 若 baisu-wx 还没有配置行，这里插入一份「中性默认值」
--      （无横幅图片、无热区、显示时钟），不含任何站点私有内容；
--   3. 已有配置行不会被覆盖，可安全重复执行。
-- 用法：
--   mysql -u <用户> -p <数据库名> < sql/default_theme_baisu-wx.sql
-- ============================================================

-- 1) 当前主题 → baisu-wx
UPDATE `lylme_config` SET `v` = 'baisu-wx' WHERE `k` = 'template';

-- 2) 主题配置行缺失时补一份默认值
INSERT INTO `lylme_config` (`k`, `v`, `description`)
SELECT 'theme_config_baisu-wx',
       '{"link_desc":"1","background":"2","logo_show":"1","gonganbei":"","theme_path":"baisu","banner_image":"","banner_link":"","banner_html":"","banner_clock":"1","banner_fit":"","banner_hotspots":[]}',
       '主题配置'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `lylme_config` WHERE `k` = 'theme_config_baisu-wx');

-- 3) 若 template 键本身不存在（极少见），补一条
INSERT INTO `lylme_config` (`k`, `v`, `description`)
SELECT 'template', 'baisu-wx', '当前主题'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `lylme_config` WHERE `k` = 'template');
