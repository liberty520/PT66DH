# PT66DH Nav Custom · 导航站二次开发包

基于开源导航程序 **[LyLme Spage（六零导航页）](https://github.com/LyLme/lylme_spage)** 的二次开发集合，配套 **baisu 微信绿主题**。
以「覆盖式补丁 + 新增模块」的方式发布：先安装原版程序，再把本仓库 `files/` 下的文件覆盖到站点根目录即可。

> 主要面向自建导航站的实用改进：分类分栏与聚合、跨分类搜索、VPN 标识、横幅热区、设备授权、夜间模式、代理检测傻瓜化、后台菜单整理。

![首页（白天）](docs/screenshots/01-home-desktop-light.png)

---

## 功能一览

### 前台

| 功能 | 说明 |
|---|---|
| 一级分类 + 二级 tab | 一级分类有子分类时渲染成「标题 + 横向 tab + 面板」，「全部」tab 聚合该一级及其所有子分类 |
| 站内搜索 | 跨全部分类搜索链接名称 / 网址 / 描述 / 关键词，结果高亮，无结果有提示 |
| 夜间模式 | 桌面按钮在站内搜索与搜索引擎之间，手机端在抽屉按钮左侧；选择写入 `localStorage`，刷新与重开浏览器都保持 |
| 分类抽屉 | ≤1200px 时左侧分类栏变抽屉，支持点遮罩关闭、边缘拖拽关闭 |
| VPN 标识 | 需要梯子才能访问的站点在 logo 下方显示 VPN 徽章（由后台「代理检测」判定或手工标记） |
| 横幅展示 | 顶部横幅，可设置整图跳转、最多 6 个可点击热区；支持「按图片原比例显示（不裁切）」与「固定高度裁切」两种模式 |
| 免密进入加密分组 | 侧栏「分组」标题连点 3 次，已授权设备直接解锁加密分组（设备级授权，可在后台撤销） |
| 首页时钟开关 | 可关闭右侧时钟卡片，关闭后横幅横向铺满、高度不变 |

### 后台

| 功能 | 说明 |
|---|---|
| 链接管理 | 一级分类聚合显示、跨分类搜索、手机端卡片式列表、VPN 标记、批量操作 |
| 横幅展示 | 上传即时预览 / 取消选择、时钟开关、按比例显示、热区拖拽绘制（最多 6 个）+ 裁切范围参考线 |
| 授权管理 | 授权链接（自定义或随机、有效期、可用次数、停用、重置）+ 已授权设备（改名、停用、撤销、全部撤销） |
| 代理检测 | 「简单设置」只填订阅链接即自动拉节点、测速选节点、验证连通；原配置收进「高级设置」 |
| 菜单整理 | 主题设置 / 收录管理 / 检查更新 / 微信推送 / 网站授权 收进底部「更多设置」折叠分组 |

---

## 界面截图

| | |
|---|---|
| ![白天](docs/screenshots/01-home-desktop-light.png) 白天 | ![夜间](docs/screenshots/02-home-desktop-dark.png) 夜间 |
| ![手机白天](docs/screenshots/03-home-mobile-light.png) 手机 · 白天 | ![手机夜间](docs/screenshots/04-home-mobile-dark.png) 手机 · 夜间 |

| 后台 | |
|---|---|
| ![菜单](docs/screenshots/05-admin-menu-more-settings.png) 更多设置分组 | ![横幅热区](docs/screenshots/06-admin-banner-settings.png) 横幅热区编辑 |
| ![授权管理](docs/screenshots/07-admin-auth.png) 授权管理 | ![代理检测](docs/screenshots/08-admin-proxy-simple.png) 代理检测（简单设置） |
| ![链接管理](docs/screenshots/09-admin-link-list-vpn.png) 链接管理 · VPN 标记 | ![手机搜索](docs/screenshots/10-admin-link-search-mobile.png) 手机端搜索 |

> 截图已做脱敏处理：品牌、域名、IP、订阅链接、授权码均为演示值。

---

## 目录结构

```
.
├── files/                      # 覆盖到站点根目录的文件（保持原有相对路径）
│   ├── admin/
│   │   ├── ajax_link.php       # 链接新增/编辑：VPN 标识、need_vpn 写入
│   │   ├── ajax_proxy.php      # 代理检测 AJAX：新增 quick_setup 一键识别
│   │   ├── auth.php            # ★新增 授权管理页
│   │   ├── banner.php          # 横幅：热区编辑器、时钟开关、等比显示、上传即时预览
│   │   ├── head.php            # 后台菜单：新增授权管理、「更多设置」分组
│   │   ├── link.php            # 链接管理页：版本号、VPN 勾选
│   │   ├── proxy.php           # 代理检测：简单设置 / 高级设置
│   │   └── table_link.php      # 链接列表：一级分类聚合、手机卡片、VPN 标记
│   ├── include/
│   │   ├── function.php        # 模板渲染：VPN 徽章、need_vpn 占位符
│   │   ├── lists.php           # ★新增 lists_tabs()：一级+二级 tab 渲染
│   │   ├── proxy.php           # 代理请求 / 需 VPN 判定 / 图标抓取
│   │   └── owner_key.php.example  # 设备授权密钥示例（部署时改名并填值）
│   ├── template/baisu-wx/
│   │   ├── index.php           # 首页：横幅、热区、时钟开关、夜间模式按钮
│   │   ├── css/style.css       # 样式：分栏、tab、热区、夜间配色
│   │   └── js/common.js        # 交互：tab 记忆、热区对齐、夜间模式
│   └── pwd/
│       └── auto.php            # ★新增 设备授权 / 免密解锁接口
├── sql/
│   ├── migration_auth.sql          # 授权链接与设备两张表
│   └── default_theme_baisu-wx.sql # 把默认主题切到 baisu-wx（本包适配的主题）
└── docs/
    ├── 修改清单.md              # 每个文件改了什么
    ├── 部署说明.md              # 从零部署 / 升级步骤
    └── screenshots/
```

---

## 快速开始

1. 先按官方文档安装 **LyLme Spage**，并启用 `baisu` 系列主题；
2. 把 `files/` 下的目录**按原路径覆盖**到站点根目录；
3. 导入数据表与主题设置（顺序无所谓，都可重复执行）：
   ```bash
   mysql -u <用户> -p <库名> < sql/migration_auth.sql
   mysql -u <用户> -p <库名> < sql/default_theme_baisu-wx.sql
   ```
   - `migration_auth.sql`：建授权链接 / 设备两张表，并写入一条示例授权链接；
   - `default_theme_baisu-wx.sql`：把 `template` 改成 `baisu-wx`（**不执行的话前台改动不会生效**），主题配置行缺失时补一份中性默认值；
4. 复制 `files/include/owner_key.php.example` 为 `include/owner_key.php`，把里面的占位串换成 32 位随机值：
   ```bash
   php -r "echo bin2hex(random_bytes(16));"
   ```
5. 后台 → 代理检测 → 简单设置：填订阅链接一键识别；后台 → 授权管理：生成自己的授权链接，在手机上打开一次即可。

详细步骤与注意事项见 [docs/部署说明.md](docs/部署说明.md)，改动明细见 [docs/修改清单.md](docs/修改清单.md)。

---

## 安全提示

- **不要提交** `config.php`、`include/owner_key.php`、`admin/log.txt`、数据库导出文件；仓库 `.gitignore` 已默认忽略；
- `owner_key.php` 泄露等于把「免密进入加密分组」的钥匙给出去，泄露后重新生成即可让所有设备失效；
- 「授权管理」的设备 cookie 是 `uuid + HMAC` 签名，可在后台按设备撤销。

---

## 兼容性

- PHP 8.x（原版要求 ≥5.6，本包在 8.2 上测试）
- MySQL 5.7 / MariaDB 10.x
- 主题：`baisu-wx`（BaiSu 微信绿）；其它主题需要自行适配 `index.php` / `style.css` / `common.js`

---

## 许可与致谢

- 本项目基于 [LyLme Spage](https://github.com/LyLme/lylme_spage)，遵循 **Apache License 2.0**，修改说明见 [NOTICE.md](NOTICE.md)；
- 主题版权归原作者 BaiSu 所有；
- 本仓库仅包含二次开发涉及的改动文件与新增模块，不含完整程序与任何站点私有配置。
