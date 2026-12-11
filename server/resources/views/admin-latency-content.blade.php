{{-- 节点延迟界面（共享 partial）：独立页直接渲染，后台框架内由 admin.blade.php
     克隆 <template> 后调用 window.__shtongLatencyInit 嵌入右侧内容区。
     样式作用域在 .latency-admin 下并使用后台主题 CSS 变量，与同级页面一致。
     延迟来自客户端批量测速上报；连续 3 次失败的节点会被自动摘组，管理员可在此挂回。 --}}
@unless($script_only ?? false)
<style>
  .latency-admin { color: hsl(var(--foreground, 222.2 84% 4.9%)); font-family: inherit; }
  .latency-admin * { box-sizing: border-box; }
  .latency-admin .lat-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; margin-bottom: 16px; }
  .latency-admin h1 { font-size: 24px; font-weight: 700; letter-spacing: -0.02em; margin: 0 0 4px; }
  .latency-admin .muted { color: hsl(var(--muted-foreground, 215.4 16.3% 46.9%)); font-size: 14px; line-height: 1.6; }
  .latency-admin .card { background: hsl(var(--card, 0 0% 100%)); color: hsl(var(--card-foreground, 222.2 84% 4.9%)); border: 1px solid hsl(var(--border, 214.3 31.8% 91.4%)); border-radius: calc(var(--radius, 0.5rem) + 4px); padding: 20px; margin-bottom: 16px; box-shadow: 0 1px 2px rgba(16,24,40,.04); }
  .latency-admin .toolbar { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 14px; align-items: center; }
  .latency-admin label { font-size: 13px; font-weight: 600; }
  .latency-admin select { border: 1px solid hsl(var(--input, 214.3 31.8% 91.4%)); border-radius: var(--radius, 0.5rem); padding: 9px 12px; font: inherit; font-size: 14px; background: hsl(var(--background, 0 0% 100%)); color: inherit; }
  .latency-admin button, .latency-admin .back { border: 0; border-radius: var(--radius, 0.5rem); padding: 9px 16px; font: inherit; font-size: 14px; font-weight: 600; cursor: pointer; text-decoration: none; }
  .latency-admin button.primary { background: hsl(var(--primary, 222.2 47.4% 11.2%)); color: hsl(var(--primary-foreground, 210 40% 98%)); }
  .latency-admin button.secondary, .latency-admin .back { background: hsl(var(--secondary, 210 40% 96.1%)); color: hsl(var(--secondary-foreground, 222.2 47.4% 11.2%)); }
  .latency-admin button:disabled { opacity: .5; cursor: default; }
  .latency-admin .table-wrap { overflow-x: auto; margin-top: 14px; }
  .latency-admin table { width: 100%; border-collapse: collapse; font-size: 14px; }
  .latency-admin th, .latency-admin td { text-align: left; padding: 10px 9px; border-bottom: 1px solid hsl(var(--border, 214.3 31.8% 91.4%)); vertical-align: middle; }
  .latency-admin th { color: hsl(var(--muted-foreground, 215.4 16.3% 46.9%)); background: hsl(var(--muted, 210 40% 96.1%) / .5); white-space: nowrap; font-weight: 600; }
  .latency-admin .empty { color: hsl(var(--muted-foreground, 215.4 16.3% 46.9%)); padding: 16px 0 4px; font-size: 14px; }
  .latency-admin .badge { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 12px; font-weight: 600; background: hsl(var(--secondary, 210 40% 96.1%)); }
  .latency-admin .badge.bad { background: hsl(var(--destructive, 0 84.2% 60.2%) / .15); color: hsl(var(--destructive, 0 84.2% 60.2%)); }
  .latency-admin .badge.good { background: hsl(142 76% 36% / .15); color: hsl(142 76% 36%); }
  .latency-admin .note { margin-top: 10px; font-size: 13px; }
