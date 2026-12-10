<!doctype html>
<html lang="zh-CN">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,minimum-scale=1,user-scalable=no" />
  <title>{{$title}}</title>
  <script type="module" crossorigin src="/theme/{{$theme}}/assets/umi.js"></script>
</head>

<body>

  <script>
    window.routerBase = "/";
    window.settings = {
      title: '{{$title}}',
      assets_path: '/theme/{{$theme}}/assets',
      theme: {
        color: '{{ $theme_config['theme_color'] ?? "default" }}',
      },
      version: '{{$version}}',
      background_url: '{{$theme_config['background_url']}}',
      description: '{{$description}}',
      i18n: [
        'zh-CN',
        'en-US',
        'ja-JP',
        'vi-VN',
        'ko-KR',
        'zh-TW',
        'fa-IR'
      ],
      logo: '{{$logo}}'
    }
  </script>
  <div id="app"></div>
  {!! $theme_config['custom_html'] !!}
<script>
(function(){
  // “我的充值/我的余额”一级菜单：用户端为编译资产、无源码，
  // 故在壳页面注入：克隆左侧“我的订单”菜单项（样式/缩进/hover 与现有菜单一致），
  // 各自左侧换小图标；点击后页面嵌入框架右侧内容区，格式（标题层级/卡片/表格/
  // 间距/按钮/主题色）与一级菜单页面（如我的订单）对齐，两页内容各按其功能。
  var PAGES={
    recharge:{label:'我的充值',path:'/recharge'},
    balance:{label:'我的余额',path:'/balance'},
    ai:{label:'AI大模型',path:'/ai'}
  };
  var ICONS={
    recharge:'<svg viewBox="0 0 24 24" width="1em" height="1em" style="display:block" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/></svg>',
    balance:'<svg viewBox="0 0 24 24" width="1em" height="1em" style="display:block" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="9" cy="9" r="6"/><path d="M14.5 5.5A6 6 0 1 1 9 15"/><path d="M9 6.5v5M7.2 8h3.6"/></svg>',
    ai:'<svg viewBox="0 0 24 24" width="1em" height="1em" style="display:block" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="7" y="7" width="10" height="10" rx="2"/><path d="M10 7V4M14 7V4M10 20v-3M14 20v-3M7 10H4M7 14H4M20 10h-3M20 14h-3"/></svg>'
  };
  var activePage=null, pendingPage=null, container=null, pollTimer=null;
  // 付款回跳参数（KEpay 回跳带 trade_status/out_trade_no）：落地即确认到账并明确提示
  var returnInfo=null;
  try{
    var qs=new URLSearchParams(window.location.search);
    if(qs.get('trade_status')||qs.get('out_trade_no')){
      returnInfo={status:qs.get('trade_status')||'',tradeNo:qs.get('out_trade_no')||''};
    }
  }catch(e){}
  var originalTitle=document.title;
  Object.keys(PAGES).forEach(function(k){
    if(window.location.pathname===PAGES[k].path){
      pendingPage=k;
      try{window.history.replaceState(null,'','/dashboard');}catch(e){}
    }
  });
  function token(){
    // 线上 umi.js 真实登录态：localStorage 键 VUE_NAIVE_ACCESS_TOKEN
    // （prefix "Vue_Naive_" + "access_token" 后整体大写），值 JSON {value,time,expire}，
    // Authorization 头为 value 原文。旧代码按小写 access_token 子串匹配、永远找不到，
    // 导致已登录用户也被误判“请先登录”、支付方式加载不出。
    function parse(v){
      if(!v)return null;
      try{
        var j=JSON.parse(v);
        if(typeof j==='string')return j||null;
        if(j&&j.value){
          if(j.expire&&j.expire<=Date.now())return null;
          return j.value;
        }
        return null;
      }catch(e){return v;}
    }
    try{
      var exact=parse(localStorage.getItem('VUE_NAIVE_ACCESS_TOKEN'));
      if(exact)return exact;
    }catch(e){}
    var stores=[localStorage,sessionStorage];
    for(var s=0;s<stores.length;s++){
      try{
        for(var i=0;i<stores[s].length;i++){
          var k=stores[s].key(i);
          if(k&&k.toLowerCase().indexOf('access_token')>-1){
            var v=parse(stores[s].getItem(k));
            if(v)return v;
          }
        }
      }catch(e){}
    }
    return null;
  }
  function api(path,opts){
    opts=opts||{}; opts.cache='no-store';
    if(!opts.method||opts.method==='GET'){path+=(path.indexOf('?')>-1?'&':'?')+'_t='+Date.now();}
    opts.headers=Object.assign({'Content-Type':'application/json','Authorization':token()||''},opts.headers||{});
    return fetch(path,opts).then(function(r){
      return r.json().catch(function(){return null;}).then(function(j){
        if(!r.ok){var err=new Error((j&&j.message)||('请求失败（'+r.status+'）'));err.status=r.status;err.body=j;throw err;}
        return j;
      });
    });
  }
  function yuan(c){return '¥'+((c||0)/100).toFixed(2);}
  function esc(t){return String(t==null?'':t).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];});}
  function fmtTime(ts){
    if(!ts)return '-';
    var d=new Date(ts*1000),p=function(n){return (n<10?'0':'')+n;};
    return d.getFullYear()+'-'+p(d.getMonth()+1)+'-'+p(d.getDate())+' '+p(d.getHours())+':'+p(d.getMinutes());
  }
  function primaryColor(){
    var btn=document.querySelector('.n-button--primary-type');
    if(btn){var bg=getComputedStyle(btn).backgroundColor; if(bg&&bg!=='rgba(0, 0, 0, 0)')return bg;}
    var sel=document.querySelector('.n-menu-item-content--selected');
    if(sel){var c=getComputedStyle(sel).color; if(c)return c;}
    return '#18a058';
  }
  // 与一级菜单页面一致的格式：页面内边距、标题层级、卡片、表格、按钮、主题色
  function styleBlock(primary){
    return '<style>'
      +'.bh-page{display:block;visibility:visible;min-height:400px;height:100%;overflow-y:auto;box-sizing:border-box;padding:20px;color:var(--n-text-color,#1f2225);font-size:14px}'
      +'.bh-wrap{max-width:960px;margin:0 auto}'
      +'.bh-title{font-size:18px;font-weight:600;line-height:1.4;margin:0 0 16px}'
      +'.bh-card{background:var(--n-color,#fff);border:1px solid var(--n-border-color,#e5e7eb);border-radius:8px;padding:20px;margin-bottom:16px;box-shadow:0 1px 2px rgba(0,0,0,.04)}'
      +'.bh-card-title{font-size:15px;font-weight:600;margin:0 0 16px}'
      +'.bh-label{color:var(--n-text-color-3,#888);margin:0 0 8px}'
      +'.bh-btn{display:inline-flex;align-items:center;justify-content:center;min-height:34px;padding:0 16px;border-radius:6px;border:1px solid var(--n-border-color,#d9d9d9);background:transparent;color:inherit;cursor:pointer;font-size:14px}'
      +'.bh-btn:hover{border-color:'+primary+';color:'+primary+'}'
      +'.bh-btn-primary{background:'+primary+';border-color:'+primary+';color:#fff;width:100%;min-height:40px;font-size:15px}'
      +'.bh-btn-primary:hover{color:#fff;opacity:.9}'
      +'.bh-btn-sm{min-height:28px;padding:0 10px;font-size:13px;margin-left:8px}'
      +'.bh-amt{min-width:76px}'
      +'.bh-amt.on{border-color:'+primary+';color:'+primary+'}'
      +'.bh-input{width:100%;box-sizing:border-box;min-height:34px;padding:6px 12px;border:1px solid var(--n-border-color,#d9d9d9);border-radius:6px;background:transparent;color:inherit;font-size:14px}'
      +'.bh-table{width:100%;border-collapse:collapse;font-size:14px}'
      +'.bh-table th{text-align:left;font-weight:600;color:var(--n-text-color-2,#555);padding:10px 12px;border-bottom:1px solid var(--n-border-color,#e5e7eb);background:var(--n-table-header-color,rgba(0,0,0,.02));white-space:nowrap}'
      +'.bh-table td{padding:10px 12px;border-bottom:1px solid var(--n-border-color,#f0f0f0);vertical-align:middle}'
      +'.bh-table-wrap{overflow-x:auto}'
      +'.bh-tag{display:inline-block;padding:1px 8px;border-radius:4px;font-size:12px;border:1px solid var(--n-border-color,#d9d9d9)}'
      +'.bh-empty{color:var(--n-text-color-3,#888);text-align:center;padding:24px 0}'
      +'.bh-pager{display:flex;justify-content:flex-end;align-items:center;gap:8px;margin-top:12px;color:var(--n-text-color-3,#888)}'
      +'.bh-methods{display:flex;flex-direction:column;gap:8px}'+'.bh-method{display:flex;align-items:center;gap:10px;padding:12px 14px;border:1px solid var(--n-border-color,#d9d9d9);border-radius:6px;cursor:pointer}'+'.bh-method.on{border-color:'+primary+'}'+'.bh-method img{width:24px;height:24px;object-fit:contain}'+'.bh-qr{text-align:center;padding:8px 0}.bh-qr img{width:220px;height:220px}'+'.bh-tag-paid{color:#18a058;border-color:#18a058;font-weight:600}.bh-row-new td{background:rgba(24,160,88,.08)}.bh-notice{display:none;margin-bottom:16px;padding:10px 14px;border-radius:6px;border:1px solid '+primary+';color:'+primary+'}'
      +'</style>';
  }
  function orderItems(){
    var out=[];
    document.querySelectorAll('.n-menu-item-content').forEach(function(content){
      if(content.hasAttribute('data-bh-menu'))return;
      var text=(content.textContent||'').trim();
      if(text.indexOf('我的订单')>-1||text.indexOf('My Orders')>-1){
        out.push(content.closest('.n-menu-item')||content);
      }
    });
    return out;
  }
  function cloneItem(item,label,icon,attr,value){
    var clone=item.cloneNode(true);
    clone.querySelectorAll('[id]').forEach(function(el){el.removeAttribute('id');});
    var content=clone.classList&&clone.classList.contains('n-menu-item-content')?clone:clone.querySelector('.n-menu-item-content');
    if(!content)return null;
    content.setAttribute('data-bh-menu',attr);
    if(value)content.setAttribute('data-bh-page',value);
    content.classList.remove('n-menu-item-content--selected');
    var iconEl=content.querySelector('.n-menu-item-content__icon');
    if(!iconEl){
      iconEl=document.createElement('div');
      iconEl.className='n-menu-item-content__icon';
      iconEl.setAttribute('role','none');
      content.insertBefore(iconEl,content.firstChild);
    }
    iconEl.innerHTML=icon;
    iconEl.style.display='inline-flex';iconEl.style.alignItems='center';iconEl.style.justifyContent='center';iconEl.style.flex='none';
    // naive-ui 标题类名是 n-menu-item-content-header（单横线）；写错会导致整项 textContent 替换、图标被清掉
    var header=content.querySelector('.n-menu-item-content-header');
    if(header){
      var extra=header.querySelector('.n-menu-item-content-header__extra');
      header.textContent=label;
    }else{
      var replaced=false;
      Array.prototype.slice.call(content.childNodes).forEach(function(n){
        if(n.nodeType===3&&n.textContent.trim()&&!replaced){n.textContent=label;replaced=true;}
      });
      if(!replaced){var span=document.createElement('span');span.textContent=label;content.appendChild(span);}
    }
    content.querySelectorAll('.n-menu-item-content__arrow').forEach(function(el){el.remove();});
    return clone;
  }
  function ensureMenu(){
    try{
      orderItems().forEach(function(item){
        if(!item.parentNode)return;
        if(item.parentNode.querySelector('[data-bh-menu="item"]'))return;
        var anchor=item;
        Object.keys(PAGES).forEach(function(k){
          var menuItem=cloneItem(item,PAGES[k].label,ICONS[k],'item',k);
          if(!menuItem)return;
          anchor.parentNode.insertBefore(menuItem,anchor.nextSibling);
          anchor=menuItem;
        });
      });
    }catch(e){}
  }
  function applyActive(){
    document.querySelectorAll('[data-bh-menu="item"]').forEach(function(content){
      content.classList.toggle('n-menu-item-content--selected',content.getAttribute('data-bh-page')===activePage);
    });
    if(activePage){
      document.querySelectorAll('.n-menu-item-content--selected:not([data-bh-menu])').forEach(function(content){
        content.classList.remove('n-menu-item-content--selected');
      });
    }
  }
  function contentArea(){
    var area=document.querySelector('.n-layout-content');
    if(area)return area;
    var sider=document.querySelector('.n-layout-sider');
    if(sider&&sider.parentNode){
      var sibs=Array.prototype.slice.call(sider.parentNode.children).filter(function(c){return c!==sider;});
      if(sibs.length)return sibs[sibs.length-1];
    }
    return document.querySelector('main');
  }
  function notice(el,msg){
    var n=el.querySelector('.bh-notice');
    if(n){n.textContent=msg;n.style.display='block';}
  }
  function buildRecharge(){
    var el=document.createElement('div');
    el.setAttribute('data-bh-embed','recharge');
    el.className='bh-page';
    el.innerHTML=styleBlock(primaryColor())
      +'<div class="bh-wrap"><h2 class="bh-title">我的充值</h2>'
      +'<div class="bh-notice"></div>'
      +'<div class="bh-card"><h3 class="bh-card-title">账户充值</h3>'
      +'<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px"><span class="bh-label" style="margin:0">当前余额</span><span><span id="bh-bal" style="font-size:20px;font-weight:600">…</span><button id="bh-refresh" class="bh-btn bh-btn-sm">刷新</button></span></div>'
      +'<div style="display:flex;gap:32px;flex-wrap:wrap;margin-bottom:16px"><div><p class="bh-label">累计充值</p><div id="bh-total-recharge" style="font-size:16px;font-weight:600">…</div></div><div><p class="bh-label">累计消费</p><div id="bh-total-spend" style="font-size:16px;font-weight:600">…</div></div></div>'
      +'<p class="bh-label">充值金额</p><div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px">'
      +[50,100,200,500].map(function(a){return '<button class="bh-btn bh-amt" data-a="'+a+'">'+a+'元</button>';}).join('')
      +'</div><input id="bh-custom" class="bh-input" type="number" min="1" max="100000" step="0.01" placeholder="自定义金额（元，1–100000）">'
      +'<p class="bh-label" style="margin-top:16px">支付方式</p>'
      +'<div id="bh-methods" class="bh-methods"><div class="bh-empty">支付方式加载中…</div></div>'
      +'<div id="bh-qr" class="bh-qr" style="display:none"></div>'
      +'<button id="bh-pay" class="bh-btn bh-btn-primary" style="margin-top:16px">立即充值</button></div>'
      +'<div class="bh-card"><h3 class="bh-card-title">充值记录</h3><div class="bh-table-wrap"><table class="bh-table">'
      +'<thead><tr><th>创建时间</th><th>订单号</th><th>金额</th><th>支付方式</th><th>状态</th><th>支付时间</th><th style="text-align:right">操作</th></tr></thead>'
      +'<tbody id="bh-orders"><tr><td colspan="7" class="bh-empty">加载中…</td></tr></tbody></table></div>'
      +'<div class="bh-pager" id="bh-orders-pager"></div></div></div>';
    var amount=100,page=1,perPage=10,total=0;
    function mark(){
      el.querySelectorAll('.bh-amt').forEach(function(b){
        b.classList.toggle('on',+b.dataset.a===amount&&!el.querySelector('#bh-custom').value);
      });
    }
    el.querySelectorAll('.bh-amt').forEach(function(b){b.onclick=function(){amount=+b.dataset.a;el.querySelector('#bh-custom').value='';mark();};});
    el.querySelector('#bh-custom').oninput=mark; mark();
    if(!token()){el.querySelector('#bh-bal').textContent='请先登录';return el;}
    function loadBalance(){
      return api('/api/v1/user/balance/info').then(function(r){
        if(r&&r.data){
          el.querySelector('#bh-bal').textContent=yuan(r.data.balance);
          if(r.data.stats){
            el.querySelector('#bh-total-recharge').textContent=yuan(r.data.stats.total_recharge);
            el.querySelector('#bh-total-spend').textContent=yuan(r.data.stats.total_spend);
          }
        }else el.querySelector('#bh-bal').textContent='加载失败';
      }).catch(function(e){el.querySelector('#bh-bal').textContent='加载失败：'+((e&&e.message)||'请刷新重试');});
    }
    function loadAll(){return Promise.all([loadBalance(),loadOrders()]);}
    var statusText={0:'待支付',1:'已支付（已到账）',2:'已取消'};
    function loadOrders(){
      return api('/api/v1/user/balance/recharge/orders?page='+page+'&per_page='+perPage).then(function(r){
        var d=(r&&r.data)||{}; total=d.total||0;
        var firstPaidIdx=(d.orders||[]).findIndex(function(o){return o.status===1;});
        var rows=(d.orders||[]).map(function(o,idx){
          var ops=o.status===0
            ?'<button class="bh-btn bh-btn-sm" data-continue="'+esc(o.trade_no)+'" data-method="'+esc(o.payment_id||'')+'">继续支付</button><button class="bh-btn bh-btn-sm" data-cancel="'+esc(o.trade_no)+'">取消</button>'
            :'-';
          var isNew=o.status===1&&(idx===firstPaidIdx||(returnInfo&&returnInfo.tradeNo===o.trade_no));
          return '<tr'+(isNew?' class="bh-row-new"':'')+'><td>'+fmtTime(o.created_at)+'</td><td>'+esc(o.trade_no)+'</td><td>'+yuan(o.amount)+'</td><td>'+esc(o.payment_name||'-')+'</td><td><span class="bh-tag'+(o.status===1?' bh-tag-paid':'')+'">'+(statusText[o.status]||o.status)+'</span></td><td>'+(o.paid_at?fmtTime(o.paid_at):'-')+'</td><td style="text-align:right;white-space:nowrap">'+ops+'</td></tr>';
        }).join('');
        el.querySelector('#bh-orders').innerHTML=rows||'<tr><td colspan="7" class="bh-empty">暂无充值记录</td></tr>';
        var pages=Math.max(1,Math.ceil(total/perPage));
        el.querySelector('#bh-orders-pager').innerHTML='<span>共 '+total+' 条</span>'
          +'<button class="bh-btn bh-btn-sm" id="bh-oprev" '+(page<=1?'disabled':'')+'>上一页</button>'
          +'<span>'+page+' / '+pages+'</span>'
          +'<button class="bh-btn bh-btn-sm" id="bh-onext" '+(page>=pages?'disabled':'')+'>下一页</button>';
        var prev=el.querySelector('#bh-oprev'),next=el.querySelector('#bh-onext');
        if(prev)prev.onclick=function(){if(page>1){page--;loadOrders();}};
        if(next)next.onclick=function(){if(page<pages){page++;loadOrders();}};
        el.querySelectorAll('[data-continue]').forEach(function(b){b.onclick=function(){
          api('/api/v1/user/balance/recharge/continue',{method:'POST',body:JSON.stringify({trade_no:b.dataset.continue,method:+b.dataset.method||undefined})})
          .then(function(rr){handlePayResult(rr,b.dataset.continue);})
          .catch(function(e){alert((e&&e.message)||'继续支付失败');});
        };});
        el.querySelectorAll('[data-cancel]').forEach(function(b){b.onclick=function(){
          if(!confirm('确定取消该充值单？'))return;
          api('/api/v1/user/balance/recharge/cancel',{method:'POST',body:JSON.stringify({trade_no:b.dataset.cancel})})
          .then(function(){loadOrders();}).catch(function(){alert('取消失败');});
        };});
        // 回跳/待支付轮询到账：每3秒确认，最多约1分钟；到账后全量刷新并明确提示
        var orders=d.orders||[];
        var target=returnInfo&&returnInfo.tradeNo?orders.filter(function(o){return o.trade_no===returnInfo.tradeNo;})[0]:null;
        if(returnInfo){
          if(target&&target.status===1){
            notice(el,'充值成功，余额已更新：'+yuan(target.amount)+' 已到账（订单 '+target.trade_no+'）。');
            returnInfo=null;
          }else if(returnInfo.status==='TRADE_SUCCESS'){
            notice(el,'正在确认到账…');
          }
        }
        var pending=orders.filter(function(o){return o.status===0;});
        if(pollTimer){clearInterval(pollTimer);pollTimer=null;}
        if(pending.length&&activePage==='recharge'){
          var tries=0;
          pollTimer=setInterval(function(){
            if(activePage!=='recharge'||++tries>20){clearInterval(pollTimer);pollTimer=null;return;}
            pending.forEach(function(o){
              api('/api/v1/user/balance/check?trade_no='+encodeURIComponent(o.trade_no)).then(function(rr){
                if(rr&&rr.data===1){
                  clearInterval(pollTimer);pollTimer=null;
                  notice(el,'充值成功，余额已更新。');
                  loadAll();
                }
              }).catch(function(){});
            });
          },3000);
        }
      }).catch(function(){
        el.querySelector('#bh-orders').innerHTML='<tr><td colspan="7" class="bh-empty">加载失败，请刷新重试</td></tr>';
      });
    }
    loadAll();
    el.querySelector('#bh-refresh').onclick=function(){notice(el,'正在刷新最新数据…');loadAll().then(function(){notice(el,'数据已刷新。');});};
    var selectedMethod=null;
    function handlePayResult(r,tradeNo){
      if(r&&r.type===1&&r.data){location.href=r.data;return;}
      if(r&&r.type===0&&r.data){
        var qr=el.querySelector('#bh-qr');
        qr.style.display='block';
        qr.innerHTML='<p class="bh-label">请使用支付宝扫码支付</p>'
          +(r.qr_svg?'<img alt="支付二维码" src="data:image/svg+xml;base64,'+r.qr_svg+'">':'<p>'+esc(r.data)+'</p>')
          +'<p class="bh-label">支付完成后余额自动到账，可在充值记录中查看。</p>';
        qr.scrollIntoView({behavior:'smooth',block:'center'});
        loadOrders();
        return;
      }
      alert((r&&r.message)||'充值下单失败');
    }
    // 支付方式自动展示管理后台“支付配置”中启用的支付方式（名称与后台一致，后台增删/启停自动跟随）
    api('/api/v1/user/order/getPaymentMethod').then(function(r){
      var box=el.querySelector('#bh-methods');
      var methods=(r&&r.data)||[];
      if(!methods.length){box.innerHTML='<div class="bh-empty">暂无可用支付方式</div>';return;}
      box.innerHTML=methods.map(function(m,i){
        var icon=m.icon&&/^https?:\/\//.test(m.icon)?'<img src="'+esc(m.icon)+'" alt="">':'';
        var fee='';
        if(+m.handling_fee_fixed||+m.handling_fee_percent){
          fee='<span class="bh-label" style="margin:0 0 0 auto">手续费 '
            +(+m.handling_fee_percent?esc(m.handling_fee_percent)+'%':'')
            +(+m.handling_fee_fixed?' + '+yuan(m.handling_fee_fixed):'')+'</span>';
        }
        return '<label class="bh-method'+(i===0?' on':'')+'" data-id="'+esc(m.id)+'">'
          +'<input type="radio" name="bh-method" value="'+esc(m.id)+'"'+(i===0?' checked':'')+'>'
          +icon+'<span>'+esc(m.name)+'</span>'+fee+'</label>';
      }).join('');
      selectedMethod=+methods[0].id;
      box.querySelectorAll('.bh-method').forEach(function(label){
        label.onclick=function(){
          selectedMethod=+label.dataset.id;
          box.querySelectorAll('.bh-method').forEach(function(l){l.classList.toggle('on',l===label);});
          var radio=label.querySelector('input'); if(radio)radio.checked=true;
        };
      });
    }).catch(function(e){
      el.querySelector('#bh-methods').innerHTML='<div class="bh-empty">支付方式加载失败：'+esc((e&&e.message)||'请刷新重试')+'</div>';
    });
    el.querySelector('#bh-pay').onclick=function(){
      var custom=parseFloat(el.querySelector('#bh-custom').value);
      var yuanAmt=custom>0?custom:amount;
      if(!(yuanAmt>=1&&yuanAmt<=100000)){alert('充值金额须在 1–100000 元之间');return;}
      if(!selectedMethod){alert('暂无可用支付方式');return;}
      api('/api/v1/user/balance/recharge',{method:'POST',body:JSON.stringify({amount:Math.round(yuanAmt*100),method:selectedMethod})})
      .then(function(r){handlePayResult(r,r&&r.trade_no);})
      .catch(function(e){alert((e&&e.message)||'充值下单失败');});
    };
    return el;
  }
  function buildBalance(){
    var el=document.createElement('div');
    el.setAttribute('data-bh-embed','balance');
    el.className='bh-page';
    el.innerHTML=styleBlock(primaryColor())
      +'<div class="bh-wrap"><h2 class="bh-title">我的余额</h2>'
      +'<div class="bh-card"><div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px">'
      +'<div><p class="bh-label">当前余额</p><div id="bh-bal" style="font-size:28px;font-weight:600;line-height:1.2">…</div></div>'
      +'<span><button id="bh-refresh" class="bh-btn" style="min-width:80px;margin-right:8px">刷新</button><button id="bh-gorecharge" class="bh-btn" style="min-width:96px">去充值</button></span></div>'
      +'<div style="display:flex;gap:32px;flex-wrap:wrap;margin-top:16px">'
      +'<div><p class="bh-label">累计充值</p><div id="bh-total-recharge" style="font-size:16px;font-weight:600">…</div></div>'
      +'<div><p class="bh-label">累计消费</p><div id="bh-total-spend" style="font-size:16px;font-weight:600">…</div></div></div>'
      +'<p class="bh-label" style="margin:16px 0 0">余额用途：购买订阅时优先从余额扣款，余额不足时提示差额并引导充值补足。</p></div>'
      +'<div class="bh-card"><h3 class="bh-card-title">余额流水</h3><div class="bh-table-wrap"><table class="bh-table">'
      +'<thead><tr><th>时间</th><th>类型</th><th>金额</th><th>变动后余额</th><th>关联订单号</th><th>备注</th></tr></thead>'
      +'<tbody id="bh-logs"><tr><td colspan="7" class="bh-empty">加载中…</td></tr></tbody></table></div>'
      +'<div class="bh-pager" id="bh-logs-pager"></div></div></div>';
    el.querySelector('#bh-gorecharge').onclick=function(){activate('recharge',true);};
    el.querySelector('#bh-refresh').onclick=function(){if(token())load();};
    if(!token()){el.querySelector('#bh-bal').textContent='请先登录';return el;}
    var page=1,perPage=10,total=0;
    var typeText={recharge:'充值',purchase:'购买扣款',refund:'退款',adjust:'管理员调整'};
    function load(){
      api('/api/v1/user/balance/info?page='+page+'&per_page='+perPage).then(function(r){
        var d=(r&&r.data)||{}; total=d.logs_total||0;
        el.querySelector('#bh-bal').textContent=yuan(d.balance);
        if(d.stats){
          el.querySelector('#bh-total-recharge').textContent=yuan(d.stats.total_recharge);
          el.querySelector('#bh-total-spend').textContent=yuan(d.stats.total_spend);
        }
        var rows=(d.logs||[]).map(function(l,idx){
          var sign=l.amount>0?'+':'';
          var color=l.amount>0?'#18a058':(l.amount<0?'#d03050':'inherit');
          return '<tr'+(idx===0&&page===1?' class="bh-row-new"':'')+'><td>'+fmtTime(l.created_at)+'</td><td>'+esc(typeText[l.type]||l.type||'-')+'</td>'
            +'<td style="color:'+color+'">'+sign+yuan(l.amount)+'</td><td>'+yuan(l.balance_after)+'</td>'
            +'<td>'+esc(l.trade_no||'-')+'</td><td>'+esc(l.remark||'-')+'</td></tr>';
        }).join('');
        el.querySelector('#bh-logs').innerHTML=rows||'<tr><td colspan="6" class="bh-empty">暂无余额流水</td></tr>';
        var pages=Math.max(1,Math.ceil(total/perPage));
        el.querySelector('#bh-logs-pager').innerHTML='<span>共 '+total+' 条</span>'
          +'<button class="bh-btn bh-btn-sm" id="bh-lprev" '+(page<=1?'disabled':'')+'>上一页</button>'
          +'<span>'+page+' / '+pages+'</span>'
          +'<button class="bh-btn bh-btn-sm" id="bh-lnext" '+(page>=pages?'disabled':'')+'>下一页</button>';
        var prev=el.querySelector('#bh-lprev'),next=el.querySelector('#bh-lnext');
        if(prev)prev.onclick=function(){if(page>1){page--;load();}};
        if(next)next.onclick=function(){if(page<pages){page++;load();}};
      }).catch(function(){
        el.querySelector('#bh-bal').textContent='加载失败';
        el.querySelector('#bh-logs').innerHTML='<tr><td colspan="6" class="bh-empty">加载失败，请刷新重试</td></tr>';
      });
    }
    load();
    return el;
  }
  function copyText(text,btn){
    function done(){if(btn){var old=btn.textContent;btn.textContent='已复制';setTimeout(function(){btn.textContent=old;},1500);}}
    if(navigator.clipboard&&navigator.clipboard.writeText){
      navigator.clipboard.writeText(text).then(done).catch(function(){fallback();});
    }else fallback();
    function fallback(){
      var ta=document.createElement('textarea');
      ta.value=text;ta.style.position='fixed';ta.style.opacity='0';
      document.body.appendChild(ta);ta.select();
      try{document.execCommand('copy');done();}catch(e){alert('复制失败，请手动复制');}
      document.body.removeChild(ta);
    }
  }
  function buildAi(){
    var el=document.createElement('div');
    el.setAttribute('data-bh-embed','ai');
    el.className='bh-page';
    el.innerHTML=styleBlock(primaryColor())
      +'<style>.bh-grid{display:flex;gap:32px;flex-wrap:wrap}.bh-stat-num{font-size:18px;font-weight:600}.bh-mono{font-family:ui-monospace,Menlo,Consolas,monospace;word-break:break-all}.bh-code{width:100%;box-sizing:border-box;min-height:180px;padding:12px;border:1px solid var(--n-border-color,#d9d9d9);border-radius:6px;background:transparent;color:inherit;font-family:ui-monospace,Menlo,Consolas,monospace;font-size:13px;line-height:1.6}.bh-select{min-height:34px;padding:6px 12px;border:1px solid var(--n-border-color,#d9d9d9);border-radius:6px;background:transparent;color:inherit;font-size:14px}.bh-form-row{display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end}.bh-form-row>div{flex:1;min-width:180px}.bh-provider{font-size:14px;font-weight:600;margin:16px 0 8px}.bh-secret{display:none;margin-top:16px;padding:14px;border:1px solid #d97706;border-radius:6px}.bh-secret .bh-mono{font-size:14px;margin:8px 0}</style>'
      +'<div class="bh-wrap"><h2 class="bh-title">AI大模型</h2>'
      +'<div class="bh-notice"></div>'
      +'<div class="bh-card" id="bh-ai-noent" style="display:none"><h3 class="bh-card-title">尚未开通 AI 大模型权益</h3>'
      +'<p class="bh-label">开通 AI单项或组合套餐后，即可使用模型、创建应用密钥并查看用量。所有金额以人民币计价。</p>'
      +'<button id="bh-ai-goplan" class="bh-btn" style="min-width:120px">去选购套餐</button></div>'
      +'<div class="bh-card"><div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px">'
      +'<h3 class="bh-card-title" style="margin:0">AI额度总览</h3>'
      +'<button id="bh-ai-refresh" class="bh-btn" style="min-width:80px">刷新</button></div>'
      +'<div class="bh-grid" style="margin-top:16px" id="bh-ai-overview"><div class="bh-empty">加载中…</div></div>'
      +'<p class="bh-label" style="margin:16px 0 0">额度按人民币扣减；月额度按月清零，超额包保留到次月底。额度用完只停用 AI，不影响 VPN 连接。</p></div>'
      +'<div class="bh-card"><h3 class="bh-card-title">模型选择</h3>'
      +'<input id="bh-ai-search" class="bh-input" type="search" placeholder="搜索模型名称、模型ID或公司">'
      +'<div id="bh-ai-models"><div class="bh-empty">模型目录加载中…</div></div></div>'
      +'<div class="bh-card"><h3 class="bh-card-title">模型应用</h3>'
      +'<p class="bh-label">Base URL（OpenAI 兼容接口）</p>'
      +'<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center"><span id="bh-ai-baseurl" class="bh-mono">…</span>'
      +'<button id="bh-ai-copybase" class="bh-btn bh-btn-sm">复制</button></div>'
      +'<div class="bh-table-wrap" style="margin-top:16px"><table class="bh-table">'
      +'<thead><tr><th>名称</th><th>密钥前缀</th><th>月子额度</th><th>本月已用</th><th>模型范围</th><th>状态</th><th>最近使用</th><th style="text-align:right">操作</th></tr></thead>'
      +'<tbody id="bh-ai-keys"><tr><td colspan="8" class="bh-empty">加载中…</td></tr></tbody></table></div>'
      +'<h3 class="bh-card-title" style="margin-top:24px">新建应用密钥</h3>'
      +'<div class="bh-form-row"><div><p class="bh-label">应用名称</p><input id="bh-ai-keyname" class="bh-input" maxlength="64" placeholder="如 Cursor / Cherry Studio"></div>'
      +'<div><p class="bh-label">月子额度（元，留空不限）</p><input id="bh-ai-keyquota" class="bh-input" type="number" min="0" step="0.01" placeholder="如 50"></div></div>'
      +'<p class="bh-label" style="margin-top:16px">模型范围（可选，不选为全部模型；按住 Ctrl/Command 多选）</p>'
      +'<select id="bh-ai-keymodels" class="bh-input" multiple size="6"></select>'
      +'<button id="bh-ai-createkey" class="bh-btn" style="min-width:140px;margin-top:16px">创建密钥</button>'
      +'<div class="bh-secret" id="bh-ai-secret"><strong>密钥只显示一次，请立即复制保存</strong>'
      +'<div class="bh-mono" id="bh-ai-secret-text"></div>'
      +'<button id="bh-ai-copysecret" class="bh-btn bh-btn-sm" style="margin-left:0">复制密钥</button></div></div>'
      +'<div class="bh-card"><h3 class="bh-card-title">一键配置</h3>'
      +'<div class="bh-form-row"><div><p class="bh-label">应用 / 软件</p><select id="bh-ai-app" class="bh-select" style="width:100%">'
      +'<option value="cherry">Cherry Studio</option><option value="cursor">Cursor</option><option value="cline">Cline</option>'
      +'<option value="continue">Continue</option><option value="dify">Dify</option><option value="openwebui">OpenWebUI</option>'
      +'<option value="generic">通用（OpenAI 兼容）</option></select></div>'
      +'<div><p class="bh-label">模型</p><select id="bh-ai-tplmodel" class="bh-select" style="width:100%"></select></div></div>'
      +'<p class="bh-label" style="margin-top:16px">配置内容（新建密钥后自动填入明文；否则请把占位符替换为你的密钥）</p>'
      +'<textarea id="bh-ai-config" class="bh-code" readonly></textarea>'
      +'<button id="bh-ai-copyconfig" class="bh-btn" style="min-width:120px;margin-top:12px">复制配置</button></div>'
      +'<div class="bh-card"><h3 class="bh-card-title">用量日志</h3>'
      +'<div id="bh-ai-summary"><div class="bh-empty">加载中…</div></div>'
      +'<div class="bh-table-wrap" style="margin-top:16px"><table class="bh-table">'
      +'<thead><tr><th>时间</th><th>模型</th><th>接口</th><th>密钥ID</th><th>输入Token</th><th>输出Token</th><th>费用</th><th>状态</th></tr></thead>'
      +'<tbody id="bh-ai-usage"><tr><td colspan="8" class="bh-empty">加载中…</td></tr></tbody></table></div>'
      +'<div class="bh-pager" id="bh-ai-usage-pager"></div></div></div>';
    var models=[],keys=[],baseUrl='',plainKey='',usagePage=1,usagePerPage=10,usageTotal=0;
    el.querySelector('#bh-ai-goplan').onclick=function(){window.location.assign('/plan');};
    if(!token()){
      el.querySelector('#bh-ai-overview').innerHTML='<div class="bh-empty">请先登录</div>';
      return el;
    }
    function stat(label,value){
      return '<div><p class="bh-label">'+esc(label)+'</p><div class="bh-stat-num">'+esc(value)+'</div></div>';
    }
    function renderOverview(d){
      var ent=d.entitlement;
      el.querySelector('#bh-ai-noent').style.display=ent?'none':'block';
      if(!ent){
        el.querySelector('#bh-ai-overview').innerHTML='<div class="bh-empty">暂无 AI 权益</div>';
        return;
      }
      var keyLimit=ent.key_limit==null?'不限':String(ent.key_limit);
      el.querySelector('#bh-ai-overview').innerHTML=
        stat('套餐',ent.plan_name||'-')
        +stat('剩余额度',yuan(ent.remaining_cny_cents))
        +stat('本月额度',yuan(ent.quota_cny_cents))
        +stat('已用',yuan(ent.used_cny_cents))
        +stat('预留',yuan(ent.reserved_cny_cents))
        +stat('超额包',yuan(ent.extra_quota_cny_cents))
        +stat('到期',ent.expires_at?fmtTime(ent.expires_at):'-')
        +stat('并发',ent.concurrency==null?'不限':String(ent.concurrency))
        +stat('RPM',ent.rpm==null?'不限':String(ent.rpm))
        +stat('密钥数',keys.length+' / '+keyLimit);
    }
    function renderModels(){
      var q=(el.querySelector('#bh-ai-search').value||'').trim().toLowerCase();
      var list=models.filter(function(m){
        if(!q)return true;
        return ((m.name||'')+' '+(m.id||'')+' '+(m.provider||'')).toLowerCase().indexOf(q)>-1;
      });
      if(!list.length){el.querySelector('#bh-ai-models').innerHTML='<div class="bh-empty">暂无匹配模型</div>';return;}
      var groups={},order=[];
      list.forEach(function(m){
        var p=m.provider||'其他';
        if(!groups[p]){groups[p]=[];order.push(p);}
        groups[p].push(m);
      });
      el.querySelector('#bh-ai-models').innerHTML=order.map(function(p){
        var rows=groups[p].map(function(m){
          var caps=(m.capabilities||[]).join(' / ');
          return '<tr><td>'+esc(m.name||m.id)+'</td><td class="bh-mono">'+esc(m.id)+'</td>'
            +'<td><span class="bh-tag">'+esc(m.kind||m.category||'chat')+'</span></td>'
            +'<td>'+esc(m.context_length||'-')+'</td><td>'+esc(caps||'-')+'</td>'
            +'<td style="text-align:right;white-space:nowrap"><button class="bh-btn bh-btn-sm" data-copy-model="'+esc(m.id)+'">复制ID</button>'
            +'<button class="bh-btn bh-btn-sm" data-pick-model="'+esc(m.id)+'">选用</button></td></tr>';
        }).join('');
        return '<div class="bh-provider">'+esc(p)+'</div><div class="bh-table-wrap"><table class="bh-table">'
          +'<thead><tr><th>模型</th><th>模型ID</th><th>类型</th><th>上下文</th><th>能力</th><th style="text-align:right">操作</th></tr></thead>'
          +'<tbody>'+rows+'</tbody></table></div>';
      }).join('');
      el.querySelectorAll('[data-copy-model]').forEach(function(b){
        b.onclick=function(){copyText(b.getAttribute('data-copy-model'),b);};
      });
      el.querySelectorAll('[data-pick-model]').forEach(function(b){
        b.onclick=function(){
          var sel=el.querySelector('#bh-ai-tplmodel');
          sel.value=b.getAttribute('data-pick-model');
          renderConfig();
          el.querySelector('#bh-ai-config').scrollIntoView({behavior:'smooth',block:'center'});
        };
      });
    }
    function renderKeys(){
      var rows=keys.map(function(k){
        var scope=(k.allowed_models&&k.allowed_models.length)?k.allowed_models.join('、'):'全部模型';
        var ops=(k.enabled
          ?'<button class="bh-btn bh-btn-sm" data-key-disable="'+esc(k.id)+'">停用</button>'
          :'<button class="bh-btn bh-btn-sm" data-key-enable="'+esc(k.id)+'">启用</button>')
          +'<button class="bh-btn bh-btn-sm" data-key-delete="'+esc(k.id)+'">删除</button>';
        return '<tr><td>'+esc(k.name)+'</td><td class="bh-mono">'+esc(k.key_prefix||'-')+'…</td>'
          +'<td>'+(k.monthly_subquota_cny_cents==null?'不限':yuan(k.monthly_subquota_cny_cents))+'</td>'
          +'<td>'+yuan(k.used_cny_cents)+'</td><td>'+esc(scope)+'</td>'
          +'<td><span class="bh-tag'+(k.enabled?' bh-tag-paid':'')+'">'+(k.enabled?'启用':'停用')+'</span></td>'
          +'<td>'+(k.last_used_at?fmtTime(k.last_used_at):'-')+'</td>'
          +'<td style="text-align:right;white-space:nowrap">'+ops+'</td></tr>';
      }).join('');
      el.querySelector('#bh-ai-keys').innerHTML=rows||'<tr><td colspan="8" class="bh-empty">暂无应用密钥</td></tr>';
      [['disable','停用'],['enable','启用'],['delete','删除']].forEach(function(pair){
        el.querySelectorAll('[data-key-'+pair[0]+']').forEach(function(b){
          b.onclick=function(){
            if(pair[0]==='delete'&&!confirm('确定删除该密钥？删除后使用它的应用将立即失效。'))return;
            api('/api/v1/user/ai/keys/'+encodeURIComponent(b.getAttribute('data-key-'+pair[0]))+'/'+pair[0],{method:'POST'})
              .then(function(){loadOverview();})
              .catch(function(e){alert((e&&e.message)||(pair[1]+'失败'));});
          };
        });
      });
    }
    function renderSummary(summary){
      var s=summary||{};
      function table(title,rows,nameKey){
        var body=(rows||[]).map(function(r){
          return '<tr><td>'+esc(r[nameKey]||'-')+'</td><td>'+esc(r.request_count||0)+'</td><td>'+yuan(r.cost_cny_cents)+'</td></tr>';
        }).join('');
        return '<div style="flex:1;min-width:260px"><p class="bh-label">'+esc(title)+'</p><div class="bh-table-wrap"><table class="bh-table">'
          +'<thead><tr><th>名称</th><th>请求数</th><th>费用</th></tr></thead><tbody>'
          +(body||'<tr><td colspan="3" class="bh-empty">本月暂无用量</td></tr>')+'</tbody></table></div></div>';
      }
      el.querySelector('#bh-ai-summary').innerHTML=
        '<div class="bh-grid" style="margin-bottom:16px">'
        +stat('本月费用',yuan(s.month_cost_cny_cents))
        +stat('本月请求',String(s.request_count||0))
        +stat('输入Token',String(s.month_prompt_tokens||0))
        +stat('输出Token',String(s.month_completion_tokens||0))+'</div>'
        +'<div style="display:flex;gap:24px;flex-wrap:wrap">'
        +table('按模型汇总',s.by_model,'model')
        +table('按密钥汇总',s.by_key,'key_name')+'</div>';
    }
    function renderConfig(){
      var app=el.querySelector('#bh-ai-app').value;
      var model=el.querySelector('#bh-ai-tplmodel').value||'besthubs/balanced';
      var key=plainKey||'bh-sk-请替换为你的密钥';
      var base=baseUrl||'https://aaa.getbesthubs.com/v1';
      var text='';
      if(app==='cherry'){
        text=JSON.stringify({name:'BestHubs',type:'openai',apiKey:key,apiHost:base,models:[{id:model,name:model}]},null,2)
          +'\n\n在 Cherry Studio「设置 → 模型服务」新增 OpenAI 兼容服务商，填入以上 API 地址、密钥与模型ID。';
      }else if(app==='cursor'){
        text='Cursor → Settings → Models\n'
          +'OpenAI API Key: '+key+'\n'
          +'Override OpenAI Base URL: '+base+'\n'
          +'Add model: '+model+'\n'
          +'保存后在模型列表中启用该模型。';
      }else if(app==='cline'){
        text=JSON.stringify({apiProvider:'openai',openAiBaseUrl:base,openAiApiKey:key,openAiModelId:model},null,2)
          +'\n\n在 Cline 设置中选择 OpenAI Compatible，填入以上 Base URL、密钥与模型ID。';
      }else if(app==='continue'){
        text='name: BestHubs\nversion: 1.0.0\nschema: v1\nmodels:\n'
          +'  - name: '+model+'\n    provider: openai\n    model: '+model+'\n'
          +'    apiBase: '+base+'\n    apiKey: '+key+'\n';
      }else if(app==='dify'){
        text='Dify → 设置 → 模型供应商 → OpenAI-API-compatible\n'
          +'Endpoint URL: '+base+'\nAPI Key: '+key+'\nModel: '+model+'\n'
          +'保存后在应用中选择该模型。';
      }else if(app==='openwebui'){
        text='OPENAI_API_BASE_URL='+base+'\nOPENAI_API_KEY='+key+'\n'
          +'# 在 OpenWebUI「设置 → 外部连接」填入以上地址与密钥，模型选择 '+model;
      }else{
        text='OPENAI_BASE_URL='+base+'\nOPENAI_API_KEY='+key+'\nOPENAI_MODEL='+model+'\n\n'
          +'curl '+base+'/chat/completions \\\n'
          +'  -H "Authorization: Bearer '+key+'" \\\n'
          +'  -H "Content-Type: application/json" \\\n'
          +'  -d \'{"model":"'+model+'","messages":[{"role":"user","content":"你好"}]}\'';
      }
      el.querySelector('#bh-ai-config').value=text;
    }
    function loadOverview(){
      return api('/api/v1/user/ai/overview').then(function(r){
        var d=(r&&r.data)||{};
        models=d.models||[]; keys=d.keys||[]; baseUrl=d.ai_base_url||'';
        el.querySelector('#bh-ai-baseurl').textContent=baseUrl||'-';
        renderOverview(d);
        renderModels();
        renderKeys();
        renderSummary(d.usage_summary);
        var keyModels=el.querySelector('#bh-ai-keymodels');
        keyModels.innerHTML=models.map(function(m){
          return '<option value="'+esc(m.id)+'">'+esc((m.provider||'')+' · '+(m.name||m.id))+'</option>';
        }).join('');
        var tpl=el.querySelector('#bh-ai-tplmodel');
        var prev=tpl.value;
        tpl.innerHTML=models.map(function(m){
          return '<option value="'+esc(m.id)+'">'+esc((m.provider||'')+' · '+(m.name||m.id))+'</option>';
        }).join('');
        if(prev&&models.some(function(m){return m.id===prev;}))tpl.value=prev;
        renderConfig();
      }).catch(function(e){
        el.querySelector('#bh-ai-overview').innerHTML='<div class="bh-empty">加载失败：'+esc((e&&e.message)||'请刷新重试')+'</div>';
      });
    }
    function loadUsage(){
      return api('/api/v1/user/ai/usage?page='+usagePage+'&per_page='+usagePerPage).then(function(r){
        var d=(r&&r.data)||{}; usageTotal=d.total||0;
        var rows=(d.data||[]).map(function(u){
          return '<tr><td>'+fmtTime(u.created_at)+'</td><td class="bh-mono">'+esc(u.model_id||'-')+'</td>'
            +'<td>'+esc(u.endpoint||'-')+'</td><td>'+esc(u.ai_key_id||'内置')+'</td>'
            +'<td>'+esc(u.prompt_tokens||0)+'</td><td>'+esc(u.completion_tokens||0)+'</td>'
            +'<td>'+yuan(u.cost_cents)+'</td><td>'+esc(u.status||'-')+'</td></tr>';
        }).join('');
        el.querySelector('#bh-ai-usage').innerHTML=rows||'<tr><td colspan="8" class="bh-empty">暂无用量记录</td></tr>';
        var pages=Math.max(1,Math.ceil(usageTotal/usagePerPage));
        el.querySelector('#bh-ai-usage-pager').innerHTML='<span>共 '+usageTotal+' 条</span>'
          +'<button class="bh-btn bh-btn-sm" id="bh-ai-uprev" '+(usagePage<=1?'disabled':'')+'>上一页</button>'
          +'<span>'+usagePage+' / '+pages+'</span>'
          +'<button class="bh-btn bh-btn-sm" id="bh-ai-unext" '+(usagePage>=pages?'disabled':'')+'>下一页</button>';
        var prev=el.querySelector('#bh-ai-uprev'),next=el.querySelector('#bh-ai-unext');
        if(prev)prev.onclick=function(){if(usagePage>1){usagePage--;loadUsage();}};
        if(next)next.onclick=function(){if(usagePage<pages){usagePage++;loadUsage();}};
      }).catch(function(){
        el.querySelector('#bh-ai-usage').innerHTML='<tr><td colspan="8" class="bh-empty">加载失败，请刷新重试</td></tr>';
      });
    }
    el.querySelector('#bh-ai-search').oninput=renderModels;
    el.querySelector('#bh-ai-app').onchange=renderConfig;
    el.querySelector('#bh-ai-tplmodel').onchange=renderConfig;
    el.querySelector('#bh-ai-copybase').onclick=function(){copyText(baseUrl,this);};
    el.querySelector('#bh-ai-copyconfig').onclick=function(){copyText(el.querySelector('#bh-ai-config').value,this);};
    el.querySelector('#bh-ai-copysecret').onclick=function(){copyText(plainKey,this);};
    el.querySelector('#bh-ai-refresh').onclick=function(){
      notice(el,'正在刷新最新数据…');
      Promise.all([loadOverview(),loadUsage()]).then(function(){notice(el,'数据已刷新。');});
    };
    el.querySelector('#bh-ai-createkey').onclick=function(){
      var name=el.querySelector('#bh-ai-keyname').value.trim();
      if(!name){alert('请填写应用名称');return;}
      var quotaRaw=el.querySelector('#bh-ai-keyquota').value;
      var body={name:name};
      if(quotaRaw!==''){
        var quota=parseFloat(quotaRaw);
        if(!(quota>=0)){alert('月子额度不能为负数');return;}
        body.monthly_subquota_cny_cents=Math.round(quota*100);
      }
      var selected=Array.prototype.slice.call(el.querySelector('#bh-ai-keymodels').selectedOptions)
        .map(function(o){return o.value;});
      if(selected.length)body.allowed_models=selected;
      api('/api/v1/user/ai/keys',{method:'POST',body:JSON.stringify(body)}).then(function(r){
        var d=(r&&r.data)||{};
        plainKey=d.api_key||d.secret||'';
        if(plainKey){
          el.querySelector('#bh-ai-secret-text').textContent=plainKey;
          el.querySelector('#bh-ai-secret').style.display='block';
        }
        el.querySelector('#bh-ai-keyname').value='';
        el.querySelector('#bh-ai-keyquota').value='';
        loadOverview();
      }).catch(function(e){alert((e&&e.message)||'创建密钥失败');});
    };
    loadOverview();
    loadUsage();
    return el;
  }
  function mount(){
    var area=contentArea();
    if(!area)return false;
    Array.prototype.slice.call(area.children).forEach(function(child){
      if(child===container)return;
      if(!child.hasAttribute('data-bh-hidden')){
        child.setAttribute('data-bh-hidden',child.style.display||'');
        child.style.display='none';
      }
    });
    if(container&&container.parentNode!==area)area.appendChild(container);
    return true;
  }
  function activate(page,push){
    if(!PAGES[page]||!contentArea())return false;
    if(pollTimer){clearInterval(pollTimer);pollTimer=null;}
    activePage=page; pendingPage=null;
    if(container&&container.parentNode)container.parentNode.removeChild(container);
    container=page==='recharge'?buildRecharge():(page==='ai'?buildAi():buildBalance());
    if(!mount()){activePage=null;return false;}
    applyActive();
    document.title=PAGES[page].label+' - '+((window.settings&&window.settings.title)||originalTitle);
    if(push&&window.location.pathname!==PAGES[page].path){
      try{window.history.pushState(null,'',PAGES[page].path);}catch(e){}
    }
    return true;
  }
  function deactivate(){
    if(pollTimer){clearInterval(pollTimer);pollTimer=null;}
    if(!activePage&&!container)return;
    activePage=null;
    if(container&&container.parentNode)container.parentNode.removeChild(container);
    container=null;
    document.querySelectorAll('[data-bh-hidden]').forEach(function(el){
      el.style.display=el.getAttribute('data-bh-hidden')||'';
      el.removeAttribute('data-bh-hidden');
    });
    document.title=originalTitle;
    applyActive();
  }
  document.addEventListener('click',function(event){
    var content=event.target&&event.target.closest?event.target.closest('.n-menu-item-content'):null;
    if(!content)return;
    var kind=content.getAttribute('data-bh-menu');
    if(kind==='item'){
      event.preventDefault(); event.stopPropagation();
      if(activate(content.getAttribute('data-bh-page'),true)){
        var mask=document.querySelector('.n-drawer-mask');
        if(mask&&window.innerWidth<1024)mask.click();
      }
      return;
    }
    if(activePage)deactivate();
  },true);
  window.addEventListener('pageshow',function(event){
    if(event.persisted){
      // 浏览器前进/后退缓存恢复时脚本不重跑，必须重新拉取最新数据
      var page=activePage;
      Object.keys(PAGES).forEach(function(k){if(window.location.pathname===PAGES[k].path)page=k;});
      if(page)activate(page,false);
    }
  });
  window.addEventListener('popstate',function(){
    var page=null;
    Object.keys(PAGES).forEach(function(k){if(window.location.pathname===PAGES[k].path)page=k;});
    if(page)activate(page,false); else deactivate();
  });
  var scheduled=false;
  function schedule(){
    if(scheduled)return;
    scheduled=true;
    requestAnimationFrame(function(){
      scheduled=false;
      ensureMenu();
      if(pendingPage){
        if(document.querySelector('[data-bh-menu="item"]')&&contentArea())activate(pendingPage,true);
      }else if(activePage){
        mount(); applyActive();
      }
    });
  }
  ensureMenu();
  document.addEventListener('DOMContentLoaded',schedule);
  if(window.MutationObserver){
    new MutationObserver(schedule).observe(document.documentElement,{childList:true,subtree:true});
  }
})();
</script>
</body>

</html>