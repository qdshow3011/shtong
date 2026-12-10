{{-- AI系统配置界面（共享 partial）：独立页直接渲染，后台框架内由 admin.blade.php
     克隆 <template> 后调用 window.__shtongAiInit 嵌入右侧内容区。
     样式作用域在 .ai-admin 下并使用后台主题 CSS 变量，与同级页面一致。
     每项配置以 AI 为前缀；密钥只显示是否已配置，绝不回显。 --}}
@unless($script_only ?? false)
<style>
  .ai-admin { color: hsl(var(--foreground, 222.2 84% 4.9%)); font-family: inherit; }
  .ai-admin * { box-sizing: border-box; }
  .ai-admin .ai-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; margin-bottom: 16px; }
  .ai-admin h1 { font-size: 24px; font-weight: 700; letter-spacing: -0.02em; margin: 0 0 4px; }
  .ai-admin h2 { font-size: 16px; font-weight: 600; margin: 0; }
  .ai-admin h3 { font-size: 14px; font-weight: 600; margin: 14px 0 0; }
  .ai-admin .muted { color: hsl(var(--muted-foreground, 215.4 16.3% 46.9%)); font-size: 14px; line-height: 1.6; }
  .ai-admin .card { background: hsl(var(--card, 0 0% 100%)); color: hsl(var(--card-foreground, 222.2 84% 4.9%)); border: 1px solid hsl(var(--border, 214.3 31.8% 91.4%)); border-radius: calc(var(--radius, 0.5rem) + 4px); padding: 20px; margin-bottom: 16px; box-shadow: 0 1px 2px rgba(16,24,40,.04); }
  .ai-admin .card-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
  .ai-admin .toolbar { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 14px; align-items: center; }
  .ai-admin .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 12px; margin-top: 14px; }
  .ai-admin label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px; }
  .ai-admin input, .ai-admin select { border: 1px solid hsl(var(--input, 214.3 31.8% 91.4%)); border-radius: var(--radius, 0.5rem); padding: 9px 12px; font: inherit; font-size: 14px; background: hsl(var(--background, 0 0% 100%)); color: inherit; width: 100%; }
  .ai-admin .toolbar input { width: auto; }
  .ai-admin input:focus, .ai-admin select:focus { outline: 2px solid hsl(var(--ring, 222.2 84% 4.9%) / .35); outline-offset: 1px; }
  .ai-admin button, .ai-admin .back { border: 0; border-radius: var(--radius, 0.5rem); padding: 9px 16px; font: inherit; font-size: 14px; font-weight: 600; cursor: pointer; text-decoration: none; }
  .ai-admin button.primary { background: hsl(var(--primary, 222.2 47.4% 11.2%)); color: hsl(var(--primary-foreground, 210 40% 98%)); }
  .ai-admin button.secondary, .ai-admin .back { background: hsl(var(--secondary, 210 40% 96.1%)); color: hsl(var(--secondary-foreground, 222.2 47.4% 11.2%)); }
  .ai-admin .table-wrap { overflow-x: auto; margin-top: 14px; }
  .ai-admin table { width: 100%; border-collapse: collapse; font-size: 14px; }
  .ai-admin th, .ai-admin td { text-align: left; padding: 10px 9px; border-bottom: 1px solid hsl(var(--border, 214.3 31.8% 91.4%)); vertical-align: middle; }
  .ai-admin th { color: hsl(var(--muted-foreground, 215.4 16.3% 46.9%)); background: hsl(var(--muted, 210 40% 96.1%) / .5); white-space: nowrap; font-weight: 600; }
  .ai-admin .empty { color: hsl(var(--muted-foreground, 215.4 16.3% 46.9%)); padding: 16px 0 4px; font-size: 14px; }
  .ai-admin .badge { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 12px; font-weight: 600; background: hsl(var(--secondary, 210 40% 96.1%)); }
  @media (max-width: 760px) { .ai-admin .ai-head { flex-direction: column; } }