</style>
<div class="latency-admin" data-secure-path="{{ $secure_path }}"@unless($embedded ?? false) data-shtong-latency-auto-init="1"@endunless>
  <div class="lat-head">
    <div>
      <h1>节点延迟</h1>
      <div class="muted">客户端批量测速的上报结果与管理员手动测试结果。同一节点连续 3 次失败会被自动摘组（只摘组、不删节点），管理员可在此挂回；手动测试为服务端 TCP 建连 + TLS 握手探针，单次一个节点、10 秒上限。</div>
    </div>
    @unless($embedded ?? false)
    <a class="back" href="/{{ $secure_path }}">返回后台</a>
    @endunless
  </div>

  <section class="card">
    <div class="toolbar">
      <label>状态筛选</label>
      <select data-role="status-filter">
        <option value="">全部</option>
        <option value="ok">正常</option>
        <option value="timeout">超时</option>
        <option value="failed">失败</option>
        <option value="never">未测试</option>
        <option value="auto_removed">已自动摘组</option>
      </select>
      <label>来源筛选</label>
      <select data-role="source-filter">
        <option value="">全部来源</option>
        <option value="client">客户端上报</option>
        <option value="manual">手动测试</option>
      </select>
      <button class="primary" data-role="reload">刷新</button>
      <span class="muted" data-role="summary"></span>
    </div>
    <div class="note muted" data-role="message"></div>
    <div class="table-wrap">
      <table>
        <thead><tr><th>节点</th><th>类型</th><th>延迟</th><th>状态</th><th>来源</th><th>连续失败</th><th>最后测试时间</th><th>权限组</th><th>操作</th></tr></thead>
        <tbody data-role="rows"><tr><td colspan="9" class="empty">加载中</td></tr></tbody>
      </table>
    </div>
  </section>

  <section class="card">
    <h1 style="font-size:18px">测试记录（报表）</h1>
    <div class="muted">全部测试记录按时间倒序排列，含客户端上报与手动测试；手动测试失败会写明原因（超时 / 连接被拒绝 / TLS 握手失败等）。</div>
    <div class="toolbar">
      <label>节点</label>
      <select data-role="history-server"><option value="">全部节点</option></select>
      <label>来源</label>
      <select data-role="history-source">
        <option value="">全部来源</option>
        <option value="client">客户端上报</option>
        <option value="manual">手动测试</option>
      </select>
      <label>状态</label>
      <select data-role="history-status">
        <option value="">全部状态</option>
        <option value="ok">正常</option>
        <option value="timeout">超时</option>
        <option value="failed">失败</option>
      </select>
      <button class="primary" data-role="history-reload">查询</button>
      <span class="muted" data-role="history-summary"></span>
    </div>
    <div class="note muted" data-role="history-message"></div>
    <div class="table-wrap">
      <table>
        <thead><tr><th>测试时间</th><th>节点</th><th>来源</th><th>状态</th><th>延迟</th><th>详情</th></tr></thead>
        <tbody data-role="history-rows"><tr><td colspan="6" class="empty">加载中</td></tr></tbody>
      </table>
    </div>
    <div class="toolbar">
      <button class="secondary" data-role="history-prev">上一页</button>
      <button class="secondary" data-role="history-next">下一页</button>
      <span class="muted" data-role="history-page"></span>
    </div>
  </section>
