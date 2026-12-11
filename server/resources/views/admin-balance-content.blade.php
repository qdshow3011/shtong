{{-- 余额管理界面（共享 partial）：独立页直接渲染，后台框架内由 admin.blade.php
     克隆 <template> 后调用 window.__shtongBalanceInit 嵌入右侧内容区。
     样式作用域在 .balance-admin 下并使用后台主题 CSS 变量，与同级页面一致。 --}}
@unless($script_only ?? false)
<style>
  .balance-admin { color: hsl(var(--foreground, 222.2 84% 4.9%)); font-family: inherit; }
  .balance-admin * { box-sizing: border-box; }
  .balance-admin .balance-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; margin-bottom: 16px; }
  .balance-admin h1 { font-size: 24px; font-weight: 700; letter-spacing: -0.02em; margin: 0 0 4px; }
  .balance-admin h2 { font-size: 16px; font-weight: 600; margin: 0; }
  .balance-admin .muted { color: hsl(var(--muted-foreground, 215.4 16.3% 46.9%)); font-size: 14px; line-height: 1.6; }
  .balance-admin .card { background: hsl(var(--card, 0 0% 100%)); color: hsl(var(--card-foreground, 222.2 84% 4.9%)); border: 1px solid hsl(var(--border, 214.3 31.8% 91.4%)); border-radius: calc(var(--radius, 0.5rem) + 4px); padding: 20px; margin-bottom: 16px; box-shadow: 0 1px 2px rgba(16,24,40,.04); }
  .balance-admin .card-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
  .balance-admin .toolbar { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 14px; }
  .balance-admin input, .balance-admin select { border: 1px solid hsl(var(--input, 214.3 31.8% 91.4%)); border-radius: var(--radius, 0.5rem); padding: 9px 12px; font: inherit; font-size: 14px; background: hsl(var(--background, 0 0% 100%)); color: inherit; }
  .balance-admin input:focus, .balance-admin select:focus { outline: 2px solid hsl(var(--ring, 222.2 84% 4.9%) / .35); outline-offset: 1px; }
  .balance-admin button, .balance-admin .back { border: 0; border-radius: var(--radius, 0.5rem); padding: 9px 16px; font: inherit; font-size: 14px; font-weight: 600; cursor: pointer; text-decoration: none; }
  .balance-admin button.primary { background: hsl(var(--primary, 222.2 47.4% 11.2%)); color: hsl(var(--primary-foreground, 210 40% 98%)); }
  .balance-admin button.secondary, .balance-admin .back { background: hsl(var(--secondary, 210 40% 96.1%)); color: hsl(var(--secondary-foreground, 222.2 47.4% 11.2%)); }
  .balance-admin .table-wrap { overflow-x: auto; margin-top: 14px; }
  .balance-admin table { width: 100%; border-collapse: collapse; font-size: 14px; }
  .balance-admin th, .balance-admin td { text-align: left; padding: 10px 9px; border-bottom: 1px solid hsl(var(--border, 214.3 31.8% 91.4%)); vertical-align: middle; }
  .balance-admin th { color: hsl(var(--muted-foreground, 215.4 16.3% 46.9%)); background: hsl(var(--muted, 210 40% 96.1%) / .5); white-space: nowrap; font-weight: 600; }
  .balance-admin td input { padding: 7px 10px; }
  .balance-admin .empty { color: hsl(var(--muted-foreground, 215.4 16.3% 46.9%)); padding: 16px 0 4px; font-size: 14px; }
  @media (max-width: 760px) { .balance-admin .balance-head { flex-direction: column; } }
</style>
<div class="balance-admin" data-secure-path="{{ $secure_path }}"@unless($embedded ?? false) data-shtong-balance-auto-init="1"@endunless>
  <div class="balance-head">
    <div>
      <h1>余额管理</h1>
      <div class="muted">查看用户余额、手动增减余额，查询充值订单与余额流水（含扣款记录）。</div>
    </div>
    @unless($embedded ?? false)
    <a class="back" href="/{{ $secure_path }}">返回后台</a>
    @endunless
  </div>

  <section class="card">
    <div class="card-head"><h2>用户余额</h2></div>
    <div class="toolbar">
      <input data-role="kw" placeholder="搜索邮箱或用户ID">
      <button class="primary" data-role="load-users">查询用户余额</button>
    </div>
    <div class="table-wrap"><table>
      <thead><tr><th>ID</th><th>邮箱</th><th>余额</th><th>佣金余额</th><th>手动增减（元，正加负减）</th><th>备注</th><th></th></tr></thead>
      <tbody data-role="users"></tbody>
    </table></div>
  </section>

  <section class="card">
    <div class="card-head"><h2>充值订单</h2><button class="secondary" data-role="load-recharge">刷新</button></div>
    <div class="table-wrap"><table>
      <thead><tr><th>订单号</th><th>用户</th><th>金额</th><th>状态</th><th>创建时间</th></tr></thead>
      <tbody data-role="recharge"></tbody>
    </table></div>
  </section>

  <section class="card">
    <div class="card-head"><h2>余额流水（含扣款记录）</h2>
      <span>
        <select data-role="log-type"><option value="">全部类型</option><option value="recharge">充值</option><option value="purchase">余额扣款</option><option value="refund">退款</option><option value="admin_adjust">手动调整</option></select>
        <button class="secondary" data-role="load-logs">刷新</button>
      </span>
    </div>
    <div class="table-wrap"><table>
      <thead><tr><th>用户</th><th>类型</th><th>金额</th><th>变动后余额</th><th>订单号</th><th>备注</th><th>时间</th></tr></thead>
      <tbody data-role="logs"></tbody>
    </table></div>
  </section>