</style>
<div class="ai-admin" data-secure-path="{{ $secure_path }}"@unless($embedded ?? false) data-shtong-ai-auto-init="1"@endunless>
  <div class="ai-head">
    <div>
      <h1>AI系统配置</h1>
      <div class="muted">AI上游渠道、AI模型目录、AI用户额度、AI用量统计与AI调用日志。AI密钥只走服务器环境变量，本页只显示是否已配置。</div>
    </div>
    @unless($embedded ?? false)
    <a class="back" href="/{{ $secure_path }}">返回后台</a>
    @endunless
  </div>

  <section class="card">
    <div class="card-head"><h2>AI上游渠道</h2><span class="badge" data-role="key-status">AI密钥状态加载中</span></div>
    <div class="grid">
      <div><label>AI上游 Base URL（OpenRouter）</label><input data-cfg="openrouter_base_url"></div>
      <div><label>AI接口 Base URL（对外）</label><input data-cfg="base_url"></div>
      <div><label>AI人民币结算汇率（元/credit）</label><input data-cfg="cny_per_credit" type="number" step="0.01" min="0.01" max="100"></div>
      <div><label>AI全站月上限（人民币分，0=不限）</label><input data-cfg="monthly_cap_cents" type="number" step="1" min="0"></div>
      <div><label>AI默认预留（人民币分）</label><input data-cfg="default_reserve_cents" type="number" step="1" min="0"></div>
      <div><label>AI默认最大输出（tokens）</label><input data-cfg="default_max_output_tokens" type="number" step="1" min="1"></div>
      <div><label>AI别名 besthubs/fast</label><input data-alias="besthubs/fast"></div>
      <div><label>AI别名 besthubs/balanced</label><input data-alias="besthubs/balanced"></div>
      <div><label>AI别名 besthubs/coding</label><input data-alias="besthubs/coding"></div>
      <div><label>AI别名 besthubs/flagship</label><input data-alias="besthubs/flagship"></div>
    </div>
    <div class="toolbar"><button class="primary" data-role="save-config">保存AI配置</button><span class="muted">AI密钥不在此保存，请在服务器环境变量 OPENROUTER_API_KEY 中配置。</span></div>
  </section>

  <section class="card">
    <div class="card-head"><h2>AI模型目录</h2><span><button class="secondary" data-role="sync-models">同步AI模型</button> <button class="secondary" data-role="load-models">刷新</button></span></div>
    <div data-role="models"></div>
  </section>

  <section class="card">
    <div class="card-head"><h2>AI用户额度</h2></div>
    <div class="toolbar">
      <input data-role="quota-user-id" type="number" placeholder="用户ID" style="width:130px">
      <button class="primary" data-role="load-overview">查询AI额度</button>
      <input data-role="quota-delta" type="number" step="0.01" placeholder="增减金额（元）" style="width:160px">
      <button class="secondary" data-role="adjust-quota">增减AI额度</button>
    </div>
    <div class="muted" data-role="overview" style="margin-top:12px"></div>
  </section>

  <section class="card">
    <div class="card-head"><h2>AI用量统计</h2><button class="secondary" data-role="load-summary">刷新</button></div>
    <div class="muted" data-role="summary-total" style="margin-top:12px"></div>
    <h3>AI按模型</h3>
    <div class="table-wrap"><table><thead><tr><th>AI模型</th><th>请求</th><th>费用</th><th>输入tokens</th><th>输出tokens</th></tr></thead><tbody data-role="summary-models"></tbody></table></div>
    <h3>AI按用户</h3>
    <div class="table-wrap"><table><thead><tr><th>用户ID</th><th>请求</th><th>费用</th></tr></thead><tbody data-role="summary-users"></tbody></table></div>
  </section>

  <section class="card">
    <div class="card-head"><h2>AI调用日志</h2>
      <span class="toolbar" style="margin-top:0">
        <input data-role="log-user-id" type="number" placeholder="用户ID（可选）" style="width:140px">
        <button class="secondary" data-role="load-logs">刷新</button>
        <button class="secondary" data-role="logs-prev">上一页</button>
        <button class="secondary" data-role="logs-next">下一页</button>
        <span class="muted" data-role="logs-page"></span>
      </span>
    </div>
    <div class="table-wrap"><table>
      <thead><tr><th>ID</th><th>用户</th><th>AI模型</th><th>接口</th><th>tokens（入/出）</th><th>费用</th><th>状态</th><th>时间</th></tr></thead>
      <tbody data-role="logs"></tbody>
    </table></div>
  </section>
