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
  // “余额充值”一级菜单：用户端为编译资产、无源码，故在壳页面注入：克隆左侧
  // “我的订单”菜单项（样式/图标/缩进/hover 一致）改名为余额充值，点击后把充值
  // 界面嵌入框架右侧内容区（左侧菜单与顶栏保留），URL 为 /recharge。
  var LABEL='余额充值';
  var PATH='/recharge';
  var embedActive=false, pendingEmbed=false, container=null;
  var originalTitle=document.title;
  if(window.location.pathname===PATH){
    pendingEmbed=true;
    try{window.history.replaceState(null,'','/dashboard');}catch(e){}
  }
  function token(){
    var stores=[sessionStorage,localStorage];
    for(var s=0;s<stores.length;s++){
      for(var i=0;i<stores[s].length;i++){
        var k=stores[s].key(i);
        if(k&&k.indexOf('access_token')>-1){
          var v=stores[s].getItem(k);
          try{var j=JSON.parse(v); if(typeof j==='string')return j; if(j&&j.value)return j.value;}catch(e){}
          if(v)return v;
        }
      }
    }
    return null;
  }
  function api(path,opts){
    opts=opts||{}; opts.headers=Object.assign({'Content-Type':'application/json','Authorization':token()||''},opts.headers||{});
    return fetch(path,opts).then(function(r){return r.json();});
  }
  function yuan(c){return '¥'+(c/100).toFixed(2);}
  function esc(t){return String(t==null?'':t).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];});}
  function orderItems(){
    var out=[];
    document.querySelectorAll('.n-menu-item-content').forEach(function(content){
      if(content.hasAttribute('data-bh-recharge-menu'))return;
      var text=(content.textContent||'').trim();
      if(text.indexOf('我的订单')>-1||text.indexOf('My Orders')>-1){
        out.push(content.closest('.n-menu-item')||content);
      }
    });
    return out;
  }
  function ensureMenu(){
    try{
      orderItems().forEach(function(item){
        if(!item.parentNode)return;
        if(item.parentNode.querySelector('[data-bh-recharge-menu]'))return;
        var clone=item.cloneNode(true);
        clone.querySelectorAll('[id]').forEach(function(el){el.removeAttribute('id');});
        var content=clone.classList&&clone.classList.contains('n-menu-item-content')?clone:clone.querySelector('.n-menu-item-content');
        if(!content)return;
        content.setAttribute('data-bh-recharge-menu','1');
        content.classList.remove('n-menu-item-content--selected');
        var header=content.querySelector('.n-menu-item-content__header');
        if(header)header.textContent=LABEL; else content.textContent=LABEL;
        item.parentNode.insertBefore(clone,item.nextSibling);
      });
    }catch(e){}
  }
  function contentArea(){
    return document.querySelector('.n-layout-content');
  }
  function applyActive(){
    document.querySelectorAll('[data-bh-recharge-menu]').forEach(function(content){
      content.classList.toggle('n-menu-item-content--selected',embedActive);
    });
    if(embedActive){
      document.querySelectorAll('.n-menu-item-content--selected:not([data-bh-recharge-menu])').forEach(function(content){
        content.classList.remove('n-menu-item-content--selected');
      });
    }
  }
  function buildPanel(){
    var el=document.createElement('div');
    el.setAttribute('data-bh-recharge-embed','1');
    el.style.cssText='height:100%;overflow-y:auto;box-sizing:border-box;padding:20px;color:var(--n-text-color,#111)';
    el.innerHTML='<div style="max-width:640px;margin:0 auto;background:var(--n-color,#fff);border:1px solid var(--n-border-color,#e5e7eb);border-radius:12px;padding:20px;box-shadow:0 2px 12px rgba(0,0,0,.06)">'
      +'<div style="display:flex;justify-content:space-between;align-items:center"><b style="font-size:16px">我的余额</b><span id="bh-bal" style="font-size:20px;color:#0f766e">…</span></div>'
      +'<div style="margin:16px 0 8px;color:#888">充值金额</div>'
      +'<div style="display:flex;gap:8px;flex-wrap:wrap">'
      +[50,100,200,500].map(function(a){return '<button class="bh-amt" data-a="'+a+'" style="padding:8px 16px;border:1px solid var(--n-border-color,#ddd);border-radius:8px;background:transparent;color:inherit;cursor:pointer;font-size:14px">'+a+'元</button>';}).join('')
      +'</div><input id="bh-custom" type="number" min="1" placeholder="自定义金额（元）" style="width:100%;box-sizing:border-box;margin-top:12px;padding:9px;border:1px solid var(--n-border-color,#ddd);border-radius:8px;background:transparent;color:inherit">'
      +'<div style="margin:16px 0 8px;color:#888">支付方式</div>'
      +'<select id="bh-method" style="width:100%;padding:9px;border:1px solid var(--n-border-color,#ddd);border-radius:8px;background:transparent;color:inherit"></select>'
      +'<button id="bh-pay" style="width:100%;margin-top:16px;background:#0f766e;color:#fff;border:0;border-radius:8px;padding:11px;cursor:pointer;font-size:15px">立即充值</button>'
      +'<div style="margin:20px 0 8px;color:#888">余额流水</div>'
      +'<div id="bh-logs"></div></div>';
    var amount=100;
    function mark(){
      el.querySelectorAll('.bh-amt').forEach(function(b){
        var on=+b.dataset.a===amount&&!el.querySelector('#bh-custom').value;
        b.style.borderColor=on?'#0f766e':'';
        b.style.color=on?'#0f766e':'';
      });
    }
    el.querySelectorAll('.bh-amt').forEach(function(b){b.onclick=function(){amount=+b.dataset.a;el.querySelector('#bh-custom').value='';mark();};});
    el.querySelector('#bh-custom').oninput=mark;
    mark();
    if(!token()){
      el.querySelector('#bh-bal').textContent='请先登录';
      return el;
    }
    api('/api/v1/user/balance/info').then(function(r){
      if(r&&r.data){
        el.querySelector('#bh-bal').textContent=yuan(r.data.balance);
        el.querySelector('#bh-logs').innerHTML=(r.data.logs||[]).map(function(l){
          return '<div style="display:flex;justify-content:space-between;padding:7px 0;border-bottom:1px solid var(--n-border-color,#f1f5f9)"><span>'+esc(l.remark||l.type)+'</span><span>'+(l.amount>0?'+':'')+yuan(l.amount)+'</span></div>';
        }).join('')||'<div style="color:#888">暂无流水</div>';
      }
    }).catch(function(){});
    api('/api/v1/user/order/getPaymentMethod').then(function(r){
      var sel=el.querySelector('#bh-method');
      (r&&r.data||[]).forEach(function(m){var o=document.createElement('option');o.value=m.id;o.textContent=m.name;sel.appendChild(o);});
    }).catch(function(){});
    el.querySelector('#bh-pay').onclick=function(){
      var custom=parseFloat(el.querySelector('#bh-custom').value);
      var yuanAmt=custom>0?custom:amount;
      api('/api/v1/user/balance/recharge',{method:'POST',body:JSON.stringify({amount:Math.round(yuanAmt*100),method:+el.querySelector('#bh-method').value})})
      .then(function(r){
        if(r&&(r.type===1||r.type===0)&&r.data){location.href=r.data;}
        else alert((r&&r.message)||'充值下单失败');
      }).catch(function(){alert('充值下单失败');});
    };
    return el;
  }
  function mount(){
    var area=contentArea();
    if(!area)return false;
    Array.prototype.slice.call(area.children).forEach(function(child){
      if(child===container)return;
      if(!child.hasAttribute('data-bh-recharge-hidden')){
        child.setAttribute('data-bh-recharge-hidden',child.style.display||'');
        child.style.display='none';
      }
    });
    if(!container)container=buildPanel();
    if(container.parentNode!==area)area.appendChild(container);
    return true;
  }
  function activate(push){
    if(!contentArea())return false;
    embedActive=true; pendingEmbed=false;
    if(!mount()){embedActive=false;return false;}
    applyActive();
    document.title=LABEL+' - '+((window.settings&&window.settings.title)||originalTitle);
    if(push&&window.location.pathname!==PATH){
      try{window.history.pushState(null,'',PATH);}catch(e){}
    }
    return true;
  }
  function deactivate(){
    if(!embedActive&&!container)return;
    embedActive=false;
    if(container&&container.parentNode)container.parentNode.removeChild(container);
    container=null;
    document.querySelectorAll('[data-bh-recharge-hidden]').forEach(function(el){
      el.style.display=el.getAttribute('data-bh-recharge-hidden')||'';
      el.removeAttribute('data-bh-recharge-hidden');
    });
    document.title=originalTitle;
    applyActive();
  }
  document.addEventListener('click',function(event){
    var content=event.target&&event.target.closest?event.target.closest('.n-menu-item-content'):null;
    if(!content)return;
    if(content.hasAttribute('data-bh-recharge-menu')){
      event.preventDefault(); event.stopPropagation();
      if(activate(true)){
        var mask=document.querySelector('.n-drawer-mask');
        if(mask&&window.innerWidth<1024)mask.click();
      }
      return;
    }
    if(embedActive)deactivate();
  },true);
  window.addEventListener('popstate',function(){
    if(window.location.pathname===PATH){activate(false);}
    else deactivate();
  });
  var scheduled=false;
  function schedule(){
    if(scheduled)return;
    scheduled=true;
    requestAnimationFrame(function(){
      scheduled=false;
      ensureMenu();
      if(pendingEmbed){
        if(document.querySelector('[data-bh-recharge-menu]')&&contentArea())activate(true);
      }else if(embedActive){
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