<!doctype html>
<html lang="zh-CN"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>余额管理 - BestHubs</title>
<style>body{font-family:system-ui,sans-serif;margin:24px;color:#111}table{border-collapse:collapse;width:100%;margin:12px 0}th,td{border:1px solid #e5e7eb;padding:8px;text-align:left;font-size:14px}input,select,button{padding:8px;border:1px solid #ddd;border-radius:8px}button{background:#0f766e;color:#fff;border:0;cursor:pointer}h2{margin-top:32px}</style>
</head><body>
<h1>余额管理</h1>
<p><a href="/{{$secure_path}}">← 返回管理后台</a></p>
<div>
  <input id="kw" placeholder="搜索邮箱或用户ID"> <button onclick="loadUsers()">查询用户余额</button>
</div>
<table><thead><tr><th>ID</th><th>邮箱</th><th>余额</th><th>佣金余额</th><th>手动增减（元，正加负减）</th><th>备注</th><th></th></tr></thead><tbody id="users"></tbody></table>
<h2>充值订单</h2>
<button onclick="loadRecharge()">刷新</button>
<table><thead><tr><th>订单号</th><th>用户</th><th>金额</th><th>状态</th><th>创建时间</th></tr></thead><tbody id="recharge"></tbody></table>
<h2>余额流水（含扣款记录）</h2>
<select id="logType"><option value="">全部类型</option><option value="recharge">充值</option><option value="purchase">余额扣款</option><option value="refund">退款</option><option value="admin_adjust">手动调整</option></select>
<button onclick="loadLogs()">刷新</button>
<table><thead><tr><th>用户</th><th>类型</th><th>金额</th><th>变动后余额</th><th>订单号</th><th>备注</th><th>时间</th></tr></thead><tbody id="logs"></tbody></table>
<script>
var securePath = @json($secure_path);
function token(){return localStorage.getItem('XBOARD_ACCESS_TOKEN')||sessionStorage.getItem('XBOARD_ACCESS_TOKEN')||'';}
function api(path,opts){opts=opts||{};opts.headers=Object.assign({'Content-Type':'application/json','Authorization':token()},opts.headers||{});
  return fetch('/api/v2/'+securePath+path,opts).then(function(r){return r.json();});}
function yuan(c){return '¥'+(c/100).toFixed(2);}
function esc(s){return String(s==null?'':s).replace(/[&<>"]/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c];});}
function time(t){return t?new Date(t*1000).toLocaleString():'-';}
function loadUsers(){
  api('/balance/users?keyword='+encodeURIComponent(document.getElementById('kw').value)).then(function(r){
    document.getElementById('users').innerHTML=(r.data||[]).map(function(u){
      return '<tr><td>'+u.id+'</td><td>'+esc(u.email)+'</td><td>'+yuan(u.balance)+'</td><td>'+yuan(u.commission_balance)+'</td>'
      +'<td><input id="amt-'+u.id+'" type="number" step="0.01" style="width:110px"></td>'
      +'<td><input id="rmk-'+u.id+'" placeholder="备注" style="width:140px"></td>'
      +'<td><button onclick="adjust('+u.id+')">调整</button></td></tr>';}).join('');
  });
}
function adjust(id){
  var amt=Math.round(parseFloat(document.getElementById('amt-'+id).value)*100);
  if(!amt){alert('请输入金额');return;}
  api('/balance/adjust',{method:'POST',body:JSON.stringify({user_id:id,amount:amt,remark:document.getElementById('rmk-'+id).value})})
  .then(function(r){alert(r.message||'完成');loadUsers();loadLogs();});
}
function loadRecharge(){
  api('/balance/recharge-orders').then(function(r){
    document.getElementById('recharge').innerHTML=(r.data||[]).map(function(o){
      return '<tr><td>'+esc(o.trade_no)+'</td><td>'+esc(o.email||o.user_id)+'</td><td>'+yuan(o.amount)+'</td><td>'+(['待支付','已到账','已取消'][o.status]||o.status)+'</td><td>'+time(o.created_at)+'</td></tr>';}).join('');
  });
}
function loadLogs(){
  api('/balance/logs?type='+encodeURIComponent(document.getElementById('logType').value)).then(function(r){
    document.getElementById('logs').innerHTML=(r.data||[]).map(function(l){
      return '<tr><td>'+esc(l.email||l.user_id)+'</td><td>'+esc(l.type)+'</td><td>'+(l.amount>0?'+':'')+yuan(l.amount)+'</td><td>'+yuan(l.balance_after)+'</td><td>'+esc(l.trade_no||'-')+'</td><td>'+esc(l.remark||'')+'</td><td>'+time(l.created_at)+'</td></tr>';}).join('');
  });
}
loadUsers();loadRecharge();loadLogs();
</script></body></html>