</div>
@endunless
@unless($markup_only ?? false)
<script>
  window.__shtongAiInit = function (root) {
    if (!root || root.dataset.shtongAiReady) return;
    root.dataset.shtongAiReady = '1';
    var securePath = root.dataset.securePath || (window.settings && window.settings.secure_path) || '';
    var logPage = 1, logLastPage = 1;
    function token() { return localStorage.getItem('XBOARD_ACCESS_TOKEN') || sessionStorage.getItem('XBOARD_ACCESS_TOKEN') || ''; }
    function api(path, opts) {
      opts = opts || {};
      opts.headers = Object.assign({ 'Content-Type': 'application/json', 'Authorization': token() }, opts.headers || {});
      return fetch('/api/v2/' + securePath + path, opts).then(function (r) { return r.json(); });
    }
    function yuan(c) { return '¥' + ((c || 0) / 100).toFixed(2); }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
    function time(t) { return t ? new Date(t * 1000).toLocaleString() : '-'; }
    function el(role) { return root.querySelector('[data-role="' + role + '"]'); }

    function loadConfig() {
      api('/ai/config/fetch').then(function (r) {
        var d = r.data || {};
        root.querySelectorAll('[data-cfg]').forEach(function (input) { input.value = d[input.dataset.cfg] == null ? '' : d[input.dataset.cfg]; });
        root.querySelectorAll('[data-alias]').forEach(function (input) { input.value = (d.aliases || {})[input.dataset.alias] || ''; });
        el('key-status').textContent = d.openrouter_key_configured ? 'AI密钥已配置' : 'AI密钥未配置';
      }).catch(function () {});
    }
    function saveConfig() {
      var body = { aliases: {} };
      root.querySelectorAll('[data-cfg]').forEach(function (input) {
        var v = input.value;
        body[input.dataset.cfg] = input.type === 'number' ? Number(v) : v;
      });
      root.querySelectorAll('[data-alias]').forEach(function (input) { if (input.value) body.aliases[input.dataset.alias] = input.value; });
      api('/ai/config/save', { method: 'POST', body: JSON.stringify(body) }).then(function (r) {
        alert(r.message || 'AI配置已保存'); loadConfig();
      }).catch(function () { alert('AI配置保存失败'); });
    }

    function loadModels() {
      api('/ai/models').then(function (r) {
        var byProvider = (r.data && r.data.by_provider) || {};
        var providers = Object.keys(byProvider);
        el('models').innerHTML = providers.length ? providers.map(function (p) {
          return '<h3>AI模型公司：' + esc(p) + '</h3><div class="table-wrap"><table>'
            + '<thead><tr><th>AI模型</th><th>类型</th><th>上下文</th><th>状态</th><th></th></tr></thead><tbody>'
            + byProvider[p].map(function (m) {
              return '<tr><td>' + esc(m.id) + '</td><td>' + esc(m.kind) + '</td><td>' + (m.context_length || '-') + '</td>'
                + '<td>' + (m.enabled ? '已启用' : '已停用') + '</td>'
                + '<td><button class="secondary" data-toggle="' + esc(m.id) + '" data-enabled="' + (m.enabled ? '0' : '1') + '">' + (m.enabled ? '停用' : '启用') + '</button></td></tr>';
            }).join('') + '</tbody></table></div>';
        }).join('') : '<div class="empty">暂无AI模型，请先同步</div>';
        root.querySelectorAll('[data-toggle]').forEach(function (btn) {
          btn.onclick = function () {
            api('/ai/models/toggle', { method: 'POST', body: JSON.stringify({ model_id: btn.dataset.toggle, enabled: btn.dataset.enabled === '1' }) })
              .then(function () { loadModels(); });
          };
        });
      }).catch(function () {});
    }
    function syncModels() {
      api('/ai/sync-models', { method: 'POST', body: '{}' }).then(function (r) {
        alert(r.message || 'AI模型同步完成'); loadModels();
      }).catch(function () { alert('AI模型同步失败'); });
    }

    function renderOverview(d) {
      if (!d) { el('overview').textContent = ''; return; }
      var o = d.overview || d;
      var user = d.user ? ('用户 ' + d.user.id + '（' + esc(d.user.email) + '）：') : '';
      el('overview').innerHTML = user + 'AI月额度 ' + yuan(o.quota_cny_cents != null ? o.quota_cny_cents : o.quota_cents)
        + '，已用 ' + yuan(o.used_cny_cents != null ? o.used_cny_cents : o.used_cents)
        + '，剩余 ' + yuan(o.remaining_cny_cents)
        + '，超额包 ' + yuan(o.extra_quota_cny_cents)
        + '，密钥上限 ' + (o.key_limit == null ? '-' : o.key_limit);
    }
    function loadOverview() {
      var id = el('quota-user-id').value;
      if (!id) { alert('请输入用户ID'); return; }
      api('/ai/user-overview?user_id=' + encodeURIComponent(id)).then(function (r) {
        if (r.data) renderOverview(r.data); else alert(r.message || '查询失败');
      }).catch(function () {});
    }
    function adjustQuota() {
      var id = Number(el('quota-user-id').value);
      var delta = Math.round(parseFloat(el('quota-delta').value) * 100);
      if (!id || !delta) { alert('请输入用户ID和增减金额'); return; }
      api('/ai/adjust-quota', { method: 'POST', body: JSON.stringify({ user_id: id, delta_cents: delta }) }).then(function (r) {
        alert(r.message || 'AI额度已调整'); loadOverview();
      }).catch(function () {});
    }

    function loadSummary() {
      api('/ai/usage-summary').then(function (r) {
        var d = r.data || {};
        el('summary-total').textContent = 'AI本月（' + (d.month || '') + '）总费用 ' + yuan(d.total_cost_cents) + '，总请求 ' + (d.total_requests || 0);
        el('summary-models').innerHTML = (d.by_model || []).map(function (m) {
          return '<tr><td>' + esc(m.model_id) + '</td><td>' + m.requests + '</td><td>' + yuan(m.cost_cents) + '</td><td>' + (m.prompt_tokens || 0) + '</td><td>' + (m.completion_tokens || 0) + '</td></tr>';
        }).join('') || '<tr><td colspan="5" class="empty">暂无AI用量</td></tr>';
        el('summary-users').innerHTML = (d.by_user || []).map(function (u) {
          return '<tr><td>' + u.user_id + '</td><td>' + u.requests + '</td><td>' + yuan(u.cost_cents) + '</td></tr>';
        }).join('') || '<tr><td colspan="3" class="empty">暂无AI用量</td></tr>';
      }).catch(function () {});
    }

    function loadLogs() {
      var q = '/ai/usage-logs?page=' + logPage + '&per_page=20';
      if (el('log-user-id').value) q += '&user_id=' + encodeURIComponent(el('log-user-id').value);
      api(q).then(function (r) {
        var d = r.data || {};
        logLastPage = d.last_page || 1;
        el('logs-page').textContent = '第 ' + (d.page || logPage) + ' / ' + logLastPage + ' 页，共 ' + (d.total || 0) + ' 条';
        el('logs').innerHTML = (d.data || []).map(function (l) {
          return '<tr><td>' + l.id + '</td><td>' + l.user_id + '</td><td>' + esc(l.model_id) + '</td><td>' + esc(l.endpoint) + '</td>'
            + '<td>' + (l.prompt_tokens || 0) + ' / ' + (l.completion_tokens || 0) + '</td><td>' + yuan(l.cost_cents) + '</td>'
            + '<td>' + esc(l.status) + '</td><td>' + time(l.created_at) + '</td></tr>';
        }).join('') || '<tr><td colspan="8" class="empty">暂无AI调用日志</td></tr>';
      }).catch(function () {});
    }

    el('save-config').onclick = saveConfig;
    el('load-models').onclick = loadModels;
    el('sync-models').onclick = syncModels;
    el('load-overview').onclick = loadOverview;
    el('adjust-quota').onclick = adjustQuota;
    el('load-summary').onclick = loadSummary;
    el('load-logs').onclick = function () { logPage = 1; loadLogs(); };
    el('logs-prev').onclick = function () { if (logPage > 1) { logPage--; loadLogs(); } };
    el('logs-next').onclick = function () { if (logPage < logLastPage) { logPage++; loadLogs(); } };
    loadConfig(); loadModels(); loadSummary(); loadLogs();
  };
  document.querySelectorAll('[data-shtong-ai-auto-init]').forEach(function (el) { window.__shtongAiInit(el); });
</script>
@endunless
