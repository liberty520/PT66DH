<!DOCTYPE html>
<!-- [二次开发] 本文件在原版 LyLme Spage（baisu 主题）基础上修改，改动说明见 docs/修改清单.md -->

<html>

<head>
	<meta charset="utf-8" />
	<meta name="renderer" content="webkit|ie-comp|ie-stand">
	<meta http-equiv="X-UA-Compatible" content="IE=Edge">
	<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, minimum-scale=1, user-scalable=no">
	<meta name="applicable-device" content="pc,mobile">
	<meta name="author" content="BaiSu" />
	<title><?php echo $conf['title'] ?></title>
	<meta name="keywords" content="<?php echo $conf['keywords'] ?>" />
	<meta name="description" content="<?php echo $conf['description'] ?>" />
	<link rel="icon" href="<?php echo $conf['logo'] ?>" type="image/x-icon">
	<link rel="stylesheet" type="text/css" href="<?php echo $templatepath; ?>/css/style.css?v=20261236" />
	<script>
		/* 夜间模式：尽早应用已保存的主题，避免刷新时闪白 */
		(function () {
			try {
				if (localStorage.getItem('baisu-theme') === 'dark') {
					document.documentElement.setAttribute('data-theme', 'dark');
				}
			} catch (e) { }
		})();
	</script>
	<meta name="lsvn" content="<?php echo base64_encode($conf['version']) ?>">
	<style>
		<?php
		if (!empty(theme_config('group_font_weight', ""))) {
			echo '.site-main .site-name{font-weight: ' . theme_config('group_font_weight', "normal") . '}';
		}
		if (!empty(theme_config('url_font_weight', ""))) {
			echo '.site-main .site-list .list p.name{font-weight: ' . theme_config('url_font_weight', "normal") . '}';
		}
		?>
	</style>
</head>

