{{-- 节点管理页延迟列注入：管理前端为编译产物、无源码，故在壳页面以 DOM 注入方式
     给 #/server/manage 的 SPA 表格追加延迟列（延迟/状态/最后测试/连续失败），并在表上方
     加状态筛选。数据取节点管理接口 getNodes（已含 latency_* 字段），与 SPA 共用同一份
     数据；SPA 每 30 秒重拉、重渲染，MutationObserver 会重新补列。排序模式下表格列数
     不足，自动跳过注入。失败是节点属性：状态按上报的最新一条；“已自动摘组”是附加标记。 --}}
<style>
  .shtong-mg-lat-th { text-align: left; padding: 8px 12px; font-size: 12px; font-weight: 600; color: hsl(var(--muted-foreground, 215.4 16.3% 46.9%)); white-space: nowrap; border-bottom: 1px solid hsl(var(--border, 214.3 31.8% 91.4%)); }
  .shtong-mg-lat-td { padding: 8px 12px; font-size: 13px; white-space: nowrap; vertical-align: middle; border-bottom: 1px solid hsl(var(--border, 214.3 31.8% 91.4%)); }
  .shtong-mg-lat-badge { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 12px; font-weight: 600; background: hsl(var(--secondary, 210 40% 96.1%)); }
  .shtong-mg-lat-badge.good { background: hsl(142 76% 36% / .15); color: hsl(142 76% 36%); }
  .shtong-mg-lat-badge.bad { background: hsl(var(--destructive, 0 84.2% 60.2%) / .15); color: hsl(var(--destructive, 0 84.2% 60.2%)); }
  .shtong-mg-lat-bar { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; margin-bottom: 12px; font-size: 14px; }
  .shtong-mg-lat-bar label { font-size: 13px; font-weight: 600; }
  .shtong-mg-lat-bar select { border: 1px solid hsl(var(--input, 214.3 31.8% 91.4%)); border-radius: var(--radius, 0.5rem); padding: 7px 10px; font: inherit; font-size: 14px; background: hsl(var(--background, 0 0% 100%)); color: inherit; }
  .shtong-mg-lat-bar .muted { color: hsl(var(--muted-foreground, 215.4 16.3% 46.9%)); font-size: 13px; }
  .shtong-mg-lat-testbtn { border: 1px solid hsl(var(--input, 214.3 31.8% 91.4%)); border-radius: var(--radius, 0.5rem); background: hsl(var(--background, 0 0% 100%)); color: inherit; padding: 4px 10px; font: inherit; font-size: 13px; cursor: pointer; margin-left: 6px; white-space: nowrap; }
  .shtong-mg-lat-testbtn:disabled { opacity: .5; cursor: default; }
  .shtong-mg-lat-msg { color: hsl(var(--muted-foreground, 215.4 16.3% 46.9%)); font-size: 13px; }
