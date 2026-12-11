# 客户端流量上报（用户×节点×日）— v0.1.18 实施规格

> 服务端已先行部署（迁移 `2026_12_12_000002`、接口与读端齐全）。
> 本轮只做服务端；客户端实现进 v0.1.18，与配置同步同一包出，不要单独打 tag。
> 本机无 Flutter/Dart 工具链，客户端代码本轮未写、未编译、未验证——按下述规格在有
> 工具链的机器上实现，并跑文末验收清单。

## 为什么必须客户端上报

- 线上实测（2026-12-11）：`v2_stat_server` 全站只有 1 行——大阪-01（节点 176）
  2.21 MB；`v2_stat_user` 只有用户 4 的同一笔 2.21 MB。
- 唯一写入这两张表的路径是节点侧 Xboard-Node 上报（`UniProxyController::push` →
  `ServerService::processTraffic` → `TrafficFetchJob`/`StatUserJob`/`StatServerJob`）。
- 全站 170 个节点里只有大阪-01 装了 Xboard-Node（`machine_id=2`，唯一机器）；
  其余 169 个是上游订阅（`upstream_subscription_id=2`，`node_count=169`）导入的
  第三方节点，`machine_id` 为空、没有 token、没有向面板上报流量的通道。
  节点侧上报这条路对它们根本走不通，不要再尝试。
- 客户端（mihomo 内核）知道流量走了哪个出口节点：每条连接（`TrackerInfo`）有
  累计 `upload`/`download` 和 `chains`（最后一个是出口节点），这是唯一可信的分摊源。
  延迟上报（`POST /api/v1/user/servers/report-latency`，线上已有 42 条、覆盖 39 个
  节点、3 个用户）已证明客户端→面板的通道是通的。

## 服务端接口（已部署）

### 上报：POST /api/v1/user/servers/report-traffic

- 鉴权：与延迟上报同一用户中间件（未登录 403）；节流 `throttle:30,1`。
- Body：

```json
{
  "device_key": "550e8400-e29b-41d4-a716-446655440000",
  "reports": [
    {"server_id": 6, "date": "2026-12-11", "u_cum": 123456, "d_cum": 7890123}
  ]
}
```

- `device_key`：客户端生成并持久化的每设备稳定标识（UUID 即可，64 字符内、
  `[A-Za-z0-9][A-Za-z0-9_-]*`）。不是凭据，只用于分区去重；多设备各自求和。
- `date`：`Y-m-d`，按面板时区（Asia/Shanghai）的日期。接受今天及往前 7 天；
  未来或更早的日期会被跳过（不报错、不入库）。
- `u_cum` / `d_cum`：**累计值**——本设备、本日、在该节点到当前为止的上下行
  字节数（不是增量）。单值上限 1 TiB，超限整批 422；每批最多 200 条。
- 服务端语义（`UserServerTrafficService::recordBatch`）：按（用户，节点，设备，日）
  只保留累计最大值（高水位），日汇总 = 各设备高水位之和。重发、重试、崩溃重启
  都不会重复计费；换节点各算各的；离线后补报按日期归位。
- 返回：`{accepted, skipped, servers}`，不回显任何隐私明细。
- 只接受该用户可见的节点（与延迟上报同一 `ServerService::getAvailableServers`
  口径）；不可见的 server_id 被跳过。

### 读取：GET /api/v1/user/stat/vpnUsageByNode?range=7d|30d|today|all

- 只返回登录用户自己的、且可见节点的数据。字段：`id/name/type/upload/download/
  total/has_data`。未上报节点 `total=0、has_data=false`，前端据此显示
  “该节点暂无上报数据”，绝不把全站流量摊派到节点上。
- 管理后台按节点接口（`vpnUsageNodes`）已并入 `client_range_total /
  client_today / client_last7d / client_last30d / source（node|client|both|none）`；
  总览口径仍只用节点侧上报，两边不相加（大阪-01 否则会被重复计算）。

## 客户端实现要点（v0.1.18）

