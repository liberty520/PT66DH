/* [二次开发] 本文件在原版基础上修改，改动说明见 docs/修改清单.md */
var bodyH = $('.index-main').height();
var winH = $(window).height() - 100;
if (bodyH > winH) {
	$('footer').addClass('show');
};

//搜索引擎切换
function searchChange() {
	$(".search-change").click(function () {
		$('.search-lists').toggleClass('hide');
		// 		console.log('1')
	});
	$(".search-lists .list").click(function () {
		var souurl = $(this).data('url');
		var text = $(this).html();
		$('.search-btn').html(text);
		$('.search-btn').attr('data-url', souurl);
		$('.search-lists').addClass('hide');
		console.log(souurl);

	});
	$(".search-btn").click(function () {
		var url = $(this).attr('data-url');
		var kw = $('#search').val();
		if (kw !== "") {
			window.open(url + kw);
		} else {
			layer.msg('未输入搜索框关键词！', {
				time: 1000,
			});
		}
	});
}
searchChange();
//回车键、本地搜索
function keyClick() {
	$('body').keyup(function (e) {
		if (e.keyCode === 13) {
			var isFocus = $("#search").is(":focus");
			if (true == isFocus) {
				// console.log(isFocus);
				var url = $('.search-btn').attr('data-url');
				var kw = $('#search').val();
				if (kw !== "") {
					window.open(url + kw);
				} else {
					// layer.msg('未输入搜索框关键词！', {
					// 	time: 1000,
					// });
				}
			}
		}
	});
	$("#search").focus(function (data, status) {
		$('.search-lists').addClass('hide');
	});
	$("#search").blur(function (data, status) {
		if ($("#search").val() == '') {
			$(".site-name").removeClass("hidden");
		};
	});
	// var h = holmes({
	// 	input: '#search',
	// 	find: '.urllist',
	// 	placeholder: '<div class="empty">未搜索到匹配结果！</div>',
	// 	mark: false,
	// 	hiddenAttr: true,
	// 	class: {
	// 		visible: 'visible',
	// 		hidden: 'hidden'
	// 	},
	// 	onFound(el) {
	// 		$(".site-name").addClass("hidden");
	// 	},
	// 	onInput(el) {
	// 		$(".site-name").addClass("hidden");
	// 	},
	// 	onVisible(el) {
	// 		$(".site-name").removeClass("hidden");
	// 	},
	// 	onEmpty(el) {
	// 		$(".site-name").removeClass("hidden");
	// 	},
	// });

}
keyClick();

//锚点、返回顶部
$("a.catlist").click(function () {
	$("html, body").animate({
		scrollTop: $($(this).attr("href")).offset().top - 5 + "px"
	}, 500);
	return false;
});
$('.scroll_top').click(function () {
	$('html,body').animate({
		scrollTop: '0px'
	}, 500);
});
$(window).scroll(function () {
	if ($(window).scrollTop() >= 100) {
		$(".scroll_top").fadeIn(1000);
	} else {
		$(".scroll_top").stop(true, true).fadeOut(1000);
	}
});

//时间
function getNow(Mytime) {
	return Mytime < 10 ? '0' + Mytime : Mytime;
}

function CurrentTime() {
	var myDate = new Date();
	//获取当前小时数(0-23)
	var h = myDate.getHours();
	//获取当前分钟数(0-59)
	var m = myDate.getMinutes();
	//获取当前秒数(0-59)
	var s = myDate.getSeconds();
	var nowTime = getNow(h) + ':' + getNow(m) + ":" + getNow(s);
	$('#nowTime').text(nowTime);
	setTimeout("CurrentTime()", 1000); //设定定时器，循环运行     
}
CurrentTime();

var myDate = new Date();
//获取当前年份
var year = myDate.getFullYear();
//获取当前月份
var month = myDate.getMonth() + 1;
//获取当前日期
var date = myDate.getDate();
var nowDate = year + ' 年 ' + getNow(month) + " 月 " + getNow(date) + " 日";
$('#nowYmd').text(nowDate);

$('.date-main').click(function () {
	window.open('https://wannianli.tianqi.com/');
});
//获取农历
var lunarD = Lunar.fromDate(myDate);
// console.log(lunarD);
var lunarNowDate = lunarD.getYearInGanZhi() + '年' + lunarD.getMonthInChinese() + "月" + lunarD.getDayInChinese();
$('#nowLunar').text(lunarNowDate);