</style>
<script>
  (function () {
    var MANAGE_HASH = '#/server/manage';
    var REFRESH_MS = 60000;
    var dataById = {};
    var dataLoadedAt = 0;
    var currentFilter = '';
    var fetching = false;

    function securePath() { return (window.settings && window.settings.secure_path) || ''; }
    function token() {
      // 根因（2026-12-11 节点测试 403）：管理端 SPA 登录后 token 存在
      // localStorage，键是 pinia 持久化前缀 + 键名全大写化后的
      // XBOARD_ACCESS_TOKEN，但值是 JSON {"value":"Bearer <hash>",...}。
      // 旧写法把整串 JSON 当 Authorization 发，Sanctum 认不出 → 每次
      // 403 {"message":"Unauthorized"}。这里轮询全部可能键名与两种
      // storage，解析出 .value 并保证带 "Bearer " 前缀；过期条目跳过；
      // 兼容明文 token（与 AI/余额/订单脚本同一逻辑）。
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
    function isManagePage() {
      var h = window.location.hash || '';
      return h === MANAGE_HASH || h.indexOf(MANAGE_HASH + '?') === 0;
    }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>\"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '\"': '&quot;' }[c]; }); }
    function statusLabel(s) { return { ok: '正常', timeout: '超时', failed: '失败', never: '未测试' }[s] || s; }
    function sourceLabel(s) { return { manual: '手动测试', client: '客户端上报' }[s] || '-'; }
    var testingIds = {};

    function showMessage(text) {
      var el = document.getElementById('shtong-mg-lat-message');
      if (el) el.textContent = text;
    }

    // 单个节点手动测试：服务端 TCP 建连 + TLS 握手（按协议），10 秒上限。
    // 测试中按钮置灰防重复点；结果落库后即时刷新本行延迟/状态/最后测试。
    function testNode(id, btn) {
      if (testingIds[id]) return;
      testingIds[id] = true;
      btn.disabled = true;
      btn.textContent = '测试中…';
      showMessage('正在测试节点 ' + id + '（服务端连通性测试，10 秒内出结果）…');
      var httpStatus = 0;
      fetch('/api/v2/' + securePath() + '/server/latency/test', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Authorization': token() },
        body: JSON.stringify({ server_id: id })
      })
        .then(function (r) { httpStatus = r.status; return r.json().catch(function () { return {}; }); })
        .then(function (r) {
          if (r && r.status === 'success' && r.data) {
            var d = r.data;
            var outcome = d.status === 'ok'
              ? '正常（' + d.delay_ms + ' ms）'
              : ({ timeout: '超时', failed: '失败' }[d.status] || d.status);
            showMessage('节点 ' + id + ' 测试完成：' + outcome + ' · ' + (d.detail || ''));
            dataLoadedAt = 0;
            fetchData();
          } else if (httpStatus === 401 || httpStatus === 403) {
            showMessage('登录已过期，请重新登录管理后台后再测试（HTTP ' + httpStatus + '）');
          } else {
            showMessage('节点 ' + id + ' 测试失败：' + ((r && r.message) || '未知错误'));
          }
        })
        .catch(function () { showMessage('节点 ' + id + ' 测试失败：网络错误，请重试'); })
        .finally(function () {
          delete testingIds[id];
          btn.disabled = false;
          btn.textContent = '测试';
        });
    }

    function ensureTestButton(tr, id) {
      var opsTd = tr.querySelector('td:last-child');
      if (!opsTd || opsTd.querySelector('[data-shtong-test-btn]')) return;
      var btn = document.createElement('button');
      btn.setAttribute('data-shtong-test-btn', '1');
      btn.className = 'shtong-mg-lat-testbtn';
      btn.textContent = '测试';
      btn.addEventListener('click', function () { testNode(id, btn); });
      opsTd.appendChild(btn);
    }
    function rowStatus(d) {
      if (d && d.auto_removed_at) return 'auto_removed';
      return (d && d.status) || 'never';
    }
    function fmtTime(t) { return t ? new Date(t * 1000).toLocaleString() : '-'; }

    function fetchData() {
      if (fetching) return;
      fetching = true;
      fetch('/api/v2/' + securePath() + '/server/manage/getNodes', { headers: { 'Authorization': token() } })
        .then(function (r) { return r.json(); })
        .then(function (r) {
          var rows = (r && r.data) || [];
          var map = {};
          rows.forEach(function (s) {
            map[s.id] = {
              delay_ms: s.latency_delay_ms == null ? null : s.latency_delay_ms,
              status: s.latency_status || 'never',
              source: s.latency_source || null,
              tested_at: s.latency_tested_at || null,
              consecutive_failures: s.latency_consecutive_failures || 0,
              auto_removed_at: s.latency_auto_removed_at || null
            };
          });
          dataById = map;
          dataLoadedAt = Date.now();
          refreshCells();
          updateSummary();
        })
        .catch(function () { /* 静默保留旧数据，不影响后台本身 */ })
        .finally(function () { fetching = false; });
    }

    function findTable() {
      var main = document.getElementById('content');
      if (!main) return null;
      var tables = main.querySelectorAll('table');
      for (var i = 0; i < tables.length; i++) {
        var tr = tables[i].querySelector('thead tr');
        if (tr && tr.querySelectorAll('th').length >= 10) return tables[i];
      }
      return null;
    }

    function statusBadge(d) {
      var st = (d && d.status) || 'never';
      var cls = st === 'ok' ? 'shtong-mg-lat-badge good' : (st === 'never' ? 'shtong-mg-lat-badge' : 'shtong-mg-lat-badge bad');
      var html = '<span class="' + cls + '">' + esc(statusLabel(st)) + '</span>';
      if (d && d.auto_removed_at) html += ' <span class="shtong-mg-lat-badge bad">已自动摘组</span>';
      return html;
    }

    function setCell(tr, field, html) {
      var td = tr.querySelector('td[data-shtong-lat-col="' + field + '"]');
      if (td) td.innerHTML = html;
    }

    function updateRow(tr) {
      var id = Number(tr.getAttribute('data-shtong-lat-id'));
      var d = dataById[id];
      setCell(tr, 'delay_ms', d && d.delay_ms != null ? esc(d.delay_ms) + ' ms' : '-');
      setCell(tr, 'status', statusBadge(d));
      setCell(tr, 'source', esc(sourceLabel(d && d.source)));
      setCell(tr, 'tested_at', d && d.tested_at ? esc(fmtTime(d.tested_at)) : '-');
      setCell(tr, 'consecutive_failures', d ? esc(d.consecutive_failures || 0) : '0');
      tr.setAttribute('data-shtong-lat-status', rowStatus(d));
    }

    function refreshCells() {
      document.querySelectorAll('tr[data-shtong-lat]').forEach(function (tr) { updateRow(tr); });
      applyFilter();
    }

    function augment(table) {
      var theadTr = table.querySelector('thead tr');
      if (!theadTr || theadTr.querySelector('th[data-shtong-lat]')) {
        augmentRows(table);
        return;
      }
      var refTh = theadTr.querySelector('th:last-child');
      ['延迟', '状态', '来源', '最后测试', '连续失败'].forEach(function (label) {
        var th = document.createElement('th');
        th.setAttribute('data-shtong-lat', '1');
        th.className = 'shtong-mg-lat-th';
        th.textContent = label;
        theadTr.insertBefore(th, refTh);
      });
      augmentRows(table);
    }

    function augmentRows(table) {
      table.querySelectorAll('tbody tr').forEach(function (tr) {
        if (tr.hasAttribute('data-shtong-lat')) {
          updateRow(tr);
          ensureTestButton(tr, Number(tr.getAttribute('data-shtong-lat-id')));
          return;
        }
        var cells = tr.querySelectorAll('td');
        if (cells.length < 10) return;
        var id = parseInt((cells[1].textContent || '').trim(), 10);
        if (!id) return;
        tr.setAttribute('data-shtong-lat', '1');
        tr.setAttribute('data-shtong-lat-id', String(id));
        var refTd = tr.querySelector('td:last-child');
        ['delay_ms', 'status', 'source', 'tested_at', 'consecutive_failures'].forEach(function (field) {
          var td = document.createElement('td');
          td.setAttribute('data-shtong-lat-col', field);
          td.className = 'shtong-mg-lat-td';
          tr.insertBefore(td, refTd);
        });
        updateRow(tr);
        ensureTestButton(tr, id);
      });
      applyFilter();
    }

    function counts() {
      var c = { total: 0, ok: 0, timeout: 0, failed: 0, never: 0, auto_removed: 0 };
      Object.keys(dataById).forEach(function (id) {
        var st = rowStatus(dataById[id]);
        c.total++;
        if (c[st] !== undefined) c[st]++;
      });
      return c;
    }

    function updateSummary() {
      var el = document.getElementById('shtong-mg-lat-summary');
      if (!el) return;
      var c = counts();
      el.textContent = '共 ' + c.total + ' 个 · 正常 ' + c.ok + ' · 超时 ' + c.timeout + ' · 失败 ' + c.failed + ' · 未测试 ' + c.never + ' · 已自动摘组 ' + c.auto_removed;
    }

    function applyFilter() {
      document.querySelectorAll('tr[data-shtong-lat]').forEach(function (tr) {
        var st = tr.getAttribute('data-shtong-lat-status') || 'never';
        tr.style.display = (!currentFilter || st === currentFilter) ? '' : 'none';
      });
    }

    function ensureFilterBar(table) {
      if (document.getElementById('shtong-mg-lat-filter')) return;
      var bar = document.createElement('div');
      bar.id = 'shtong-mg-lat-filter';
      bar.className = 'shtong-mg-lat-bar';
      bar.innerHTML = '<label>延迟状态筛选</label>'
        + '<select data-role="status-filter">'
        + '<option value="">全部</option>'
        + '<option value="ok">正常</option>'
        + '<option value="timeout">超时</option>'
        + '<option value="failed">失败</option>'
        + '<option value="never">未测试</option>'
        + '<option value="auto_removed">已自动摘组</option>'
        + '</select>'
        + '<span class="muted" id="shtong-mg-lat-summary"></span>'
        + '<span class="shtong-mg-lat-msg" id="shtong-mg-lat-message"></span>';
      bar.querySelector('[data-role="status-filter"]').value = currentFilter;
      bar.querySelector('[data-role="status-filter"]').addEventListener('change', function (e) {
        currentFilter = e.target.value;
        applyFilter();
      });
      table.parentNode.insertBefore(bar, table);
      updateSummary();
    }

    function pass() {
      if (!isManagePage()) return;
      var table = findTable();
      if (!table) return;
      if (!dataLoadedAt || Date.now() - dataLoadedAt > REFRESH_MS) fetchData();
      ensureFilterBar(table);
      augment(table);
    }

    function schedule() {
      requestAnimationFrame(function () {
        try { pass(); } catch (e) { /* 静默，不影响后台本身 */ }
      });
    }

    document.addEventListener('DOMContentLoaded', schedule);
    if (window.MutationObserver) {
      new MutationObserver(schedule).observe(document.documentElement, { childList: true, subtree: true });
    }
    schedule();
  })();
</script>