</div>
@endunless
@unless($markup_only ?? false)
<script>
  window.__shtongLatencyInit = function (root) {
    if (!root || root.dataset.shtongLatencyReady) return;
    root.dataset.shtongLatencyReady = '1';
    var securePath = root.dataset.securePath || (window.settings && window.settings.secure_path) || '';
    function token() {
      // 根因（2026-12-11 节点测试 403）：管理端 SPA 登录后 token 存在
      // localStorage，键是 pinia 持久化前缀 + 键名全大写化后的
      // XBOARD_ACCESS_TOKEN，但值是 JSON {"value":"Bearer <hash>",...}。
      // 旧写法把整串 JSON 当 Authorization 发，Sanctum 认不出 → 每次
      // 403 {"message":"Unauthorized"}，前端又原样显示成“测试失败”。
      // 这里轮询全部可能键名与两种 storage，解析出 .value 并保证带
      // "Bearer " 前缀；过期条目跳过；兼容明文 token（与 AI/余额/订单
      // 脚本同一逻辑）。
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
      opts.headers = Object.assign({ 'Content-Type': 'application/json', 'Accept': 'application/json', 'Authorization': token() }, opts.headers || {});
      // 非 2xx 不再直接 r.json() 交给调用方原样显示后端文案（如 403
      // Unauthorized 会被误读成节点问题）；401/403 统一报登录过期。
      return fetch('/api/v2/' + securePath + path, opts).then(function (r) {
        return r.text().then(function (text) {
          var data = null;
          try { data = JSON.parse(text); } catch (e) { /* 非 JSON 响应 */ }
          if (r.ok && data) return data;
          var reason = (data && (data.message || data.error)) || text || ('HTTP ' + r.status);
          if (r.status === 401 || r.status === 403) reason = '未登录或登录已过期，请重新登录管理后台（HTTP ' + r.status + '）';
          return { status: 'fail', message: reason, errors: data && data.errors };
        });
      });
    }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
    function time(t) { return t ? new Date(t * 1000).toLocaleString() : '-'; }
    function statusLabel(s) {
      return { ok: '正常', timeout: '超时', failed: '失败', never: '未测试' }[s] || s;
    }
    function statusBadge(s) {
      var cls = s === 'ok' ? 'badge good' : (s === 'never' ? 'badge' : 'badge bad');
      return '<span class="' + cls + '">' + esc(statusLabel(s)) + '</span>';
    }
    function el(role) { return root.querySelector('[data-role="' + role + '"]'); }
    function sourceLabel(s) { return { manual: '手动测试', client: '客户端上报' }[s] || '-'; }
    var pendingMessage = null;

    function load() {
      var status = el('status-filter').value;
      var source = el('source-filter').value;
      var q = '/server/latency/list' + (status ? '?status=' + encodeURIComponent(status) : '');
      el('message').textContent = '';
      api(q).then(function (r) {
        if (r && r.status === 'fail') { el('message').textContent = r.message || '加载失败，请重试'; return; }
        var rows = r.data || [];
        fillHistoryServerSelect(rows);
        if (source) rows = rows.filter(function (row) { return (row.source || 'client') === source; });
        el('summary').textContent = '共 ' + rows.length + ' 个节点';
        el('rows').innerHTML = rows.map(function (row) {
          var groups = (row.groups || []).map(function (g) { return esc(g.name); }).join('、') || '-';
          var removed = row.auto_removed_at
            ? '<div class="muted">自动摘组于 ' + time(row.auto_removed_at) + '（' + esc(row.auto_removed_reason || '') + '）</div>'
            : '';
          var action = '<button class="secondary" data-test="' + row.server_id + '">测试</button>'
            + (row.auto_removed_at
              ? ' <button class="secondary" data-restore="' + row.server_id + '">挂回</button>'
              : '');
          return '<tr><td>' + esc(row.name) + '<div class="muted">' + esc(row.host) + ':' + esc(row.port) + '</div>' + removed + '</td>'
            + '<td>' + esc(row.type) + '</td>'
            + '<td>' + (row.delay_ms == null ? '-' : row.delay_ms + ' ms') + '</td>'
            + '<td>' + statusBadge(row.status) + '</td>'
            + '<td>' + esc(sourceLabel(row.source)) + '</td>'
            + '<td>' + (row.consecutive_failures || 0) + '</td>'
            + '<td>' + time(row.tested_at) + '</td>'
            + '<td>' + groups + '</td>'
            + '<td>' + action + '</td></tr>';
        }).join('') || '<tr><td colspan="9" class="empty">暂无节点</td></tr>';
        root.querySelectorAll('[data-restore]').forEach(function (btn) {
          btn.onclick = function () { restore(btn); };
        });
        root.querySelectorAll('[data-test]').forEach(function (btn) {
          btn.onclick = function () { testNode(btn); };
        });
        if (pendingMessage) { el('message').textContent = pendingMessage; pendingMessage = null; }
      }).catch(function () { el('message').textContent = '加载失败，请重试'; });
    }

    // 单个节点手动测试：服务端 TCP 建连 + TLS 握手（按协议），10 秒上限。
    function testNode(btn) {
      var id = Number(btn.dataset.test);
      btn.disabled = true;
      btn.textContent = '测试中…';
      el('message').textContent = '正在测试节点 ' + id + '（服务端连通性测试，10 秒内出结果）…';
      api('/server/latency/test', { method: 'POST', body: JSON.stringify({ server_id: id }) }).then(function (r) {
        if (r && r.status === 'success' && r.data) {
          var d = r.data;
          var outcome = d.status === 'ok'
            ? '正常（' + d.delay_ms + ' ms）'
            : ({ timeout: '超时', failed: '失败' }[d.status] || d.status);
          pendingMessage = '节点 ' + id + ' 测试完成：' + outcome + ' · ' + (d.detail || '');
          load();
          loadHistory(1);
        } else {
          el('message').textContent = '节点 ' + id + ' 测试失败：' + ((r && r.message) || '未知错误');
          btn.disabled = false;
          btn.textContent = '测试';
        }
      }).catch(function () {
        el('message').textContent = '节点 ' + id + ' 测试失败：网络错误，请重试';
        btn.disabled = false;
        btn.textContent = '测试';
      });
    }

    var historyPage = 1;

    function fillHistoryServerSelect(rows) {
      var sel = el('history-server');
      var current = sel.value;
      var seen = {};
      var options = '<option value="">全部节点</option>';
      rows.forEach(function (row) {
        if (seen[row.server_id]) return;
        seen[row.server_id] = true;
        options += '<option value="' + row.server_id + '">' + esc(row.name) + '（#' + row.server_id + '）</option>';
      });
      sel.innerHTML = options;
      sel.value = current;
    }

    function loadHistory(page) {
      historyPage = page || 1;
      var serverId = el('history-server').value;
      var source = el('history-source').value;
      var status = el('history-status').value;
      var q = '/server/latency/history?page=' + historyPage + '&per_page=20'
        + (serverId ? '&server_id=' + encodeURIComponent(serverId) : '')
        + (source ? '&source=' + encodeURIComponent(source) : '')
        + (status ? '&status=' + encodeURIComponent(status) : '');
      el('history-message').textContent = '';
      api(q).then(function (r) {
        var payload = (r && r.data) || {};
        var rows = payload.data || [];
        el('history-summary').textContent = '共 ' + (payload.total || 0) + ' 条记录';
        el('history-page').textContent = '第 ' + (payload.current_page || 1) + ' / ' + (payload.last_page || 1) + ' 页';
        el('history-rows').innerHTML = rows.map(function (row) {
          return '<tr><td>' + time(row.tested_at) + '</td>'
            + '<td>' + esc(row.server_name || ('#' + row.server_id)) + '<div class="muted">' + esc(row.server_type || '') + '</div></td>'
            + '<td>' + esc(sourceLabel(row.source)) + '</td>'
            + '<td>' + statusBadge(row.status) + '</td>'
            + '<td>' + (row.delay_ms == null ? '-' : row.delay_ms + ' ms') + '</td>'
            + '<td>' + esc(row.detail || '-') + '</td></tr>';
        }).join('') || '<tr><td colspan="6" class="empty">暂无测试记录</td></tr>';
      }).catch(function () { el('history-message').textContent = '测试记录加载失败，请重试'; });
    }

    function restore(btn) {
      var id = Number(btn.dataset.restore);
      var rows = [];
      var groupIds = null;
      api('/server/latency/list?status=auto_removed').then(function (r) {
        rows = r.data || [];
        var row = null;
        rows.forEach(function (item) { if (item.server_id === id) row = item; });
        groupIds = row && row.removed_group_ids ? row.removed_group_ids : null;
        if (!groupIds || !groupIds.length) {
          var input = window.prompt('该节点摘组前无权限组记录，请输入要挂回的权限组 ID（多个用英文逗号分隔）：', '');
          if (!input) return;
          groupIds = input.split(',').map(function (v) { return Number(v.trim()); }).filter(function (v) { return v > 0; });
          if (!groupIds.length) return;
        }
        btn.disabled = true;
        return api('/server/latency/restore', { method: 'POST', body: JSON.stringify({ server_id: id, group_ids: groupIds }) }).then(function (r) {
          if (r.status === 'success') {
            el('message').textContent = '已挂回权限组';
            load();
          } else {
            el('message').textContent = '挂回失败：' + (r.message || '未知错误');
            btn.disabled = false;
          }
        });
      }).catch(function () { el('message').textContent = '挂回失败，请重试'; });
    }

    el('reload').onclick = load;
    el('status-filter').onchange = load;
    el('source-filter').onchange = load;
    el('history-reload').onclick = function () { loadHistory(1); };
    el('history-source').onchange = function () { loadHistory(1); };
    el('history-status').onchange = function () { loadHistory(1); };
    el('history-server').onchange = function () { loadHistory(1); };
    el('history-prev').onclick = function () { if (historyPage > 1) loadHistory(historyPage - 1); };
    el('history-next').onclick = function () { loadHistory(historyPage + 1); };
    load();
    loadHistory(1);
  };
  document.querySelectorAll('[data-shtong-latency-auto-init]').forEach(function (el) { window.__shtongLatencyInit(el); });
</script>
@endunless