//获取星期
var nowWeek = lunarD.getWeekInChinese();
$('#nowWeek').text('星期' + nowWeek);

//手机端
/* 分类抽屉：≤1200px 时左侧分类栏从屏幕外滑出（2026-11） */
function navIsNarrow() {
	return window.matchMedia('(max-width: 1200px)').matches;
}
function navDrawerOpen() {
	$('.index-nav').addClass('show');
	$('.nav-mask').addClass('show');
	$('body').addClass('nav-open');
}
function navDrawerClose() {
	$('.index-nav').removeClass('show');
	$('.nav-mask').removeClass('show');
	$('body').removeClass('nav-open');
}
$(".navbar").click(function () {
	if (navIsNarrow()) {
		// 窄屏：汉堡直接开/关分类抽屉（抽屉底部已含 关于本站/申请收录/访问管理）
		if ($('.index-nav').hasClass('show')) { navDrawerClose(); } else { navDrawerOpen(); }
		return;
	}
	$(".m-navlist-w").slideToggle();
	$(this).toggleClass("hover");
});
$(".m-navlist a.list").click(function () {
	$(".m-navlist-w").slideUp();
});
// 点遮罩关闭
$(document).on('click', '.nav-mask', function () {
	navDrawerClose();
});
// 点 × 关闭
$(document).on('click', '#navClose', function () {
	navDrawerClose();
});
// 抽屉内点任一分类/底部链接后自动收起
$(document).on('click', '.index-nav .group-link, .index-nav .nav-bottom-link', function () {
	if (navIsNarrow()) { navDrawerClose(); }
});
// ESC 关闭
$(document).on('keydown', function (e) {
	if (e.keyCode === 27) { navDrawerClose(); }
});
// 窗口放大到桌面宽度时，清掉抽屉残留状态
$(window).on('resize', function () {
	if (!navIsNarrow()) { navDrawerClose(); }
});

/* ---------- 抽屉跟手拖动关闭（2026-11） ----------
   手指按住抽屉往左拖，面板实时跟着手指走（含阻尼感），
   松手时：拖过 1/4 宽 或 快速甩动 → 收起；否则弹回原位。
   用原生 touch 事件 + passive:false，才能在 touchmove 里 preventDefault。 */
(function () {
	var nav = null, sx = 0, sy = 0, dx = 0;
	var locked = false, dragging = false;
	var lastX = 0, lastT = 0, vel = 0;

	function navW() { return nav ? nav.offsetWidth : 272; }
	function reset() { nav = null; locked = false; dragging = false; sx = sy = dx = 0; vel = 0; }

	function onStart(e) {
		var el = document.getElementById('indexNav');
		if (!el || !navIsNarrow() || !el.classList.contains('show')) { return; }
		if (!el.contains(e.target)) { return; }
		var t = e.touches[0];
		nav = el; sx = t.clientX; sy = t.clientY; dx = 0;
		locked = false; dragging = false;
		lastX = sx; lastT = Date.now(); vel = 0;
	}

	function onMove(e) {
		if (!nav) { return; }
		var t = e.touches[0];
		var mx = t.clientX - sx, my = t.clientY - sy;

		if (!locked) {
			if (Math.abs(mx) < 6 && Math.abs(my) < 6) { return; }
			if (Math.abs(mx) > Math.abs(my) * 1.2) { locked = true; }
			else if (Math.abs(my) > 12) { reset(); return; } // 纵向 → 交给列表自己滚
			else { return; }
		}

		e.preventDefault();
		dx = Math.max(-navW(), Math.min(0, mx));
		if (!dragging) { dragging = true; nav.classList.add('dragging'); }
		nav.style.transform = 'translateX(' + dx + 'px)';

		var now = Date.now(), dt = now - lastT;
		if (dt > 0) { vel = (t.clientX - lastX) / dt; lastX = t.clientX; lastT = now; }
	}

	function onEnd() {
		if (!nav) { return; }
		if (dragging) {
			var w = navW();
			var shouldClose = (dx < -w * 0.25) || (vel < -0.4 && dx < -30);
			nav.classList.remove('dragging');
			if (shouldClose) { navDrawerClose(); }
			nav.style.transform = '';
		}
		reset();
	}

	document.addEventListener('touchstart', onStart, { passive: true });
	document.addEventListener('touchmove', onMove, { passive: false });
	document.addEventListener('touchend', onEnd, { passive: true });
	document.addEventListener('touchcancel', onEnd, { passive: true });
})();