1. **数据源**：`ConnectionLog` / `TrackerInfo`：每条连接的累计 `upload`/`download`
   + `chains.last` 为出口节点名。跳过 `GLOBAL`/`DIRECT`/空链的连接（直连流量
   不计入任何节点）。
2. **累计口径**：按（出口节点名，Asia/Shanghai 日期）维护累计字节。
   - 连接关闭时，把该连接最终的 `upload`/`download` 计入对应（节点，日）累计；
   - 定时上报时，把仍在打开的连接的当前累计也计入快照（服务端取最大值，重发安全）。
   - 累计值必须持久化（复用现有持久化方式，参考延迟上报的 `Preferences` 用法，
     不要新引入存储），否则 App 重启后累计从 0 重计：服务端只取最大值，重启后
     的新增流量在超过重启前的高水位之前都不会被计入（已上报的最大值本身不丢，
     但重启后的流量会被漏记）。
   - 崩溃瞬间仍在打开的连接的在途字节会丢失，这是可接受的已知缺口，写进更新说明。
3. **上报时机**：VPN 连接期间每 5 分钟一次 + 内核停止时一次；fire-and-forget，
   复用 `_flushLatencyReport`（`client/lib/providers/actions/proxies.dart`）的模式：
   失败只记日志，绝不弹框、绝不影响连接。
4. **守卫条件**（与 `_flushLatencyReport` 完全一致）：当前 profile 必须是 URL 类型
   且含已保存的订阅 token、有 `authData`、有 baseUrl；否则直接返回。
5. **节点映射**：复用延迟上报的办法——`client.serverFetch()` 取面板节点列表，
   用现有 `mapLatencyResults` 同类的名字→`server_id` 映射；面板不认识的名字跳过。
6. **新 API**：在 `XboardApiClient`（`client/lib/features/xboard/api_client.dart`）
   `reportLatency` 旁加 `reportTraffic({required String deviceKey, required
   List<TrafficReportEntry> entries})`，POST 同一 baseUrl 的
   `/api/v1/user/servers/report-traffic`，`entries` 的 `toJson()` 为
   `{server_id, date, u_cum, d_cum}`。
7. **展示**：账号页用量统计区（`5513d60` 建的 Usage section）在现有今日/本月/
   本周期数字之外，加“按节点”分段，调 `vpnUsageByNode?range=30d`；
   `has_data=false` 的行显示“暂无上报数据”。个人中心“我的流量”页的按节点卡片
   服务端已建好（读同一接口），客户端只改账号页。
8. **不要碰**：智能分流规则与订阅生成逻辑。

## v0.1.18 验收清单（有 Flutter 工具链的机器上跑）

- [ ] `flutter analyze` 通过；相关 `flutter test` 通过。
- [ ] 真机/模拟器：连一个上游节点（如香港节点）产生流量，等一个上报周期后，
      管理后台“用量统计”→按节点表该节点“客户端上报”列出现非零数、`来源`为
      `client`；大阪-01 若同时走节点侧上报应为 `both`。
- [ ] 个人中心“我的流量”→按节点卡片：上报过的节点有数，未上报的显示
      “暂无上报数据”；账号页用量统计同。
- [ ] 断网后恢复：累计值继续上报，不重复计费（管理后台数字不跳变两倍）。
- [ ] 换节点：旧节点累计冻结、新节点开始累计，两节点各有数。
- [ ] 未登录/换号：不上报他人节点（服务端已做可见性校验，此处只确认客户端
      不在未登录时调用接口）。

## 已知限制

- 旧版客户端（≤v0.1.17）不报数：页面如实显示“暂无上报数据”，服务端不做任何摊派。
- 客户端上报是用户自报数据：单值 1 TiB 上限 + 可见节点校验 + 节流是现有防刷手段；
  若将来出现刷量，先收紧上限与频次，不要直接信任它做计费扣量。
- 保留期 2 个月（`ResetLog` 与 `v2_stat_server` 一致）。