</div>
@endunless
@unless($markup_only ?? false)
<script>
  window.__shtongBalanceInit = function (root) {
    if (!root || root.dataset.shtongBalanceReady) return;
    root.dataset.shtongBalanceReady = '1';
    var securePath = root.dataset.securePath || (window.settings && window.settings.secure_path) || '';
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
    function api(path, opts) {
      opts = opts || {};
      opts.headers = Object.assign({ 'Content-Type': 'application/json', 'Authorization': token() }, opts.headers || {});
      // 非 2xx / 非 JSON（如 403 Unauthorized、500 HTML）不再直接 r.json() 抛错，
      // 而是返回带真实原因的 fail 对象，让调用方显示真正原因。
      return fetch('/api/v2/' + securePath + path, opts).then(function (r) {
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
    function yuan(c) { return '¥' + (c / 100).toFixed(2); }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
    function time(t) { return t ? new Date(t * 1000).toLocaleString() : '-'; }
    function el(role) { return root.querySelector('[data-role="' + role + '"]'); }
    function loadUsers() {
      api('/balance/users?keyword=' + encodeURIComponent(el('kw').value)).then(function (r) {
        if (r && r.status === 'fail') { el('users').innerHTML = '<tr><td colspan="7" class="empty">' + esc(r.message) + '</td></tr>'; return; }
        el('users').innerHTML = (r.data || []).map(function (u) {
          return '<tr><td>' + u.id + '</td><td>' + esc(u.email) + '</td><td>' + yuan(u.balance) + '</td><td>' + yuan(u.commission_balance) + '</td>'
            + '<td><input data-amt="' + u.id + '" type="number" step="0.01" style="width:110px"></td>'
            + '<td><input data-rmk="' + u.id + '" placeholder="备注" style="width:140px"></td>'
            + '<td><button class="primary" data-adjust="' + u.id + '">调整</button></td></tr>';
        }).join('') || '<tr><td colspan="7" class="empty">暂无用户</td></tr>';
        root.querySelectorAll('[data-adjust]').forEach(function (btn) {
          btn.onclick = function () { adjust(+btn.dataset.adjust); };
        });
      }).catch(function () {});
    }
    function adjust(id) {
      var amtInput = root.querySelector('[data-amt="' + id + '"]');
      var rmkInput = root.querySelector('[data-rmk="' + id + '"]');
      var amt = Math.round(parseFloat(amtInput.value) * 100);
      if (!amt) { alert('请输入金额'); return; }
      api('/balance/adjust', { method: 'POST', body: JSON.stringify({ user_id: id, amount: amt, remark: rmkInput.value }) })
        .then(function (r) { alert(r.message || '完成'); loadUsers(); loadLogs(); });
    }
    function loadRecharge() {
      api('/balance/recharge-orders').then(function (r) {
        if (r && r.status === 'fail') { el('recharge').innerHTML = '<tr><td colspan="5" class="empty">' + esc(r.message) + '</td></tr>'; return; }
        el('recharge').innerHTML = (r.data || []).map(function (o) {
          return '<tr><td>' + esc(o.trade_no) + '</td><td>' + esc(o.email || o.user_id) + '</td><td>' + yuan(o.amount) + '</td><td>' + (['待支付', '已到账', '已取消'][o.status] || o.status) + '</td><td>' + time(o.created_at) + '</td></tr>';
        }).join('') || '<tr><td colspan="5" class="empty">暂无充值订单</td></tr>';
      }).catch(function () {});
    }
    function loadLogs() {
      api('/balance/logs?type=' + encodeURIComponent(el('log-type').value)).then(function (r) {
        if (r && r.status === 'fail') { el('logs').innerHTML = '<tr><td colspan="7" class="empty">' + esc(r.message) + '</td></tr>'; return; }
        el('logs').innerHTML = (r.data || []).map(function (l) {
          return '<tr><td>' + esc(l.email || l.user_id) + '</td><td>' + esc(l.type) + '</td><td>' + (l.amount > 0 ? '+' : '') + yuan(l.amount) + '</td><td>' + yuan(l.balance_after) + '</td><td>' + esc(l.trade_no || '-') + '</td><td>' + esc(l.remark || '') + '</td><td>' + time(l.created_at) + '</td></tr>';
        }).join('') || '<tr><td colspan="7" class="empty">暂无流水</td></tr>';
      }).catch(function () {});
    }
    el('load-users').onclick = loadUsers;
    el('load-recharge').onclick = loadRecharge;
    el('load-logs').onclick = loadLogs;
    loadUsers(); loadRecharge(); loadLogs();
  };
  document.querySelectorAll('[data-shtong-balance-auto-init]').forEach(function (el) { window.__shtongBalanceInit(el); });
</script>
@endunless