const searchInput = document.getElementById('search');
const wordList = document.getElementById('word').getElementsByTagName('li');
let selectedWordIndex = -1;
let ignoreKeyEvents = false; // 新增标志用于判断是否忽略键盘事件

// 监听键盘事件
searchInput.addEventListener('keydown', function(event) {
    switch(event.key) {
        case 'ArrowUp':
            event.preventDefault();
            selectPreviousWord();
            fillInputWithSelectedWord();
            break;
        case 'ArrowDown':
            event.preventDefault();
            selectNextWord();
            fillInputWithSelectedWord();
            break;
        default:
            ignoreKeyEvents = false; // 其他键盘事件恢复正常
            break;
    }
});

// 选中上一个选项
function selectPreviousWord() {
    if (selectedWordIndex > 0) {
        wordList[selectedWordIndex].classList.remove('selected');
        selectedWordIndex--;
        wordList[selectedWordIndex].classList.add('selected');
    }
}

// 选中下一个选项
function selectNextWord() {
    if (selectedWordIndex < wordList.length - 1) {
        if (selectedWordIndex >= 0) {
            wordList[selectedWordIndex].classList.remove('selected');
        }
        selectedWordIndex++;
        wordList[selectedWordIndex].classList.add('selected');
    }
}

// 将选中的选项填入输入框
function fillInputWithSelectedWord() {
    if (selectedWordIndex !== -1) {
        searchInput.value = wordList[selectedWordIndex].innerText;
        ignoreKeyEvents = true; // 标记忽略键盘事件
    }
}

//关键词sug
$(function() {
    //当键盘键被松开时发送Ajax获取数据
    $('#search').on('keyup', function() {
        if (!ignoreKeyEvents) { // 只有在标志为false时才执行
            var keywords = $(this).val();
            if (keywords == '') { $('#word').hide(); return };
            $.ajax({
                url: 'https://suggestion.baidu.com/su?wd=' + keywords,
                dataType: 'jsonp',
                jsonp: 'cb',
                beforeSend: function() {
                    // $('#word').append('<li>正在加载。。。</li>');
                },
                success: function(data) {
                    $('#word').empty().show();
                    if (data.s == '') {
                        $('#word').empty();
                        $('#word').hide();
                    }
                    $.each(data.s, function() {
                        $('#word').append('<li>' + this + '</li>');
                    })
                    // 重新设置选中词汇的索引
                    selectedWordIndex = -1;
                },
                error: function() {
                    $('#word').empty().show();
                    $('#word').hide();
                }
            })
        }
    })
    //点击搜索数据复制给搜索框
    $(document).on('click', '#word li', function() {
        var word = $(this).text();
        $('#search').val(word);
        $('#word').empty();
        $('#word').hide();
		$('.submit').trigger('click');//触发搜索事件
    })
    $(document).on('click', '.container,.banner-video,nav', function() {
        $('#word').empty();
        $('#word').hide();
    })
})

$(function () {

	//点击空白处隐藏弹出层。
	$(document).click(function (event) {
		var _con = $('#word');  // 设置目标区域
		if (!_con.is(event.target) && _con.has(event.target).length === 0) { // Mark 1
			//$('#word').slideUp('slow');  //滑动消失
			$('#word').hide(300);     //淡出消失
		}
	});
})

/* ============================================================
   二次开发脚本（2026-11）
   1) 站内搜索：按网站名称实时过滤卡片
   2) 侧栏分组点击：跳转并激活对应二级分类 tab
   ============================================================ */
