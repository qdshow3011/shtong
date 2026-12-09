<!DOCTYPE html>
<html lang="zh-CN">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>上游订阅导入 - {{ $title }}</title>
  <style>
    :root { color-scheme: light; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", "Microsoft YaHei", sans-serif; }
    * { box-sizing: border-box; }
    body { margin: 0; background: #f6f7f9; color: #17202a; }
    .wrap { max-width: 1180px; margin: 0 auto; padding: 28px 20px 56px; }
  </style>
</head>
<body>
  <!-- 独立页仅作直达兜底；正常入口在后台左侧“节点管理”子菜单，嵌入框架右侧内容区。 -->
  <main class="wrap">
    @include('admin-upstream-subscription-content', ['secure_path' => $secure_path, 'embedded' => false])
  </main>
</body>
</html>
