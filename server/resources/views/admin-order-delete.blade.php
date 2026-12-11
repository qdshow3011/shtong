{{-- 订单管理“明细删除”增强脚本：管理前端为编译资产、无源码，故在壳页面以 DOM 注入方式
     给原生订单管理页（#/finance/order）补删除入口：
     1）列表每行订单号旁加“删除”按钮；2）订单明细弹窗（订单信息）底部加“删除订单”按钮。
     后端接口 POST /api/v2/{secure_path}/order/destroy（OrderController::destroy），
     只删除 v2_order 单行记录，不回滚余额、不取消套餐、不删用户/流水；审计由 log 中间件自动记。
     仅在订单管理页生效；SPA 重渲染后由 MutationObserver 补挂，不重复挂载。
     2026-12-11 根因修复：登录态在 localStorage 里是 JSON {"value":"Bearer <hash>",...}，
     旧 token() 把整串 JSON 当 Authorization 发，Sanctum 认不出 → 每次 403，
     前端又只显示“删除失败”。现解析 .value 并补 Bearer 前缀；api() 不再对非 JSON
     响应直接抛错，改为返回真实原因。另：订单映射改为翻页拉全量，截断撞号不挂按钮。 --}}
<script>
  (function () {
    var ORDER_HASH = '#/finance/order';
    var BTN_ATTR = 'data-shtong-order-delete';
    var orderMap = {};
    var mapLoaded = false;
    var mapLoading = null;

    function securePath() {
      return (window.settings && window.settings.secure_path) || '';
    }
    function token() {
      // 管理端 SPA 登录时把 token 存进 sessionStorage，键是 pinia 持久化前缀 + 键名：
      //   Xboard_access_token = {"value":"Bearer <hash>","time":...,"expire":...}（3 天过期）
      // 旧写法只读根本不存在的 XBOARD_ACCESS_TOKEN，读不到 token 就发空
      // Authorization，后端一律 403。这里轮询全部可能键名与两种 storage，
      // 解析出 .value 并保证带 "Bearer " 前缀；过期条目跳过；兼容明文 token。
      var keys = ['Xboard_access_token', 'XBOARD_ACCESS_TOKEN', 'xboard_access_token', 'access_token'];
      var stores = [sessionStorage, localStorage];
      for (var i = 0; i < stores.length; i++) {
        for (var j = 0; j < keys.length; j++) {
          try {
            var raw = stores[i].getItem(keys[j]);
            if (!raw) continue;
            try {
              var parsed = JSON.parse(raw);
              if (parsed && parsed.expire) {
                var exp = Number(parsed.expire);
                if (exp) { if (exp < 1e12) exp *= 1000; if (exp <= Date.now()) continue; }
              }
              var value = parsed && (parsed.value || parsed.auth_data || parsed.token);
              if (value) return withBearer(value);
              if (typeof parsed === 'string' && parsed) return withBearer(parsed);
            } catch (e) {
              return withBearer(raw);
            }
          } catch (e) {}
        }
      }
      return '';
    }
    function withBearer(val) {
      val = (val || '').trim();
      if (val && val.indexOf('Bearer ') !== 0) val = 'Bearer ' + val;
      return val;
    }
    function api(path, body) {
      return fetch('/api/v2/' + securePath() + path, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Authorization': token() },
        body: JSON.stringify(body || {})
      }).then(function (r) {
        // 非 2xx / 非 JSON（如 403 Unauthorized、500 HTML）不再直接 r.json() 抛错，
        // 而是返回带真实原因的 fail 对象，让调用方显示真正原因。
        return r.text().then(function (text) {
          var data = null;
          try { data = JSON.parse(text); } catch (e) { /* 非 JSON 响应 */ }
          if (r.ok && data) return data;
          var reason = (data && (data.message || data.error)) || text || ('HTTP ' + r.status);
          if (r.status === 401 || r.status === 403) reason = '未登录或登录已过期，请重新登录管理后台（HTTP ' + r.status + '）';
          return { status: 'fail', message: reason };
        });
      });
    }
    function yuan(cents) { return '¥' + ((cents || 0) / 100).toFixed(2); }
    function trunc(no) { return no && no.length > 6 ? no.slice(0, 3) + '...' + no.slice(-3) : (no || ''); }
    function isOrderPage() { return (window.location.hash || '').indexOf(ORDER_HASH) === 0; }

    var orderCollisions = {};
    function loadOrderMap() {
      if (mapLoaded) return Promise.resolve();
      if (mapLoading) return mapLoading;
      // 原先只拉第 1 页（100 条），第 100 条以后的订单没有删除按钮；
      // 现按 total 翻页拉全量。fetch 返回 {total, last_page, data:[...]}。
      var page = 1;
      function loadPage() {
        return api('/order/fetch', { pageSize: 100, current: page }).then(function (r) {
          var list = (r && r.data) || [];
          list.forEach(function (o) {
            var key = trunc(o.trade_no);
            if (orderMap[key]) { orderCollisions[key] = true; } // 截断撞号：宁可不挂按钮，也不删错单
            else { orderMap[key] = o; }
          });
          var last = (r && r.last_page) || 1;
          if (page < last) { page++; return loadPage(); }
          mapLoaded = true;
        });
      }
      mapLoading = loadPage().catch(function () { mapLoading = null; });
      return mapLoading;
    }

    function fixTotal(delta) {
      try {
        var els = document.querySelectorAll('#content *');
        for (var i = 0; i < els.length; i++) {
          var el = els[i];
          if (el.children.length === 0 && /共\s*\d+\s*条/.test(el.textContent || '')) {
            el.textContent = el.textContent.replace(/共\s*(\d+)\s*条/, function (m, n) {
              return '共 ' + Math.max(0, parseInt(n, 10) + delta) + ' 条';
            });
          }
        }
      } catch (e) {}
    }

    function doDelete(order, after) {
      var msg = '确定要删除该订单吗？删除后无法恢复。\n\n订单号：' + order.trade_no
        + '\n金额：' + yuan(order.total_amount)
        + '\n\n仅删除订单明细记录，不影响用户余额、已开通套餐和余额流水。';
      if (!window.confirm(msg)) return;
      api('/order/destroy', { trade_no: order.trade_no }).then(function (r) {
        if (r && r.status === 'success') {
          alert('订单已删除：' + order.trade_no);
          if (after) after();
          fixTotal(-1);
        } else {
          alert('删除失败：' + ((r && r.message) || '未知错误'));
        }
      }).catch(function () { alert('删除失败：网络错误'); });
    }

    function makeRowButton(order, row) {
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.setAttribute(BTN_ATTR, 'row');
      btn.textContent = '删除';
      btn.title = '删除该订单明细（仅删订单记录）';
      btn.style.cssText = 'color:#dc2626;border:1px solid #fca5a5;background:#fff;border-radius:6px;padding:2px 8px;font-size:12px;line-height:1.6;cursor:pointer;margin-left:6px;white-space:nowrap;';
      btn.addEventListener('click', function (ev) {
        ev.preventDefault();
        ev.stopPropagation();
        doDelete(order, function () { if (row && row.parentNode) row.parentNode.removeChild(row); });
      });
      return btn;
    }

    function scanRows() {
      if (!isOrderPage()) return;
      var rows = document.querySelectorAll('#content table tbody tr');
      if (!rows.length) return;
      loadOrderMap().then(function () {
        rows.forEach(function (row) {
          if (row.querySelector('[' + BTN_ATTR + '="row"]')) return;
          var mono = null;
          row.querySelectorAll('span.font-mono').forEach(function (sp) {
            if (/^[A-Za-z0-9]{3}\.\.\.[A-Za-z0-9]{3}$/.test((sp.textContent || '').trim())) mono = sp;
          });
          if (!mono) return;
          var order = orderMap[(mono.textContent || '').trim()];
          if (!order || orderCollisions[(mono.textContent || '').trim()]) return; // 撞号不挂按钮，防删错单
          var cell = mono.closest('td') || mono.parentNode;
          var anchor = mono.closest('div');
          if (anchor && anchor.parentNode === cell) cell = anchor;
          (cell || row).appendChild(makeRowButton(order, row));
        });
      });
    }

    function closeDialog(dialog) {
      var closer = dialog.querySelector('button[aria-label="Close"]');
      if (!closer) {
        var btns = dialog.querySelectorAll('button');
        for (var i = 0; i < btns.length; i++) {
          if ((btns[i].textContent || '').trim() === 'Close') { closer = btns[i]; break; }
        }
      }
      if (closer) { closer.click(); return; }
      document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true }));
    }

    function scanDialog() {
      if (!isOrderPage()) return;
      var dialogs = document.querySelectorAll('[role="dialog"]');
      dialogs.forEach(function (dialog) {
        if (dialog.querySelector('[' + BTN_ATTR + '="dialog"]')) return;
        var text = dialog.textContent || '';
        if (text.indexOf('订单信息') === -1) return;
        var m = text.match(/订单号：\s*([A-Za-z0-9][A-Za-z0-9-]*)/);
        if (!m) return;
        var tradeNo = m[1];
        loadOrderMap().then(function () {
          if (dialog.querySelector('[' + BTN_ATTR + '="dialog"]')) return;
          var order = orderMap[trunc(tradeNo)] || { trade_no: tradeNo, total_amount: 0 };
          var footer = document.createElement('div');
          footer.style.cssText = 'margin-top:16px;padding-top:12px;border-top:1px solid hsl(var(--border, 214.3 31.8% 91.4%));display:flex;justify-content:flex-end;';
          var btn = document.createElement('button');
          btn.type = 'button';
          btn.setAttribute(BTN_ATTR, 'dialog');
          btn.textContent = '删除订单';
          btn.title = '删除该订单明细（仅删订单记录，不可恢复）';
          btn.style.cssText = 'background:#dc2626;color:#fff;border:0;border-radius:6px;padding:8px 16px;font-size:14px;font-weight:600;cursor:pointer;';
          btn.addEventListener('click', function (ev) {
            ev.preventDefault();
            ev.stopPropagation();
            doDelete(order, function () {
              closeDialog(dialog);
              var rows = document.querySelectorAll('#content table tbody tr');
              rows.forEach(function (row) {
                if ((row.textContent || '').indexOf(trunc(tradeNo)) !== -1) {
                  if (row.parentNode) row.parentNode.removeChild(row);
                }
              });
            });
          });
          footer.appendChild(btn);
          dialog.appendChild(footer);
        });
      });
    }

    var scheduled = false;
    function schedule() {
      if (scheduled) return;
      scheduled = true;
      requestAnimationFrame(function () {
        scheduled = false;
        if (!isOrderPage()) return;
        scanRows();
        scanDialog();
      });
    }

    window.addEventListener('hashchange', schedule);
    if (window.MutationObserver) {
      new MutationObserver(schedule).observe(document.documentElement, { childList: true, subtree: true });
    }
    schedule();
  })();
</script>