$(function () {

	/* ---------- 站内搜索 ---------- */
	var $siteInput = $('#siteSearch');
	var $clearBtn = $('#siteSearchClear');
	var $emptyTip = $('#siteSearchEmpty');

	function siteSearchFilter() {
		var kw = ($siteInput.val() || '').trim().toLowerCase();
		$clearBtn.toggleClass('show', kw !== '');

		var visibleTotal = 0;

		$('.site-category').each(function () {
			var $cat = $(this);
			var catShown = 0;

			$cat.find('.urllist').each(function () {
				var $item = $(this);
				// 跳过占位元素
				if ($item.hasClass('kongs')) { return; }

				var name = ($item.attr('data-name') || $item.find('.name').text() || '').toLowerCase();
				var hit = (kw === '') || name.indexOf(kw) !== -1;

				$item.toggleClass('search-hide', !hit);
				if (hit) { catShown++; }
			});

			visibleTotal += catShown;
			$cat.toggleClass('search-hide', kw !== '' && catShown === 0);

			// 二次开发：搜索时展开所有 tab 面板，让命中的网站跨分类可见
			if (kw !== '') {
				$cat.addClass('searching');
				$cat.find('.site-panel').each(function () {
					var $panel = $(this);
					var shown = $panel.find('.urllist').not('.search-hide').not('.kongs').length;
					$panel.toggleClass('search-hide', shown === 0);
				});
			} else {
				$cat.removeClass('searching');
				$cat.find('.site-panel').removeClass('search-hide');
			}
		});

		$emptyTip.toggle(kw !== '' && visibleTotal === 0);
	}

	$siteInput.on('input', siteSearchFilter);
	$siteInput.on('keydown', function (e) {
		if (e.keyCode === 13) { e.preventDefault(); siteSearchFilter(); }
	});
	$clearBtn.on('click', function () {
		$siteInput.val('').trigger('input').focus();
	});

	/* ---------- 侧栏分组点击 → 激活对应二级分类 tab ---------- */
	// 侧栏平铺展示二级分类，锚点指向 tab 按钮（id=category-{gid}）；
	// 无子分类的一级分类，锚点指向分类标题本身
	function scrollToCategory($cat) {
		if (!$cat || !$cat.length) { return; }
		// 窄屏顶部有 fixed 的 .m-header，多让出一段，否则分类标题被压在头下面
		var gapH = navIsNarrow() ? 68 : 12;
		var y = $cat.offset().top - gapH;
		$('html, body').animate({ scrollTop: y }, 240);
	}

	$(document).on('click', '.index-nav .group-link', function (e) {
		var href = $(this).attr('href') || '';
		if (href.charAt(0) !== '#' || href.length < 2) { return; }

		var el = document.getElementById(href.slice(1));
		if (!el) { return; }

		// 侧栏选中态：绿色左边条 + 浅绿底（仅一个）
		$('.index-nav .group-link').removeClass('active');
		$(this).addClass('active');

		var $target = $(el);

		// 目标是 tab 按钮 → 激活该 tab 与面板，并滚到分类标题处
		if ($target.hasClass('site-tab')) {
			var $cat = $target.closest('.site-category');
			var panelId = $target.attr('data-panel');
			if (!$cat.length || !panelId) { return; }

			e.preventDefault();
			$cat.find('.site-tab').removeClass('active');
			$target.addClass('active');
			$cat.find('.site-panel').removeClass('active');
			$cat.find('#' + panelId).addClass('active');

			scrollToCategory($cat);

			// 同步记忆，刷新后仍停在该 tab
			try {
				var gid = $cat.find('.site-name').attr('id') || '';
				if (gid) { sessionStorage.setItem('baisu-tab-' + gid, panelId); }
			} catch (err) { /* 隐私模式忽略 */ }
			return;
		}

		// 目标是一级分类标题（加密一级分类只列自身时走这里）→ 只滚到该分区，不动当前 tab
		if ($target.hasClass('site-name')) {
			e.preventDefault();
			var $catWrap = $target.closest('.site-category');
			scrollToCategory($catWrap.length ? $catWrap : $target);
		}
	});
});

/* ==========================================================
   二级分类 tab 切换（二次开发 2026-11）
   ========================================================== */
(function () {
	$(document).on('click', '.site-tab', function () {
		var $btn = $(this);
		var panelId = $btn.attr('data-panel');
		var $cat = $btn.closest('.site-category');

		if (!$cat.length || !panelId) { return; }

		// tab 选中态：同一分类内互斥
		$cat.find('.site-tab').removeClass('active');
		$btn.addClass('active');

		// 面板切换
		$cat.find('.site-panel').removeClass('active');
		$cat.find('#' + panelId).addClass('active');

		// 记住用户选择，刷新后仍停留在同一 tab
		try {
			var gid = $cat.find('.site-name').attr('id') || '';
			sessionStorage.setItem('baisu-tab-' + gid, panelId);
		} catch (e) { /* 隐私模式忽略 */ }
	});

	// 恢复上次选中的 tab
	$(function () {
		$('.site-category').each(function () {
			var $cat = $(this);
			var gid = $cat.find('.site-name').attr('id') || '';
			if (!gid) { return; }
			var saved = null;
			try { saved = sessionStorage.getItem('baisu-tab-' + gid); } catch (e) { return; }
			if (!saved) { return; }
			var $btn = $cat.find('.site-tab[data-panel="' + saved + '"]');
			if (!$btn.length) { return; }
			$cat.find('.site-tab').removeClass('active');
			$btn.addClass('active');
			$cat.find('.site-panel').removeClass('active');
			$cat.find('#' + saved).addClass('active');
		});
	});
})();