<body <?php if (theme_config("background") == '1' && background()) {
										echo 'style="background-image: url(' . background() . ')"';
									} ?>>
	<!--手机顶部 S-->
	<div class="m-header">
		<div class="logo">
			<a href="/" class="logo-link text-base">
				<?php
				if (theme_config('logo_show', "1") == '1') {
					echo '<img src="' . $conf['logo'] . '" class="hide-mb-sm">';
				}

				echo explode("-", $conf['title'])[0]; ?> </a>

		</div>
		<button type="button" class="theme-toggle m-theme-toggle" aria-label="切换夜间模式" title="切换夜间模式">
			<svg class="ic-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"
				stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
				<path d="M20.5 14.3A8.6 8.6 0 1 1 9.7 3.5a7 7 0 0 0 10.8 10.8z" />
			</svg>
			<svg class="ic-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"
				stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
				<circle cx="12" cy="12" r="4.2" />
				<path d="M12 2.6v2.2M12 19.2v2.2M2.6 12h2.2M19.2 12h2.2M5.4 5.4l1.6 1.6M17 17l1.6 1.6M18.6 5.4L17 7M7 17l-1.6 1.6" />
			</svg>
		</button>
		<div class="navbar">
			<i class="iconfont icon-caidan"></i>
		</div>
		<div class="m-navlist-w">
			<div class="m-navlist">
				<?php
				//输出导航菜单（手机端）
				$tagslists = $site->getTags();
				while ($taglists = $DB->fetch($tagslists)) {
					echo '<a href="' . $taglists["tag_link"] . '" class="list catlist"';
					if ($taglists["tag_target"] == 1) {
						echo ' target="_blank"';
					}
					echo '><b>' . $taglists["tag_name"] . '</b></a>';
				}
				?>
			</div>
		</div>
	</div>
	<!--手机顶部 E-->

	<!--分类抽屉遮罩（≤1200px，点此关闭抽屉）S-->
	<div class="nav-mask" id="navMask"></div>
	<!--分类抽屉遮罩 E-->

	<!--左侧分类栏 S-->
	<div class="index-nav" id="indexNav">
		<button type="button" class="nav-close" id="navClose" aria-label="关闭分类">&times;</button>
		<span class="nav-grip" aria-hidden="true"></span>
		<div class="logo">
			<a href="/" class="logo-link text-base">
				<?php
				if (theme_config('logo_show', "1") == '1') {
					echo '<img src="' . $conf['logo'] . '" class="hide-mb-sm">';
				}

				echo explode("-", $conf['title'])[0]; ?> </a>
		</div>

		<div class="type-list">
			<?php
			// 导航菜单（标签）已移至底部，这里只放分组
			// 二次开发（2026-11）：侧栏直接平铺展示全部二级分类；
			// 无子分类的一级分类则展示自身
			$groups = $site->getGroups();
			$rows = array();
			while ($g = $DB->fetch($groups)) {
				$rows[] = $g;
			}
			// 「父 → 子」映射（$rows 已按 group_order 排序，子分类自然有序）
			$kidsMap = array();
			foreach ($rows as $g) {
				$pidOf = isset($g['parent_id']) ? (int) $g['parent_id'] : 0;
				if ($pidOf > 0) {
					$kidsMap[$pidOf][] = $g;
				}
			}
			$groupHtml = '';
			$hasGroup = false;
			foreach ($rows as $g) {
				$pidOf = isset($g['parent_id']) ? (int) $g['parent_id'] : 0;
				if ($pidOf > 0) {
					continue; // 二级分类在其父分类的位置上统一展开，避免重复
				}
				$gid = (int) $g['group_id'];
				// 加密的一级分类：侧栏只显示它自己，不铺开子分类（私用分组的子分类名不对外暴露）
				$gPwd = isset($g['group_pwd']) ? trim((string) $g['group_pwd']) : '';
				if ($gPwd !== '' && $gPwd !== '0') {
					$items = array($g);
				} else {
					// 有子分类 → 列全部子分类；无子分类 → 列自身
					$items = isset($kidsMap[$gid]) ? $kidsMap[$gid] : array($g);
				}
				foreach ($items as $it) {
					if (!$hasGroup) {
						$groupHtml .= '<p class="nav-section-title">分组</p><div class="group-nav">';
						$hasGroup = true;
					}
					$gIcon = isset($it["group_icon"]) ? trim($it["group_icon"]) : '';
					$groupHtml .= '<a href="#category-' . $it["group_id"] . '" class="group-link" data-gid="' . $it["group_id"] . '">'
						. ($gIcon !== '' ? '<i class="group-ic">' . $gIcon . '</i>' : '<i class="group-ic"></i>')
						. '<span>' . $it["group_name"] . '</span></a>';
				}
			}
			if ($hasGroup) {
				$groupHtml .= '</div>';
			}
			echo $groupHtml;
			?>
		</div>

		<!--底部：导航菜单（关于本站/申请收录/访问管理）S-->
		<div class="nav-bottom">
			<?php
			// iconfont 项目里缺 icon-lianjie 字形（宽度 0，只留 8px 假空隙），改为内联 SVG，按链接自动选图标
			if (!function_exists('baisu_tag_icon')) {
				function baisu_tag_icon($link, $name)
				{
					$key = strtolower($link . ' ' . $name);
					if (preg_match('/about|关于|介绍/', $key)) {
						$d = '<circle cx="12" cy="12" r="9"/><path d="M12 11.2v5"/><path d="M12 7.9h.01"/>';
					} elseif (preg_match('/apply|收录|提交|申报|join/', $key)) {
						$d = '<circle cx="12" cy="12" r="9"/><path d="M12 7.8v8.4M7.8 12h8.4"/>';
					} elseif (preg_match('/pwd|admin|管理|后台|登录|login/', $key)) {
						$d = '<rect x="4.8" y="10" width="14.4" height="9.6" rx="2.2"/><path d="M8.2 10V7.6a3.8 3.8 0 0 1 7.6 0V10"/>';
					} else {
						$d = '<path d="M10.2 13.2a4.6 4.6 0 0 0 6.6 0l2-2a4.6 4.6 0 0 0-6.6-6.5l-1.1 1.1"/><path d="M13.8 10.8a4.6 4.6 0 0 0-6.6 0l-2 2a4.6 4.6 0 0 0 6.6 6.5l1.1-1.1"/>';
					}
					return '<svg class="nav-bottom-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
				}
			}
			$tagslists = $site->getTags();
			while ($taglists = $DB->fetch($tagslists)) {
				echo '<a href="' . $taglists["tag_link"] . '" class="nav-bottom-link"';
				if ($taglists["tag_target"] == 1) {
					echo ' target="_blank"';
				}
				echo '>' . baisu_tag_icon($taglists["tag_link"], $taglists["tag_name"]) . $taglists["tag_name"] . '</a>';
			}
			?>
		</div>
		<!--底部导航菜单 E-->
	</div>
	<!--左侧分类栏 E-->

	<!--中间主体 S-->
	<div class="index-main">

		<!--横幅 + 时间 S-->
		<?php
		// 首页右侧时钟（横幅展示里可关），关掉后横幅占满整行
		$showClock = ((string) theme_config('banner_clock', '1')) !== '0';
		?>
		<div class="search-main-w<?php echo $showClock ? '' : ' no-clock'; ?>">
			<?php
			$bannerImg  = trim((string) theme_config('banner_image', ''));
			$bannerLink = trim((string) theme_config('banner_link', ''));
			$bannerHtml = (string) theme_config('banner_html', '');
			// 图片热区（最多 6 个，坐标是图片宽高的百分比）
			$bannerSpots = theme_config('banner_hotspots', array());
			if (is_string($bannerSpots)) {
				$__sp = json_decode($bannerSpots, true);
				$bannerSpots = is_array($__sp) ? $__sp : array();
			}
			$spots = array();
			if (is_array($bannerSpots)) {
				foreach ($bannerSpots as $__one) {
					if (!is_array($__one) || empty($__one['url'])) {
						continue;
					}
					$spots[] = $__one;
					if (count($spots) >= 6) {
						break;
					}
				}
			}
			$hasSpots = ($bannerImg !== '' && !empty($spots));
			// 按图片原比例显示（不裁切）：用 aspect-ratio 撑高，热区与图片 1:1
			$bannerFit = ((string) theme_config('banner_fit', '')) === '1';
			$bannerAr  = (float) theme_config('banner_ar', 0);
			$bannerAreaStyle = '';
			if ($bannerImg !== '' && $bannerFit && $bannerAr > 0) {
				$bannerAreaStyle = ' style="aspect-ratio:' . round($bannerAr, 4) . ' / 1;height:auto"';
			}
			?>
			<div class="banner-area" id="bannerArea"<?php echo $bannerAreaStyle; ?>>
				<?php if ($bannerImg !== '') { ?>
					<?php if ($hasSpots) { ?>
						<div class="banner-inner">
							<img src="<?php echo htmlspecialchars($bannerImg, ENT_QUOTES, 'UTF-8'); ?>" alt="横幅" class="banner-img">
						</div>
						<div class="banner-hots">
							<?php foreach ($spots as $__i => $__s):
								$__x = max(0, min(100, (float) (isset($__s['x']) ? $__s['x'] : 0)));
								$__y = max(0, min(100, (float) (isset($__s['y']) ? $__s['y'] : 0)));
								$__w = max(1, min(100 - $__x, (float) (isset($__s['w']) ? $__s['w'] : 1)));
								$__h = max(1, min(100 - $__y, (float) (isset($__s['h']) ? $__s['h'] : 1)));
								$__title = isset($__s['title']) ? (string) $__s['title'] : '';
								$__target = !empty($__s['target']) ? ' target="_blank" rel="noopener"' : '';
							?>
								<a class="banner-hot" href="<?php echo htmlspecialchars((string) $__s['url'], ENT_QUOTES, 'UTF-8'); ?>"<?php echo $__target; ?><?php if ($__title !== '') { ?> title="<?php echo htmlspecialchars($__title, ENT_QUOTES, 'UTF-8'); ?>"<?php } ?> style="left:<?php echo round($__x, 2); ?>%;top:<?php echo round($__y, 2); ?>%;width:<?php echo round($__w, 2); ?>%;height:<?php echo round($__h, 2); ?>%"><span class="banner-hot-sr"><?php echo htmlspecialchars($__title !== '' ? $__title : 'banner link ' . ($__i + 1), ENT_QUOTES, 'UTF-8'); ?></span></a>
							<?php endforeach; ?>
						</div>
					<?php } elseif ($bannerLink !== '') { ?>
						<a href="<?php echo htmlspecialchars($bannerLink, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener" class="banner-inner">
							<img src="<?php echo htmlspecialchars($bannerImg, ENT_QUOTES, 'UTF-8'); ?>" alt="横幅" class="banner-img">
						</a>
					<?php } else { ?>
						<div class="banner-inner">
							<img src="<?php echo htmlspecialchars($bannerImg, ENT_QUOTES, 'UTF-8'); ?>" alt="横幅" class="banner-img">
						</div>
					<?php } ?>
						<?php } elseif (trim($bannerHtml) !== '') { ?>
							<div class="banner-inner banner-html"><?php echo $bannerHtml; ?></div>
						<?php } else { ?>
							<div class="banner-inner banner-empty">
								<span class="banner-hint"><i class="iconfont icon-tupian"></i> 后台上传横幅图片，这里就能展示</span>
							</div>
						<?php } ?>
			</div>

			<?php if ($showClock): ?>
			<div class="date-main" <?php if (theme_config("background") == '2' && background()) {
										echo 'style="background-image: url(' . background() . ')"';
									} ?>>
				<time class="times" id="nowTime"></time>
				<span class="dates" id="nowYmd"></span>
				<div class="list">
					<span class="lunars" id="nowLunar">
					</span>
					<span class="weeks" id="nowWeek"></span>
				</div>
			</div>
			<?php endif; ?>
		</div>
		<!--横幅 + 时间 E-->

		<!--搜索区：左=站内搜索，右=搜索引擎（左右对称）S-->
		<div class="search-main">
			<!--站内搜索-->
			<div class="search-half search-site">
				<div class="search-box">
					<i class="iconfont icon-sousuo site-search-ic"></i>
					<input type="text" class="kw" id="siteSearch" placeholder="站内搜索：输入网站名称" autocomplete="off" />
					<button type="button" class="site-search-clear" id="siteSearchClear" title="清空"><i class="iconfont icon-guanbi"></i></button>
				</div>
			</div>

			<!--夜间模式切换（夹在站内搜索与搜索引擎中间）-->
			<button type="button" class="theme-toggle d-theme-toggle" aria-label="切换夜间模式" title="切换夜间模式">
				<svg class="ic-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"
					stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
					<path d="M20.5 14.3A8.6 8.6 0 1 1 9.7 3.5a7 7 0 0 0 10.8 10.8z" />
				</svg>
				<svg class="ic-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"
					stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
					<circle cx="12" cy="12" r="4.2" />
					<path d="M12 2.6v2.2M12 19.2v2.2M2.6 12h2.2M19.2 12h2.2M5.4 5.4l1.6 1.6M17 17l1.6 1.6M18.6 5.4L17 7M7 17l-1.6 1.6" />
				</svg>
			</button>

			<!--搜索引擎-->
			<div class="search-half search-engine">
				<div class="search-box">
					<input type="text" class="kw" name="search" id="search" placeholder="请输入搜索内容" autocomplete="off" />
				</div>
				<div class="search-btnlist">
					<?php
					$soulists = $site->getSou();
					while ($soulist = $DB->fetch($soulists)) {
						if ($soulist["sou_st"] == 1) {
							if (!$fso = isset($fso) ? $fso : false) {
								echo '<button class="search-btn" data-url="';
								if (checkmobile() && $soulist["sou_waplink"] != null) {
									echo $soulist["sou_waplink"];
								} else {
									echo $soulist["sou_link"];
								}
								echo '">' . $soulist["sou_icon"] . $soulist["sou_name"] . '</button>
							<button class="search-change"><i class="iconfont icon-xiangxia"></i></button>
							<div class="search-lists hide">  
							 ';
								$fso = true;
							}
							echo '	<div class="list" data-url="';
							if (checkmobile() && $soulist["sou_waplink"] != null) {
								echo $soulist["sou_waplink"];
							} else {
								echo $soulist["sou_link"];
							}
							echo '">' . $soulist["sou_icon"] . $soulist["sou_name"] . '
								</div>';
						}
					}
					?>

					<div class="list kongs"></div>
				</div>
			</div>
		</div>

		<ul id="word" style="display:none">
		</ul>
	</div>
	<!--搜索 E-->

	<div class="site-main">
		<p class="site-search-empty" id="siteSearchEmpty" style="display:none">没有找到匹配的网站，换个关键词试试</p>
		<?php

		if ($conf['yan'] == 'true') {
			echo '<p class="content">' . yan() . '</p>';
		}

		if (theme_config('lytoday', 0) == 1) {
			echo theme_config('lytodaycode');
		}
		include "list.php";
		if (theme_config('lytoday', 0) == 2) {
			echo theme_config('lytodaycode');
		}
		?>
	</div>

	</div>
	</div>
	<!--中间主体 E-->

	<!--底部版权 S-->
	<footer>
		<!--网站统计-->
		<?php if (!empty($conf['wztj'])) {
			echo '<p>' . $conf["wztj"] . '</p>';
		}
		?>
		<!--备案信息-->
		<?php
		if (!empty(theme_config('gonganbei', ""))) {

			preg_match_all('/\d+/', theme_config('gonganbei'), $gab);

			echo '<a class="icp" href="http://www.beian.gov.cn/portal/registerSystemInfo?recordcode=' . $gab[0][0] . '" target="_blank" rel="nofollow noopener">
		<img src="/assets/img/icp.png" alt="公安网备" width="11" height="11">&nbsp;' . theme_config('gonganbei') . ' </a>';
		}
		if (!empty($conf['icp'])) {
			echo '<a href="http://beian.miit.gov.cn/" rel="nofollow" class="icp nav-link" target="_blank" mstmutation="1" istranslated="1">' . $conf['icp'] . '</a>';
		}
		?>
		<p>Theme By <a href="https://gitee.com/baisucode/baisu-two" target="_blank">BaiSu</a>. <?php echo $conf['copyright'] ?></p>
	</footer>
	<!--底部版权 E-->

	<!--返回顶部 S-->
	<div class="tool-list">
		<div class="scroll_top list">
			<i class="iconfont icon-top"></i>
		</div>
	</div>
	<!--返回顶部 E-->

	<!--iconfont-->
	<link rel="stylesheet" type="text/css" href="//at.alicdn.com/t/font_3000268_oov6h4vru0h.css" />
	<script src="//at.alicdn.com/t/font_3000268_oov6h4vru0h.js" type="text/javascript" charset="utf-8"></script>
	<!--JS-->
	<script src="<?php echo $cdnpublic ?>/assets/js/jquery.min.js"></script>
	<script src="<?php echo $templatepath; ?>/js/holmes.js" type="text/javascript" charset="utf-8"></script>
	<script src="<?php echo $templatepath; ?>/js/lunar.js" type="text/javascript" charset="utf-8"></script>
	<script src="<?php echo $templatepath; ?>/js/common.js?v=20261235" type="text/javascript" charset="utf-8"></script>
	<script src="<?php echo $cdnpublic ?>/assets/js/icon.js"></script>
	<script src="<?php echo $cdnpublic ?>/assets/js/svg.js"></script>
</body>

</html>
<!--二开说明：-->
<!--1. 当前主题使用基于baisuTwo主题开发，作者：baisu-->
<!--2. 原项目地址https://gitee.com/baisucode/baisu-two-->
<!--3. 二开作者：六零-->
<!--4. 修改了适配LyLme Spage，修改了部分CSS，删除不适用与本项目的代码-->
<!--5. 二次开发（2026-11）：左侧底栏导航、站内搜索、横幅展示、分类图标与字体优化、VPN 标识移到 LOGO 下方、一级+二级分类 tab-->
