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
  var btn=document.createElement('button');
  btn.textContent='余额充值';
  btn.style.cssText='position:fixed;right:16px;bottom:16px;z-index:9999;background:#0f766e;color:#fff;border:0;border-radius:999px;padding:10px 18px;font-size:14px;cursor:pointer;box-shadow:0 4px 16px rgba(0,0,0,.25)';
  btn.onclick=openPanel;
  document.body.appendChild(btn);
  function openPanel(){
    if(!token()){alert('请先登录');return;}
    var old=document.getElementById('bh-balance-panel'); if(old)old.remove();
    var panel=document.createElement('div');
    panel.id='bh-balance-panel';
    panel.style.cssText='position:fixed;right:16px;bottom:64px;z-index:9999;width:320px;max-width:92vw;background:#fff;color:#111;border-radius:12px;box-shadow:0 8px 32px rgba(0,0,0,.3);padding:16px;font-size:14px';
    panel.innerHTML='<div style="display:flex;justify-content:space-between;align-items:center"><b>我的余额</b><span id="bh-bal" style="font-size:18px;color:#0f766e">…</span></div>'
      +'<div style="margin:12px 0;display:flex;gap:8px;flex-wrap:wrap">'
      +[50,100,200,500].map(function(a){return '<button class="bh-amt" data-a="'+a+'" style="padding:6px 12px;border:1px solid #ddd;border-radius:8px;background:#f8fafc;cursor:pointer">'+a+'元</button>';}).join('')
      +'</div><input id="bh-custom" type="number" min="1" placeholder="自定义金额（元）" style="width:100%;box-sizing:border-box;padding:8px;border:1px solid #ddd;border-radius:8px">'
      +'<select id="bh-method" style="width:100%;margin-top:8px;padding:8px;border:1px solid #ddd;border-radius:8px"></select>'
      +'<button id="bh-pay" style="width:100%;margin-top:12px;background:#0f766e;color:#fff;border:0;border-radius:8px;padding:10px;cursor:pointer">立即充值</button>'
      +'<div id="bh-logs" style="margin-top:12px;max-height:160px;overflow:auto;color:#555"></div>'
      +'<button id="bh-close" style="width:100%;margin-top:8px;background:none;border:0;color:#888;cursor:pointer">关闭</button>';
    document.body.appendChild(panel);
    var amount=100;
    panel.querySelectorAll('.bh-amt').forEach(function(b){b.onclick=function(){amount=+b.dataset.a;panel.querySelector('#bh-custom').value='';};});
    panel.querySelector('#bh-close').onclick=function(){panel.remove();};
    api('/api/v1/user/balance/info').then(function(r){
      if(r&&r.data){panel.querySelector('#bh-bal').textContent=yuan(r.data.balance);
        panel.querySelector('#bh-logs').innerHTML=(r.data.logs||[]).map(function(l){
          return '<div style="display:flex;justify-content:space-between;padding:4px 0;border-bottom:1px solid #f1f5f9"><span>'+(l.remark||l.type)+'</span><span>'+(l.amount>0?'+':'')+yuan(l.amount)+'</span></div>';
        }).join('')||'<div>暂无流水</div>';}
    });
    api('/api/v1/user/order/getPaymentMethod').then(function(r){
      var sel=panel.querySelector('#bh-method');
      (r&&r.data||[]).forEach(function(m){var o=document.createElement('option');o.value=m.id;o.textContent=m.name;sel.appendChild(o);});
    });
    panel.querySelector('#bh-pay').onclick=function(){
      var custom=parseFloat(panel.querySelector('#bh-custom').value);
      var yuanAmt=custom>0?custom:amount;
      api('/api/v1/user/balance/recharge',{method:'POST',body:JSON.stringify({amount:Math.round(yuanAmt*100),method:+panel.querySelector('#bh-method').value})})
      .then(function(r){
        if(r&&r.type===1&&r.data){location.href=r.data;}
        else if(r&&r.type===0&&r.data){location.href=r.data;}
        else alert((r&&r.message)||'充值下单失败');
      });
    };
  }
})();
</script>
</body>

</html>