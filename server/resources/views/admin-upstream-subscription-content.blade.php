{{-- 上游订阅导入界面（共享 partial）：独立页直接渲染，后台框架内由 admin.blade.php
     克隆 <template> 后调用 window.__shtongUpstreamInit 嵌入右侧内容区。
     样式全部作用域在 .upstream-import 下并使用后台主题 CSS 变量，
     与节点管理页同背景/卡片/间距，自动适配明暗主题。 --}}
@unless($script_only ?? false)
<style>
  .upstream-import { color: hsl(var(--foreground, 222.2 84% 4.9%)); font-family: inherit; }
  .upstream-import * { box-sizing: border-box; }
  .upstream-import .upstream-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; margin-bottom: 16px; }
  .upstream-import h1 { font-size: 24px; font-weight: 700; letter-spacing: -0.02em; margin: 0 0 4px; }
  .upstream-import h2 { font-size: 16px; font-weight: 600; margin: 0 0 14px; }
  .upstream-import .muted { color: hsl(var(--muted-foreground, 215.4 16.3% 46.9%)); font-size: 14px; line-height: 1.6; }
  .upstream-import .card { background: hsl(var(--card, 0 0% 100%)); color: hsl(var(--card-foreground, 222.2 84% 4.9%)); border: 1px solid hsl(var(--border, 214.3 31.8% 91.4%)); border-radius: calc(var(--radius, 0.5rem) + 4px); padding: 20px; margin-bottom: 16px; box-shadow: 0 1px 2px rgba(16,24,40,.04); }
  .upstream-import .grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
  .upstream-import .field { display: flex; flex-direction: column; gap: 6px; }
  .upstream-import .field.full { grid-column: 1 / -1; }
  .upstream-import label { font-size: 14px; font-weight: 600; }
  .upstream-import input, .upstream-import select, .upstream-import textarea { width: 100%; border: 1px solid hsl(var(--input, 214.3 31.8% 91.4%)); border-radius: var(--radius, 0.5rem); padding: 9px 12px; font: inherit; font-size: 14px; background: hsl(var(--background, 0 0% 100%)); color: inherit; }
  .upstream-import input:focus, .upstream-import select:focus, .upstream-import textarea:focus { outline: 2px solid hsl(var(--ring, 222.2 84% 4.9%) / .35); outline-offset: 1px; }
  .upstream-import select[multiple] { min-height: 112px; }
  .upstream-import .checks { display: flex; flex-wrap: wrap; gap: 16px; padding-top: 8px; }
  .upstream-import .checks label { display: inline-flex; align-items: center; gap: 7px; font-weight: 500; }
  .upstream-import .checks input { width: auto; }
  .upstream-import .actions { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 18px; }
  .upstream-import button, .upstream-import .back { border: 0; border-radius: var(--radius, 0.5rem); padding: 9px 16px; font: inherit; font-size: 14px; font-weight: 600; cursor: pointer; text-decoration: none; }
  .upstream-import button.primary { background: hsl(var(--primary, 222.2 47.4% 11.2%)); color: hsl(var(--primary-foreground, 210 40% 98%)); }
  .upstream-import button.secondary, .upstream-import .back { background: hsl(var(--secondary, 210 40% 96.1%)); color: hsl(var(--secondary-foreground, 222.2 47.4% 11.2%)); }
  .upstream-import button.danger { background: hsl(var(--destructive, 0 84.2% 60.2%) / .12); color: hsl(var(--destructive, 0 84.2% 60.2%)); }
  .upstream-import button:disabled { opacity: .55; cursor: wait; }
  .upstream-import .notice { display: none; border-radius: var(--radius, 0.5rem); padding: 12px 14px; margin-bottom: 16px; line-height: 1.6; font-size: 14px; }
  .upstream-import .notice.ok { display: block; background: rgba(2,122,72,.08); color: #027a48; border: 1px solid rgba(2,122,72,.3); }
  .upstream-import .notice.err { display: block; background: hsl(var(--destructive, 0 84.2% 60.2%) / .08); color: hsl(var(--destructive, 0 84.2% 60.2%)); border: 1px solid hsl(var(--destructive, 0 84.2% 60.2%) / .3); }
  .upstream-import .table-wrap { overflow-x: auto; margin-top: 14px; }
  .upstream-import table { width: 100%; border-collapse: collapse; font-size: 14px; }
  .upstream-import th, .upstream-import td { text-align: left; padding: 10px 9px; border-bottom: 1px solid hsl(var(--border, 214.3 31.8% 91.4%)); vertical-align: top; }
  .upstream-import th { color: hsl(var(--muted-foreground, 215.4 16.3% 46.9%)); background: hsl(var(--muted, 210 40% 96.1%) / .5); white-space: nowrap; font-weight: 600; }
  .upstream-import .pill { display: inline-block; padding: 2px 8px; border-radius: 999px; background: hsl(var(--secondary, 210 40% 96.1%)); color: hsl(var(--secondary-foreground, 222.2 47.4% 11.2%)); font-size: 12px; font-weight: 600; }
  .upstream-import .empty { color: hsl(var(--muted-foreground, 215.4 16.3% 46.9%)); padding: 16px 0 4px; font-size: 14px; }
  @media (max-width: 760px) { .upstream-import .grid { grid-template-columns: 1fr; } .upstream-import .upstream-head { flex-direction: column; } }
</style>
<div class="upstream-import" data-secure-path="{{ $secure_path }}"@unless($embedded ?? false) data-shtong-upstream-auto-init="1"@endunless>

    <div class="upstream-head">
      <div>
        <h1>上游订阅导入</h1>
        <div class="muted">粘贴合法取得且允许导入的上游订阅链接，先预览脱敏节点，再确认导入。订阅链接等同密码，不要发到聊天或写进文档。</div>
      </div>
      @unless($embedded ?? false)
      <a class="back" href="/{{ $secure_path }}">返回后台</a>
      @endunless
    </div>

    <div id="notice" class="notice" role="status"></div>
    <div id="auth-notice" class="notice err" style="display:none">未读到后台登录令牌，或登录已失效。请先<a href="{{ ($embedded ?? false) ? '#/sign-in' : '/' . $secure_path . '#/sign-in' }}">返回后台重新登录</a>，登录后再点“上游订阅导入”。本页不会自动跳转。</div>

    <section class="card">
      <h2>粘贴订阅链接</h2>
      <form id="import-form">
        <div class="grid">
          <div class="field full">
            <label for="url">订阅链接</label>
            <input id="url" name="url" type="password" autocomplete="off" autocapitalize="off" spellcheck="false" placeholder="粘贴订阅链接" />
          </div>
          <div class="field">
            <label for="name">订阅源名称</label>
            <input id="name" name="name" type="text" value="上游订阅" maxlength="255" />
          </div>
          <div class="field">
            <label for="user-agent">User-Agent（可选）</label>
            <input id="user-agent" name="user_agent" type="text" maxlength="255" placeholder="留空使用默认" />
          </div>
          <div class="field">
            <label for="group-ids">权限组</label>
            <select id="group-ids" multiple></select>
            <span class="muted">可多选；若列表没加载出来，可在下方手填 ID。</span>
          </div>
          <div class="field">
            <label for="route-ids">路由</label>
            <select id="route-ids" multiple></select>
            <span class="muted">可多选；不选表示不绑定路由。</span>
          </div>
          <div class="field">
            <label for="group-ids-manual">权限组 ID（手填兜底）</label>
            <input id="group-ids-manual" type="text" placeholder="例如 1,2" />
          </div>
          <div class="field">
            <label for="route-ids-manual">路由 ID（手填兜底）</label>
            <input id="route-ids-manual" type="text" placeholder="例如 1,2" />
          </div>
          <div class="field">
            <label for="tags">标签</label>
            <input id="tags" type="text" value="upstream" placeholder="多个标签用逗号分隔" />
          </div>
          <div class="field">
            <label for="rate">倍率</label>
            <input id="rate" type="number" min="0" max="100" step="0.01" value="1" />
          </div>
          <div class="field">
            <label for="sync-interval">自动同步间隔（分钟）</label>
            <input id="sync-interval" type="number" min="0" max="10080" step="1" placeholder="留空或 0 表示不自动同步" />
          </div>
          <div class="field">
            <label>选项</label>
            <div class="checks">
              <label><input id="show" type="checkbox" checked /> 显示节点</label>
              <label><input id="enabled" type="checkbox" checked /> 启用订阅源</label>
              <label><input id="overwrite" type="checkbox" /> 覆盖已有节点设置</label>
              <label><input id="disable-missing" type="checkbox" /> 禁用上游消失节点</label>
            </div>
          </div>
        </div>
        <div class="actions">
          <button class="secondary" type="button" id="preview-btn">预览</button>
          <button class="primary" type="button" id="import-btn">确认导入</button>
        </div>
      </form>
      <div id="preview-result"></div>
    </section>

    <section class="card">
      <h2>已保存的订阅源</h2>
      <div class="muted">删除订阅源默认保留已导入节点；只有点“删除源及节点”并二次确认，才会删除节点。</div>
      <div id="source-list" class="empty">正在加载…</div>
    </section>
</div>
@endunless
@unless($markup_only ?? false)
<script>
  window.__shtongUpstreamInit = function (app) {
    if (!app || app.dataset.shtongUpstreamInited) return;
    app.dataset.shtongUpstreamInited = '1';
    var securePath = app.dataset.securePath;
    var apiBase = '/api/v2/' + encodeURIComponent(securePath);
    var notice = app.querySelector('#notice');

    function token() {
      // 与 AI/余额/订单/延迟页同一逻辑：管理端 token 在 localStorage，键
      // XBOARD_ACCESS_TOKEN，值是 JSON {"value":"Bearer <hash>",...}；
      // 轮询全部可能键名与两种 storage，解析 .value 并保证带 Bearer 前缀。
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

    function showAuthNotice() {
      app.querySelector('#auth-notice').style.display = 'block';
    }

    function showNotice(message, ok) {
      notice.textContent = message;
      notice.className = 'notice ' + (ok ? 'ok' : 'err');
      notice.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function escapeHtml(value) {
      return String(value == null ? '' : value)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    }

    async function api(path, options) {
      var auth = token();
      if (!auth) {
        showAuthNotice();
        throw new Error('未读到后台登录令牌，请返回后台重新登录后再进入本页。');
      }
      var response = await fetch(apiBase + path, Object.assign({}, options || {}, {
        headers: Object.assign({
          'Accept': 'application/json',
          'Content-Type': 'application/json',
          'Authorization': auth,
          'Content-Language': localStorage.getItem('i18nextLng') || 'zh-CN'
        }, (options && options.headers) || {})
      }));
      var payload = null;
      try { payload = await response.json(); } catch (e) {}
      if (response.status === 401 || response.status === 403) {
        showAuthNotice();
        throw new Error('登录已失效或没有管理员权限，请返回后台重新登录。');
      }
      if (!response.ok || (payload && payload.status === 'fail')) {
        var message = payload && (payload.message || (payload.errors && Object.values(payload.errors).flat().join('；')));
        throw new Error(message || ('请求失败（HTTP ' + response.status + '）'));
      }
      return payload ? payload.data : null;
    }

    function selectedIds(selectId, manualId) {
      var values = Array.from(app.querySelector('#' + selectId).selectedOptions).map(function (option) { return Number(option.value); });
      app.querySelector('#' + manualId).value.split(/[,\s]+/).forEach(function (part) {
        var id = Number(part);
        if (Number.isInteger(id) && id > 0) values.push(id);
      });
      return Array.from(new Set(values));
    }

    function payload() {
      var syncInterval = app.querySelector('#sync-interval').value;
      return {
        name: app.querySelector('#name').value.trim() || '上游订阅',
        url: app.querySelector('#url').value.trim(),
        user_agent: app.querySelector('#user-agent').value.trim() || null,
        group_ids: selectedIds('group-ids', 'group-ids-manual'),
        route_ids: selectedIds('route-ids', 'route-ids-manual'),
        tags: app.querySelector('#tags').value.split(/[,\s]+/).map(function (tag) { return tag.trim(); }).filter(Boolean),
        rate: Number(app.querySelector('#rate').value || 1),
        show: app.querySelector('#show').checked,
        enabled: app.querySelector('#enabled').checked,
        sync_interval_minutes: syncInterval === '' ? null : Number(syncInterval),
        overwrite: app.querySelector('#overwrite').checked,
        disable_missing: app.querySelector('#disable-missing').checked
      };
    }

    function setBusy(busy) {
      app.querySelector('#preview-btn').disabled = busy;
      app.querySelector('#import-btn').disabled = busy;
    }

    function renderPreview(data) {
      var nodes = (data && data.nodes) || [];
      var skipped = (data && data.skipped) || [];
      var summary = (data && data.summary) || {};
      var html = '<div class="table-wrap"><p class="muted">预览完成：共 ' + escapeHtml(summary.total || 0) +
        ' 个，新增 ' + escapeHtml(summary.create || 0) + ' 个，更新 ' + escapeHtml(summary.update || 0) +
        ' 个，跳过 ' + escapeHtml(summary.skipped || 0) + ' 个。预览不落库，也不显示节点凭据。</p>';
      if (nodes.length) {
        html += '<table><thead><tr><th>名称</th><th>类型</th><th>主机</th><th>端口</th><th>动作</th></tr></thead><tbody>' +
          nodes.map(function (node) {
            return '<tr><td>' + escapeHtml(node.name) + '</td><td>' + escapeHtml(node.type) + '</td><td>' +
              escapeHtml(node.host) + '</td><td>' + escapeHtml(node.port) + '</td><td><span class="pill">' +
              escapeHtml(node.action === 'update' ? '更新' : '新增') + '</span></td></tr>';
          }).join('') + '</tbody></table>';
      }
      if (skipped.length) {
        html += '<table><thead><tr><th>跳过项</th><th>原因</th></tr></thead><tbody>' +
          skipped.map(function (item) {
            return '<tr><td>' + escapeHtml(item.name || item.type || '未知节点') + '</td><td>' + escapeHtml(item.reason || '不支持或字段不全') + '</td></tr>';
          }).join('') + '</tbody></table>';
      }
      app.querySelector('#preview-result').innerHTML = html + '</div>';
    }

    function renderSources(sources) {
      var container = app.querySelector('#source-list');
      if (!sources || !sources.length) {
        container.className = 'empty';
        container.textContent = '还没有订阅源。粘贴链接并确认导入后，会显示在这里。';
        return;
      }
      container.className = 'table-wrap';
      container.innerHTML = '<table><thead><tr><th>名称</th><th>链接提示</th><th>节点数</th><th>倍率</th><th>状态</th><th>上次同步</th><th>操作</th></tr></thead><tbody>' +
        sources.map(function (source) {
          return '<tr><td>' + escapeHtml(source.name) + '</td><td>' + escapeHtml(source.url_hint || '-') + '</td><td>' +
            escapeHtml(source.imported_node_count != null ? source.imported_node_count : (source.node_count || 0)) + '</td><td>' +
            escapeHtml(source.rate) + '</td><td>' + escapeHtml(source.last_status || (source.enabled ? '已启用' : '已停用')) + '</td><td>' +
            escapeHtml(source.last_sync_at || '-') + '</td><td>' +
            '<button class="secondary" data-action="sync" data-id="' + escapeHtml(source.id) + '">同步</button> ' +
            '<button class="secondary" data-action="drop" data-id="' + escapeHtml(source.id) + '">删除源</button> ' +
            '<button class="danger" data-action="drop-nodes" data-id="' + escapeHtml(source.id) + '">删除源及节点</button>' +
            '</td></tr>';
        }).join('') + '</tbody></table>';
    }

    async function loadOptions() {
      var results = await Promise.allSettled([
        api('/server/group/fetch'),
        api('/server/route/fetch'),
        api('/server/upstream-subscription/fetch')
      ]);
      var groups = results[0].status === 'fulfilled' ? results[0].value : [];
      var routes = results[1].status === 'fulfilled' ? results[1].value : [];
      app.querySelector('#group-ids').innerHTML = (groups || []).map(function (group) {
        return '<option value="' + escapeHtml(group.id) + '">' + escapeHtml(group.name) + '（ID ' + escapeHtml(group.id) + '）</option>';
      }).join('');
      app.querySelector('#route-ids').innerHTML = (routes || []).map(function (route) {
        return '<option value="' + escapeHtml(route.id) + '">' + escapeHtml(route.remarks || ('路由 ' + route.id)) + '（ID ' + escapeHtml(route.id) + '）</option>';
      }).join('');
      if (results[2].status === 'fulfilled') {
        renderSources(results[2].value);
      } else {
        app.querySelector('#source-list').textContent = '订阅源列表加载失败：' + results[2].reason.message;
      }
      if (results[0].status !== 'fulfilled' || results[1].status !== 'fulfilled') {
        showNotice('权限组或路由列表没加载出来，可以手填 ID 后继续。', false);
      }
    }

    app.querySelector('#preview-btn').addEventListener('click', async function () {
      var data = payload();
      if (!data.url) { showNotice('请先粘贴订阅链接。', false); return; }
      setBusy(true);
      try {
        renderPreview(await api('/server/upstream-subscription/preview', { method: 'POST', body: JSON.stringify(data) }));
        showNotice('预览完成，确认无误后点“确认导入”。', true);
      } catch (error) {
        showNotice(error.message || '预览失败，请检查订阅链接。', false);
      } finally { setBusy(false); }
    });

    app.querySelector('#import-btn').addEventListener('click', async function () {
      var data = payload();
      if (!data.url) { showNotice('请先粘贴订阅链接。', false); return; }
      if (!window.confirm('确认导入这个上游订阅吗？导入后节点会进入面板。')) return;
      setBusy(true);
      try {
        var result = await api('/server/upstream-subscription/import', { method: 'POST', body: JSON.stringify(data) });
        var counts = (result && result.result) || {};
        app.querySelector('#url').value = '';
        showNotice('导入完成：新增 ' + (counts.created || 0) + ' 个，更新 ' + (counts.updated || 0) +
          ' 个，跳过 ' + (counts.skipped || 0) + ' 个，禁用 ' + (counts.disabled || 0) + ' 个。', true);
        await loadOptions();
      } catch (error) {
        showNotice(error.message || '导入失败，请检查订阅链接和权限组。', false);
      } finally { setBusy(false); }
    });

    app.querySelector('#source-list').addEventListener('click', async function (event) {
      var button = event.target.closest('button[data-action]');
      if (!button) return;
      var id = Number(button.dataset.id);
      var action = button.dataset.action;
      try {
        if (action === 'sync') {
          var synced = await api('/server/upstream-subscription/sync', { method: 'POST', body: JSON.stringify({ id: id }) });
          var counts = (synced && synced.result) || {};
          showNotice('同步完成：新增 ' + (counts.created || 0) + ' 个，更新 ' + (counts.updated || 0) +
            ' 个，跳过 ' + (counts.skipped || 0) + ' 个，禁用 ' + (counts.disabled || 0) + ' 个。', true);
        } else if (action === 'drop') {
          if (!window.confirm('删除这个订阅源吗？已导入节点会保留。')) return;
          await api('/server/upstream-subscription/drop', { method: 'POST', body: JSON.stringify({ id: id, delete_nodes: false }) });
          showNotice('订阅源已删除，已导入节点已保留。', true);
        } else if (action === 'drop-nodes') {
          if (!window.confirm('确定删除订阅源和它导入的全部节点吗？')) return;
          if (!window.confirm('再次确认：节点删除后不能自动恢复，继续吗？')) return;
          await api('/server/upstream-subscription/drop', { method: 'POST', body: JSON.stringify({ id: id, delete_nodes: true }) });
          showNotice('订阅源和节点已删除。', true);
        }
        await loadOptions();
      } catch (error) {
        showNotice(error.message || '操作失败。', false);
      }
    });

    if (!token()) {
      showAuthNotice();
      app.querySelector('#source-list').textContent = '未读到后台登录令牌，登录后再进入本页即可加载订阅源。';
    } else {
      loadOptions().catch(function (error) { showNotice(error.message || '页面加载失败。', false); });
    }
  };
  document.querySelectorAll('[data-shtong-upstream-auto-init]').forEach(function (el) { window.__shtongUpstreamInit(el); });
</script>
@endunless