/* ------------------------------------------------------------
 * 隐藏手势（2026-11）：侧栏「分组」标题连点 3 次 → 免密进入加密分组
 * 只对已在 /pwd/auto.php?k=密钥 授权过的设备生效，其它设备静默失败
 * ---------------------------------------------------------- */
(function () {
	var title = document.querySelector('.nav-section-title');
	if (!title) { return; }
	var hits = 0, timer = null;
	title.addEventListener('click', function () {
		hits++;
		clearTimeout(timer);
		timer = setTimeout(function () { hits = 0; }, 900);
		if (hits < 3) { return; }
		hits = 0;
		clearTimeout(timer);
		fetch('/pwd/auto.php', {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: 'action=unlock'
		}).then(function (r) {
			return r.ok ? r.json() : null;
		}).then(function (d) {
			if (d && d.ok) {
				title.style.transition = 'opacity .2s';
				title.style.opacity = '0.4';
				location.reload();
			}
		}).catch(function () {});
	});
})();

/* ------------------------------------------------------------
 * 横幅热区（2026-11）：把热区层定位到 object-fit:cover 之后
 * 图片的真实显示区域，手机/桌面任何屏幕都不会错位
 * ---------------------------------------------------------- */
(function () {
	function fitOne(area) {
		var img = area.querySelector('.banner-img');
		var layer = area.querySelector('.banner-hots');
		if (!img || !layer) { return; }
		var cw = area.clientWidth;
		var ch = area.clientHeight;
		if (!cw || !ch) { return; }
		var iw = img.naturalWidth || cw;
		var ih = img.naturalHeight || ch;
		var scale = Math.max(cw / iw, ch / ih);
		var w = iw * scale;
		var h = ih * scale;
		layer.style.width = w + 'px';
		layer.style.height = h + 'px';
		layer.style.left = ((cw - w) / 2) + 'px';
		layer.style.top = ((ch - h) / 2) + 'px';
	}

	function fitAll() {
		var areas = document.querySelectorAll('.banner-area');
		for (var i = 0; i < areas.length; i++) { fitOne(areas[i]); }
	}

	function bindImages() {
		var imgs = document.querySelectorAll('.banner-area .banner-img');
		for (var i = 0; i < imgs.length; i++) {
			if (imgs[i].complete) { continue; }
			imgs[i].addEventListener('load', fitAll);
			imgs[i].addEventListener('error', fitAll);
		}
		fitAll();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', bindImages);
	} else {
		bindImages();
	}
	window.addEventListener('load', fitAll);
	var _hsT = null;
	window.addEventListener('resize', function () {
		clearTimeout(_hsT);
		_hsT = setTimeout(fitAll, 120);
	});
})();

/* ------------------------------------------------------------
 * 夜间模式（2026-11）：桌面按钮夹在站内搜索与搜索引擎中间，
 * 手机端按钮在抽屉按钮左侧；选择缓存在 localStorage
 * ---------------------------------------------------------- */
(function () {
	var btns = document.querySelectorAll('.theme-toggle');
	if (!btns.length) { return; }

	function current() {
		return document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
	}

	function label(t) {
		var txt = t === 'dark' ? '切换到白天模式' : '切换到夜间模式';
		for (var i = 0; i < btns.length; i++) {
			btns[i].setAttribute('aria-label', txt);
			btns[i].setAttribute('title', txt);
		}
	}

	function apply(t) {
		if (t === 'dark') {
			document.documentElement.setAttribute('data-theme', 'dark');
		} else {
			document.documentElement.removeAttribute('data-theme');
		}
		label(t);
	}

	for (var i = 0; i < btns.length; i++) {
		btns[i].addEventListener('click', function () {
			var next = current() === 'dark' ? 'light' : 'dark';
			try { localStorage.setItem('baisu-theme', next); } catch (e) { }
			apply(next);
		});
	}

	// 多标签页/多窗口同步
	window.addEventListener('storage', function (e) {
		if (e.key === 'baisu-theme') { apply(e.newValue === 'dark' ? 'dark' : 'light'); }
	});

	apply(current());
})();
