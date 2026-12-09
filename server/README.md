# BestHubs服务端（面板后端）

> 来源：基于 [cedar2025/Xboard](https://github.com/cedar2025/Xboard)（MIT 许可，HEAD `d826a3b`）改名而来，LICENSE 文件原样保留在本目录根目录。BestHubs对它做的改动：面板与默认主题改名、BestHubs品牌、Dockerfile 改为本地构建、新增 `compose.shtong.yaml`、部署走仓库根目录的 DEPLOY.md。artisan 命令仍叫 `xboard:install` / `xboard:update`（内部标识未改），订阅接口仍认 `flclash` UA。

## 是什么

- 后端：PHP 8.2+、Laravel 12、MySQL 5.7+、Redis、Horizon 队列、Sanctum 认证。
- 用户前端：Vue3 编译产物，随默认主题 `theme/shtong` 内置（`umi.js`）。
- 管理前端：React + Shadcn UI 编译产物，在 `public/assets/admin/`，是 git 子模块（cedar2025/xboard-admin-dist）——**克隆仓库必须带 `--recursive`，否则管理后台无文件**；已克隆的仓库补一句 `git submodule update --init`。
- 节点侧：Xboard-Node（另见根 DEPLOY.md 2.9 节），不包含在本目录。

## 部署

只看仓库根目录的 [DEPLOY.md](../DEPLOY.md)，不要看上游 Xboard 的文档：

- 主流程：PHP-FPM + Nginx 裸机部署，不用 Octane；目标机甲骨文大阪 AMD 实例（1 核 1GB），MySQL / Redis / PHP-FPM 均按 DEPLOY.md 1.3 节收紧，与现有微信线路共存。
- Docker 路径：`compose.shtong.yaml`（应用容器本地构建 + 外置 MySQL / Redis，均已按小内存收紧）；1GB 主机不推荐走 Docker。

## 环境配置

```bash
cp .env.example .env
php artisan key:generate
php artisan xboard:install
```

- `.env.example` 里的 `APP_KEY` 是空的，必须由 `key:generate` 生成；不要使用示例值、不要提交真实值。
- 关键变量：`APP_NAME`、`APP_URL`、`DB_*`（Docker 时 `DB_HOST=mysql`，裸机用 `127.0.0.1`）、`REDIS_*`、`MAIL_*`、`INSTALLED`。

## 目录

- `app/`、`config/`、`database/`、`routes/`：Laravel 后端。
- `theme/shtong/`：默认用户主题。
- `public/assets/admin/`：管理前端（子模块）。
- `plugins/`、`plugins-core/`：支付等插件（AlipayF2f、Epay、Mgate、Coinbase、CoinPayments、Btcpay、Stripe）。
- `docs/`：上游文档（英文，仅供参考；部署以根 DEPLOY.md 为准）。
- 上游的 `compose.*.sample.yaml` 是 Xboard 原版示例，仅供参考；shtong 用 `compose.shtong.yaml`。
