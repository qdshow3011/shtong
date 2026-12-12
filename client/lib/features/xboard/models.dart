import 'package:shtong/models/profile.dart';

/// Plain data classes for the Xboard panel API (see
/// research/xboard-inventory.md section 5). They are plain classes with
/// manual fromJson on purpose: the module needs no build_runner output.
int xboardAsInt(Object? value, [int fallback = 0]) {
  if (value is int) return value;
  if (value is num) return value.toInt();
  if (value is String) return int.tryParse(value) ?? fallback;
  return fallback;
}

int? xboardAsNullableInt(Object? value) {
  if (value == null) return null;
  if (value is int) return value;
  if (value is num) return value.toInt();
  if (value is String) return int.tryParse(value);
  return null;
}

String xboardAsString(Object? value, [String fallback = '']) {
  if (value is String) return value;
  if (value == null) return fallback;
  return value.toString();
}

bool xboardAsBool(Object? value, [bool fallback = false]) {
  if (value is bool) return value;
  if (value is num) return value != 0;
  if (value is String) return value == '1' || value.toLowerCase() == 'true';
  return fallback;
}

List<String> xboardAsStringList(Object? value) {
  if (value is List) {
    return [for (final item in value) item.toString()];
  }
  if (value is String && value.isNotEmpty) {
    return [
      for (final item in value.split(RegExp(r'[,|]')))
        if (item.trim().isNotEmpty) item.trim(),
    ];
  }
  return const [];
}

double xboardAsDouble(Object? value, [double fallback = 0]) {
  if (value is num) return value.toDouble();
  if (value is String) return double.tryParse(value) ?? fallback;
  return fallback;
}

double? xboardAsNullableDouble(Object? value) {
  if (value == null) return null;
  if (value is num) return value.toDouble();
  if (value is String) return double.tryParse(value);
  return null;
}

/// Panel timestamps arrive as epoch seconds, epoch milliseconds, or ISO
/// strings depending on the endpoint; all become epoch seconds, 0 unknown.
int xboardAsEpochSeconds(Object? value) {
  if (value is num) {
    final raw = value.toInt();
    return raw > 100000000000 ? raw ~/ 1000 : raw;
  }
  if (value is String && value.isNotEmpty) {
    final parsed = int.tryParse(value);
    if (parsed != null) return xboardAsEpochSeconds(parsed);
    final date = DateTime.tryParse(value);
    if (date != null) return date.millisecondsSinceEpoch ~/ 1000;
  }
  return 0;
}

Map<String, Object?>? xboardAsMap(Object? value) {
  if (value is Map<String, Object?>) return value;
  if (value is Map) {
    return {for (final e in value.entries) e.key.toString(): e.value};
  }
  return null;
}

/// Amounts the panel returns are in fen (cents); a yuan is 100 fen.
/// The panel's PlanResource multiplies the stored yuan price by 100, so the
/// API value is fen, not li: display it divided by 100.
String formatCents(int cents, {String symbol = '¥'}) {
  return '$symbol${(cents / 100).toStringAsFixed(2)}';
}

String formatSignedCents(int cents) {
  return cents < 0 ? '-${formatCents(-cents)}' : '+${formatCents(cents)}';
}

/// Parses a yuan amount the user typed into fen; null when it is not a
/// positive amount with at most two decimal places.
int? xboardYuanToCents(String raw) {
  final match = RegExp(r'^(\d+)(?:\.(\d{1,2}))?$').firstMatch(raw.trim());
  if (match == null) return null;
  final yuan = int.tryParse(match.group(1)!);
  if (yuan == null) return null;
  final cents = yuan * 100 + int.parse((match.group(2) ?? '').padRight(2, '0'));
  return cents > 0 ? cents : null;
}

String formatBytes(int bytes) {
  const units = ['B', 'KB', 'MB', 'GB', 'TB'];
  var value = bytes.toDouble();
  var unit = 0;
  while (value >= 1024 && unit < units.length - 1) {
    value /= 1024;
    unit++;
  }
  return '${value.toStringAsFixed(value >= 100 || unit == 0 ? 0 : 2)} ${units[unit]}';
}

class XboardPlan {
  const XboardPlan({
    required this.id,
    required this.name,
    this.content = '',
    this.monthPrice,
    this.quarterPrice,
    this.halfYearPrice,
    this.yearPrice,
    this.twoYearPrice,
    this.threeYearPrice,
    this.onetimePrice,
    this.resetPrice,
    this.transferEnable = 0,
    this.speedLimit,
    this.deviceLimit,
    this.capacityLimit,
    this.resetTrafficMethod,
    this.show = true,
    this.sell = true,
    this.renew = true,
    this.productType = '',
    this.aiQuotaCents,
    this.aiKeyLimit,
  });

  factory XboardPlan.fromJson(Map<String, Object?> json) {
    return XboardPlan(
      id: xboardAsInt(json['id']),
      name: xboardAsString(json['name']),
      content: xboardAsString(json['content']),
      monthPrice: xboardAsNullableInt(json['month_price']),
      quarterPrice: xboardAsNullableInt(json['quarter_price']),
      halfYearPrice: xboardAsNullableInt(json['half_year_price']),
      yearPrice: xboardAsNullableInt(json['year_price']),
      twoYearPrice: xboardAsNullableInt(json['two_year_price']),
      threeYearPrice: xboardAsNullableInt(json['three_year_price']),
      onetimePrice: xboardAsNullableInt(json['onetime_price']),
      resetPrice: xboardAsNullableInt(json['reset_price']),
      transferEnable: xboardAsInt(json['transfer_enable']),
      speedLimit: xboardAsNullableInt(json['speed_limit']),
      deviceLimit: xboardAsNullableInt(json['device_limit']),
      capacityLimit: json['capacity_limit'],
      resetTrafficMethod: xboardAsNullableInt(json['reset_traffic_method']),
      show: xboardAsBool(json['show'], true),
      sell: xboardAsBool(json['sell'], true),
      renew: xboardAsBool(json['renew'], true),
      productType: xboardAsString(json['product_type']),
      aiQuotaCents: xboardAsNullableInt(
        json['ai_quota_cents'] ?? json['ai_quota_cny_cents'],
      ),
      aiKeyLimit: xboardAsNullableInt(json['ai_key_limit']),
    );
  }

  final int id;
  final String name;
  final String content;
  final int? monthPrice;
  final int? quarterPrice;
  final int? halfYearPrice;
  final int? yearPrice;
  final int? twoYearPrice;
  final int? threeYearPrice;
  final int? onetimePrice;
  final int? resetPrice;
  final int transferEnable;
  final int? speedLimit;
  final int? deviceLimit;
  final Object? capacityLimit;
  final int? resetTrafficMethod;
  final bool show;
  final bool sell;
  final bool renew;

  /// `vpn`, `ai` or `combo` when the panel tags the plan; empty on panels
  /// that predate AI plans, where the quota fields decide instead.
  final String productType;
  final int? aiQuotaCents;
  final int? aiKeyLimit;

  bool get soldOut => capacityLimit is String;

  bool get hasAi =>
      productType == 'ai' || productType == 'combo' || (aiQuotaCents ?? 0) > 0;

  bool get hasVpn =>
      productType == 'vpn' || productType == 'combo' || transferEnable > 0;

  bool get isAiOnly => hasAi && !hasVpn;

  bool get isCombo => hasAi && hasVpn;

  static const periodKeys = [
    'monthly',
    'quarterly',
    'half_yearly',
    'yearly',
    'two_yearly',
    'three_yearly',
    'onetime',
    'reset_traffic',
  ];

  int? priceFor(String period) {
    return switch (period) {
      'monthly' => monthPrice,
      'quarterly' => quarterPrice,
      'half_yearly' => halfYearPrice,
      'yearly' => yearPrice,
      'two_yearly' => twoYearPrice,
      'three_yearly' => threeYearPrice,
      'onetime' => onetimePrice,
      'reset_traffic' => resetPrice,
      _ => null,
    };
  }

  List<String> get availablePeriods {
    return [
      for (final period in periodKeys)
        if (priceFor(period) != null) period,
    ];
  }
}

class XboardSubscribe {
  const XboardSubscribe({
    this.planId,
    this.token = '',
    this.expiredAt = 0,
    this.upload = 0,
    this.download = 0,
    this.transferEnable = 0,
    this.email = '',
    this.uuid = '',
    this.deviceLimit,
    this.speedLimit,
    this.nextResetAt,
    this.resetDay = 0,
    this.subscribeUrl = '',
    this.plan,
  });

  factory XboardSubscribe.fromJson(Map<String, Object?> json) {
    final plan = json['plan'];
    return XboardSubscribe(
      planId: xboardAsNullableInt(json['plan_id']),
      token: xboardAsString(json['token']),
      expiredAt: xboardAsInt(json['expired_at']),
      upload: xboardAsInt(json['u']),
      download: xboardAsInt(json['d']),
      transferEnable: xboardAsInt(json['transfer_enable']),
      email: xboardAsString(json['email']),
      uuid: xboardAsString(json['uuid']),
      deviceLimit: xboardAsNullableInt(json['device_limit']),
      speedLimit: xboardAsNullableInt(json['speed_limit']),
      nextResetAt: xboardAsNullableInt(json['next_reset_at']),
      resetDay: xboardAsInt(json['reset_day']),
      subscribeUrl: xboardAsString(json['subscribe_url']),
      plan: plan is Map<String, Object?> ? XboardPlan.fromJson(plan) : null,
    );
  }

  final int? planId;
  final String token;
  final int expiredAt;
  final int upload;
  final int download;
  final int transferEnable;
  final String email;
  final String uuid;
  final int? deviceLimit;
  final int? speedLimit;
  final int? nextResetAt;
  final int resetDay;
  final String subscribeUrl;
  final XboardPlan? plan;

  SubscriptionInfo get subscriptionInfo {
    return SubscriptionInfo(
      upload: upload,
      download: download,
      total: transferEnable,
      expire: expiredAt,
    );
  }

  DateTime? get expireDate {
    return expiredAt > 0
        ? DateTime.fromMillisecondsSinceEpoch(expiredAt * 1000)
        : null;
  }
}

class XboardUserInfo {
  const XboardUserInfo({
    this.email = '',
    this.transferEnable = 0,
    this.expiredAt = 0,
    this.balance = 0,
    this.commissionBalance = 0,
    this.planId,
    this.uuid = '',
    this.lastLoginAt,
    this.createdAt,
    this.banned = false,
  });

  factory XboardUserInfo.fromJson(Map<String, Object?> json) {
    return XboardUserInfo(
      email: xboardAsString(json['email']),
      transferEnable: xboardAsInt(json['transfer_enable']),
      expiredAt: xboardAsInt(json['expired_at']),
      balance: xboardAsInt(json['balance']),
      commissionBalance: xboardAsInt(json['commission_balance']),
      planId: xboardAsNullableInt(json['plan_id']),
      uuid: xboardAsString(json['uuid']),
      lastLoginAt: xboardAsNullableInt(json['last_login_at']),
      createdAt: xboardAsNullableInt(json['created_at']),
      banned: xboardAsBool(json['banned']),
    );
  }

  final String email;
  final int transferEnable;
  final int expiredAt;
  final int balance;
  final int commissionBalance;
  final int? planId;
  final String uuid;
  final int? lastLoginAt;
  final int? createdAt;
  final bool banned;
}

class XboardNode {
  const XboardNode({
    required this.id,
    this.type = '',
    this.name = '',
    this.rate = 1,
    this.tags = const [],
    this.isOnline = false,
    this.maintenance = false,
    this.sort = 0,
    this.region = '',
    this.lastCheckAt = 0,
  });

  factory XboardNode.fromJson(Map<String, Object?> json) {
    final maintenance = xboardAsBool(
      json['maintenance'] ?? json['is_maintenance'],
    );
    final onlineValue = json['online'] ?? json['is_online'];
    return XboardNode(
      id: xboardAsInt(json['id']),
      type: xboardAsString(json['type']),
      name: xboardAsString(json['name']),
      rate: xboardAsDouble(json['rate'], 1),
      tags: xboardAsStringList(json['tags']),
      isOnline: !maintenance && xboardAsBool(onlineValue),
      maintenance: maintenance,
      sort: xboardAsInt(json['sort']),
      region: xboardAsString(json['region']),
      lastCheckAt: xboardAsEpochSeconds(json['last_check_at']),
    );
  }

  final int id;
  final String type;
  final String name;
  final double rate;
  final List<String> tags;
  final bool isOnline;
  final bool maintenance;
  final int sort;
  final String region;
  final int lastCheckAt;
}

class XboardPaymentMethod {
  const XboardPaymentMethod({
    required this.id,
    this.name = '',
    this.payment = '',
    this.icon = '',
    this.handlingFeeFixed = 0,
    this.handlingFeePercent = 0,
  });

  factory XboardPaymentMethod.fromJson(Map<String, Object?> json) {
    return XboardPaymentMethod(
      id: xboardAsInt(json['id']),
      name: xboardAsString(json['name']),
      payment: xboardAsString(json['payment']),
      icon: xboardAsString(json['icon']),
      handlingFeeFixed: xboardAsInt(json['handling_fee_fixed']),
      handlingFeePercent: xboardAsInt(json['handling_fee_percent']),
    );
  }

  final int id;
  final String name;
  final String payment;
  final String icon;
  final int handlingFeeFixed;
  final int handlingFeePercent;
}

class XboardOrder {
  const XboardOrder({
    required this.id,
    this.tradeNo = '',
    this.planId,
    this.period = '',
    this.totalAmount = 0,
    this.handlingAmount = 0,
    this.balanceAmount = 0,
    this.type = 1,
    this.status = 0,
    this.createdAt = 0,
    this.plan,
    this.payment,
    this.balance,
    this.shortfall,
  });

  factory XboardOrder.fromJson(Map<String, Object?> json) {
    final plan = json['plan'];
    final payment = json['payment'];
    return XboardOrder(
      id: xboardAsInt(json['id']),
      tradeNo: xboardAsString(json['trade_no']),
      planId: xboardAsNullableInt(json['plan_id']),
      period: xboardAsString(json['period']),
      totalAmount: xboardAsInt(json['total_amount']),
      handlingAmount: xboardAsInt(json['handling_amount']),
      balanceAmount: xboardAsInt(json['balance_amount']),
      type: xboardAsInt(json['type'], 1),
      status: xboardAsInt(json['status']),
      createdAt: xboardAsInt(json['created_at']),
      plan: plan is Map<String, Object?> ? XboardPlan.fromJson(plan) : null,
      payment: payment is Map<String, Object?>
          ? XboardPaymentMethod.fromJson(payment)
          : null,
      balance: xboardAsNullableInt(json['balance']),
      shortfall: xboardAsNullableInt(json['shortfall']),
    );
  }

  final int id;
  final String tradeNo;
  final int? planId;
  final String period;
  final int totalAmount;
  final int handlingAmount;
  final int balanceAmount;
  final int type;
  final int status;
  final int createdAt;
  final XboardPlan? plan;
  final XboardPaymentMethod? payment;

  /// Current balance and the amount still missing to pay this order from
  /// it, in fen; only the order detail payload carries them.
  final int? balance;
  final int? shortfall;
}

class XboardCheckoutResult {
  const XboardCheckoutResult({
    required this.type,
    this.data,
    this.tradeNo = '',
  });

  factory XboardCheckoutResult.fromJson(Map<String, Object?> json) {
    return XboardCheckoutResult(
      type: xboardAsInt(json['type'], -1),
      data: json['data'],
      tradeNo: xboardAsString(
        json['trade_no'] ?? xboardAsMap(json['data'])?['trade_no'],
      ),
    );
  }

  /// -1 paid, 0 QR code, 1 payment URL, 2 balance too low for method 0.
  final int type;
  final Object? data;
  final String tradeNo;

  bool get isPaid => type == -1;

  bool get isInsufficientBalance => type == 2;

  /// Fen still missing when [isInsufficientBalance], else null.
  int? get shortfall {
    final data = xboardAsMap(this.data);
    return data == null ? null : xboardAsNullableInt(data['shortfall']);
  }

  /// Current balance in fen when [isInsufficientBalance], else null.
  int? get balance {
    final data = xboardAsMap(this.data);
    return data == null ? null : xboardAsNullableInt(data['balance']);
  }

  String? get paymentUrl {
    final data = this.data;
    if (data is String && data.startsWith('http')) return data;
    if (data is Map<String, Object?>) {
      final url = data['url'] ?? data['link'] ?? data['qrcode'];
      if (url is String && url.startsWith('http')) return url;
    }
    return null;
  }

  String? get paymentCode {
    final data = this.data;
    if (data is String) return data;
    if (data is Map<String, Object?>) {
      final code = data['qrcode'] ?? data['code'];
      if (code is String) return code;
    }
    return null;
  }
}

class XboardBalanceLog {
  const XboardBalanceLog({
    this.id = 0,
    this.amount = 0,
    this.balanceAfter = 0,
    this.type = '',
    this.tradeNo = '',
    this.remark = '',
    this.createdAt = 0,
  });

  factory XboardBalanceLog.fromJson(Map<String, Object?> json) {
    return XboardBalanceLog(
      id: xboardAsInt(json['id']),
      amount: xboardAsInt(json['amount']),
      balanceAfter: xboardAsInt(json['balance_after']),
      type: xboardAsString(json['type']),
      tradeNo: xboardAsString(json['trade_no']),
      remark: xboardAsString(json['remark']),
      createdAt: xboardAsEpochSeconds(json['created_at']),
    );
  }

  final int id;

  /// Signed fen: positive credits the balance, negative debits it.
  final int amount;
  final int balanceAfter;
  final String type;
  final String tradeNo;
  final String remark;
  final int createdAt;
}

class XboardBalanceInfo {
  const XboardBalanceInfo({this.balance = 0, this.logs = const []});

  factory XboardBalanceInfo.fromJson(Map<String, Object?> json) {
    final logs = json['logs'];
    return XboardBalanceInfo(
      balance: xboardAsInt(json['balance']),
      logs: logs is List
          ? [
              for (final item in logs)
                if (xboardAsMap(item) case final map?)
                  XboardBalanceLog.fromJson(map),
            ]
          : const [],
    );
  }

  /// Current balance in fen.
  final int balance;
  final List<XboardBalanceLog> logs;
}

class XboardTicketMessage {
  const XboardTicketMessage({
    required this.id,
    this.message = '',
    this.isMe = false,
    this.createdAt = 0,
  });

  factory XboardTicketMessage.fromJson(Map<String, Object?> json) {
    return XboardTicketMessage(
      id: xboardAsInt(json['id']),
      message: xboardAsString(json['message']),
      isMe: xboardAsBool(json['is_me']),
      createdAt: xboardAsInt(json['created_at']),
    );
  }

  final int id;
  final String message;
  final bool isMe;
  final int createdAt;
}

class XboardTicket {
  const XboardTicket({
    required this.id,
    this.subject = '',
    this.level = 0,
    this.status = 0,
    this.createdAt = 0,
    this.updatedAt = 0,
    this.messages = const [],
  });

  factory XboardTicket.fromJson(Map<String, Object?> json) {
    final messages = json['message'];
    return XboardTicket(
      id: xboardAsInt(json['id']),
      subject: xboardAsString(json['subject']),
      level: xboardAsInt(json['level']),
      status: xboardAsInt(json['status']),
      createdAt: xboardAsInt(json['created_at']),
      updatedAt: xboardAsInt(json['updated_at']),
      messages: messages is List
          ? [
              for (final item in messages)
                if (item is Map<String, Object?>)
                  XboardTicketMessage.fromJson(item),
            ]
          : const [],
    );
  }

  final int id;
  final String subject;
  final int level;
  final int status;
  final int createdAt;
  final int updatedAt;
  final List<XboardTicketMessage> messages;
}

class XboardInviteCode {
  const XboardInviteCode({this.code = '', this.status = 0, this.createdAt = 0});

  factory XboardInviteCode.fromJson(Map<String, Object?> json) {
    return XboardInviteCode(
      code: xboardAsString(json['code']),
      status: xboardAsInt(json['status']),
      createdAt: xboardAsInt(json['created_at']),
    );
  }

  final String code;
  final int status;
  final int createdAt;
}

class XboardInviteInfo {
  const XboardInviteInfo({
    this.codes = const [],
    this.invitedCount = 0,
    this.commissionTotal = 0,
    this.commissionPending = 0,
    this.commissionRate = 0,
    this.commissionAvailable = 0,
  });

  factory XboardInviteInfo.fromJson(Map<String, Object?> json) {
    final codes = json['codes'];
    final stat = json['stat'];
    return XboardInviteInfo(
      codes: codes is List
          ? [
              for (final item in codes)
                if (item is Map<String, Object?>)
                  XboardInviteCode.fromJson(item),
            ]
          : const [],
      invitedCount: stat is List && stat.isNotEmpty ? xboardAsInt(stat[0]) : 0,
      commissionTotal: stat is List && stat.length > 1
          ? xboardAsInt(stat[1])
          : 0,
      commissionPending: stat is List && stat.length > 2
          ? xboardAsInt(stat[2])
          : 0,
      commissionRate: stat is List && stat.length > 3
          ? xboardAsInt(stat[3])
          : 0,
      commissionAvailable: stat is List && stat.length > 4
          ? xboardAsInt(stat[4])
          : 0,
    );
  }

  final List<XboardInviteCode> codes;
  final int invitedCount;
  final int commissionTotal;
  final int commissionPending;
  final int commissionRate;
  final int commissionAvailable;
}

class XboardVpnUsageDay {
  const XboardVpnUsageDay({
    this.date = '',
    this.upload,
    this.download,
    this.totalOnly,
  });

  factory XboardVpnUsageDay.fromJson(Map<String, Object?> json) {
    // The panel daily rows carry {date,total}; u/d arrive with the split.
    // Keep the split null when absent so the UI shows the total instead
    // of a fabricated 0/0.
    final hasSplit = json['u'] != null || json['d'] != null;
    return XboardVpnUsageDay(
      date: xboardAsString(json['date']),
      upload: hasSplit ? xboardAsInt(json['u']) : null,
      download: hasSplit ? xboardAsInt(json['d']) : null,
      totalOnly: hasSplit ? null : xboardAsNullableInt(json['total']),
    );
  }

  final String date;
  final int? upload;
  final int? download;
  final int? totalOnly;

  bool get hasSplit => upload != null || download != null;

  int get total => totalOnly ?? (upload ?? 0) + (download ?? 0);
}

/// Own VPN usage from `GET /api/v1/user/stat/vpnUsage`, the same endpoint
/// the personal center's traffic page reads. `quota`/`remaining` are null
/// when the plan is unlimited. The per-node split is [XboardVpnUsageByNode].
class XboardVpnUsage {
  const XboardVpnUsage({
    this.today = 0,
    this.month = 0,
    this.last7d = 0,
    this.last30d = 0,
    this.cycleUsed = 0,
    this.quota,
    this.remaining,
    this.plan = '',
    this.expiredAt = 0,
    this.daily = const [],
  });

  factory XboardVpnUsage.fromJson(Map<String, Object?> json) {
    final daily = json['daily'];
    return XboardVpnUsage(
      today: xboardAsInt(json['today']),
      month: xboardAsInt(json['month']),
      last7d: xboardAsInt(json['last7d']),
      last30d: xboardAsInt(json['last30d']),
      cycleUsed: xboardAsInt(json['cycle_used']),
      quota: xboardAsNullableInt(json['quota']),
      remaining: xboardAsNullableInt(json['remaining']),
      plan: xboardAsString(json['plan']),
      expiredAt: xboardAsEpochSeconds(json['expired_at']),
      daily: [
        if (daily is List)
          for (final item in daily)
            if (xboardAsMap(item) case final map?)
              XboardVpnUsageDay.fromJson(map),
      ],
    );
  }

  final int today;
  final int month;
  final int last7d;
  final int last30d;
  final int cycleUsed;
  final int? quota;
  final int? remaining;
  final String plan;
  final int expiredAt;
  final List<XboardVpnUsageDay> daily;

  bool get unlimited => quota == null || quota == 0;

  double? get usedFraction {
    final quota = this.quota;
    if (quota == null || quota <= 0) return null;
    return (cycleUsed / quota).clamp(0.0, 1.0).toDouble();
  }
}

/// One node's share of own VPN usage; `hasData` false means no report covered it.
class XboardVpnUsageNode {
  const XboardVpnUsageNode({
    this.id = 0,
    this.name = '',
    this.type = '',
    this.upload = 0,
    this.download = 0,
    this.total = 0,
    this.hasData = false,
  });

  factory XboardVpnUsageNode.fromJson(Map<String, Object?> json) {
    return XboardVpnUsageNode(
      id: xboardAsInt(json['id']),
      name: xboardAsString(json['name']),
      type: xboardAsString(json['type']),
      upload: xboardAsInt(json['upload']),
      download: xboardAsInt(json['download']),
      total: xboardAsInt(json['total']),
      hasData: xboardAsBool(json['has_data']),
    );
  }

  final int id;
  final String name;
  final String type;
  final int upload;
  final int download;
  final int total;
  final bool hasData;
}

class XboardVpnUsageByNode {
  const XboardVpnUsageByNode({
    this.range = '',
    this.total = 0,
    this.reportedNodes = 0,
    this.nodes = const [],
  });

  factory XboardVpnUsageByNode.fromJson(Map<String, Object?> json) {
    final nodes = json['nodes'];
    return XboardVpnUsageByNode(
      range: xboardAsString(json['range']),
      total: xboardAsInt(json['total']),
      reportedNodes: xboardAsInt(json['reported_nodes']),
      nodes: [
        if (nodes is List)
          for (final item in nodes)
            if (xboardAsMap(item) case final map?)
              XboardVpnUsageNode.fromJson(map),
      ],
    );
  }

  final String range;
  final int total;
  final int reportedNodes;
  final List<XboardVpnUsageNode> nodes;
}

class XboardAppConfig {
  const XboardAppConfig({
    this.appName = '',
    this.features = const {},
    this.currency = 'CNY',
    this.currencySymbol = '¥',
    this.registerEnabled = true,
    this.inviteEnabled = true,
    this.ticketEnabled = true,
    this.commissionEnabled = true,
    this.trafficLogEnabled = true,
    this.couponEnabled = true,
  });

  factory XboardAppConfig.fromJson(Map<String, Object?> json) {
    final features = json['features'];
    bool feature(String name, [bool fallback = true]) {
      if (features is Map<String, Object?>) {
        final value = features[name];
        if (value != null) return xboardAsBool(value, fallback);
      }
      return fallback;
    }

    return XboardAppConfig(
      appName: xboardAsString(
        json['app_name'] ??
            (json['app_info'] is Map
                ? (json['app_info'] as Map)['app_name']
                : null),
      ),
      features: features is Map<String, Object?>
          ? {for (final e in features.entries) e.key: xboardAsBool(e.value)}
          : const {},
      currency: xboardAsString(json['currency'], 'CNY'),
      currencySymbol: xboardAsString(json['currency_symbol'], '¥'),
      registerEnabled: feature('register'),
      inviteEnabled: feature('invite'),
      ticketEnabled: feature('ticket'),
      commissionEnabled: feature('commission'),
      trafficLogEnabled: feature('traffic_log'),
      couponEnabled: feature('coupon'),
    );
  }

  final String appName;
  final Map<String, bool> features;
  final String currency;
  final String currencySymbol;
  final bool registerEnabled;
  final bool inviteEnabled;
  final bool ticketEnabled;
  final bool commissionEnabled;
  final bool trafficLogEnabled;
  final bool couponEnabled;
}

class XboardAnnouncement {
  const XboardAnnouncement({
    this.id = 0,
    this.title = '',
    this.content = '',
    this.createdAt = 0,
  });

  factory XboardAnnouncement.fromJson(Map<String, Object?> json) {
    return XboardAnnouncement(
      id: xboardAsInt(json['id']),
      title: xboardAsString(json['title']),
      content: xboardAsString(json['content'] ?? json['body']),
      createdAt: xboardAsEpochSeconds(json['created_at'] ?? json['updated_at']),
    );
  }

  final int id;
  final String title;
  final String content;
  final int createdAt;
}

class XboardDevice {
  const XboardDevice({
    this.id = '',
    this.name = '',
    this.platform = '',
    this.lastSeenAt = 0,
    this.current = false,
  });

  factory XboardDevice.fromJson(Map<String, Object?> json) {
    return XboardDevice(
      id: xboardAsString(json['id'] ?? json['device_id']),
      name: xboardAsString(json['name'] ?? json['device_name']),
      platform: xboardAsString(json['platform'] ?? json['os']),
      lastSeenAt: xboardAsEpochSeconds(
        json['last_seen_at'] ?? json['last_active_at'] ?? json['updated_at'],
      ),
      current: xboardAsBool(json['current'] ?? json['is_current']),
    );
  }

  final String id;
  final String name;
  final String platform;
  final int lastSeenAt;
  final bool current;
}

/// The aggregated client bootstrap payload. Every field is optional on the
/// wire: a partial payload still yields what it carries, and the caller
/// falls back to the individual endpoints for the rest.
class XboardBootstrap {
  const XboardBootstrap({
    this.email = '',
    this.planName = '',
    this.expiredAt = 0,
    this.transferEnable = 0,
    this.upload = 0,
    this.download = 0,
    this.deviceLimit,
    this.subscriptionStatus = '',
    this.subscriptionExpiredAt = 0,
    this.trafficExhausted = false,
    this.nodes = const [],
    this.scenarios = const [],
    this.announcements = const [],
    this.devices = const [],
    this.service = const {},
  });

  factory XboardBootstrap.fromJson(Map<String, Object?> json) {
    final user = xboardAsMap(json['user']) ?? const <String, Object?>{};
    final subscription =
        xboardAsMap(json['subscription']) ?? const <String, Object?>{};
    final service = xboardAsMap(json['service']) ?? const <String, Object?>{};
    List<Map<String, Object?>> mapsOf(Object? value) {
      if (value is! List) return const [];
      return [for (final item in value) ?xboardAsMap(item)];
    }

    return XboardBootstrap(
      email: xboardAsString(user['email']),
      planName: xboardAsString(user['plan_name'] ?? subscription['plan_name']),
      expiredAt: xboardAsEpochSeconds(user['expired_at']),
      transferEnable: xboardAsInt(
        user['transfer_enable'] ?? subscription['transfer_enable'],
      ),
      upload: xboardAsInt(user['u'] ?? subscription['u']),
      download: xboardAsInt(user['d'] ?? subscription['d']),
      deviceLimit: xboardAsNullableInt(
        user['device_limit'] ?? subscription['device_limit'],
      ),
      subscriptionStatus: xboardAsString(subscription['status']),
      subscriptionExpiredAt: xboardAsEpochSeconds(subscription['expired_at']),
      trafficExhausted: xboardAsBool(subscription['traffic_exhausted']),
      nodes: [
        for (final item in mapsOf(json['nodes'])) XboardNode.fromJson(item),
      ],
      scenarios: [
        for (final item in mapsOf(json['scenarios']))
          XboardScenario.fromJson(item),
      ],
      announcements: [
        for (final item in mapsOf(json['announcements']))
          XboardAnnouncement.fromJson(item),
      ],
      devices: [
        for (final item in mapsOf(json['devices'] ?? service['devices']))
          XboardDevice.fromJson(item),
      ],
      service: service,
    );
  }

  final String email;
  final String planName;
  final int expiredAt;
  final int transferEnable;
  final int upload;
  final int download;
  final int? deviceLimit;
  final String subscriptionStatus;
  final int subscriptionExpiredAt;
  final bool trafficExhausted;
  final List<XboardNode> nodes;
  final List<XboardScenario> scenarios;
  final List<XboardAnnouncement> announcements;
  final List<XboardDevice> devices;
  final Map<String, Object?> service;

  bool get hasUser => email.isNotEmpty || planName.isNotEmpty;
}

/// One overseas app / scene from the panel bootstrap: which proxy group it
/// routes through and which regions it excludes. Display metadata only.
class XboardScenario {
  const XboardScenario({
    this.key = '',
    this.group,
    this.ai = false,
    this.excludedRegions = const [],
    this.preferredRegions = const [],
  });

  factory XboardScenario.fromJson(Map<String, Object?> json) {
    List<String> stringsOf(Object? value) {
      if (value is! List) return const [];
      return [for (final item in value) xboardAsString(item)];
    }

    final group = xboardAsString(json['group']);
    return XboardScenario(
      key: xboardAsString(json['key']),
      group: group.isEmpty ? null : group,
      ai: xboardAsBool(json['ai']),
      excludedRegions: stringsOf(json['excluded_regions']),
      preferredRegions: stringsOf(json['preferred_regions']),
    );
  }

  final String key;
  final String? group;
  final bool ai;
  final List<String> excludedRegions;
  final List<String> preferredRegions;
}

/// AI amounts are CNY cents end to end; this is [formatCents] under the
/// name the AI screens use so no screen invents its own conversion.
String formatCnyCents(int cents) => formatCents(cents);

class XboardAiEntitlement {
  const XboardAiEntitlement({
    this.planName = '',
    this.quotaCents = 0,
    this.usedCents = 0,
    this.reservedCents = 0,
    this.extraQuotaCents = 0,
    this.remainingCents = 0,
    this.keyLimit = 0,
    this.concurrency = 0,
    this.rpm = 0,
    this.expiresAt = 0,
  });

  factory XboardAiEntitlement.fromJson(Map<String, Object?> json) {
    final quota = xboardAsInt(json['quota_cny_cents']);
    final extra = xboardAsInt(json['extra_quota_cny_cents']);
    final used = xboardAsInt(json['used_cny_cents']);
    final reserved = xboardAsInt(json['reserved_cny_cents']);
    final remaining = json['remaining_cny_cents'];
    return XboardAiEntitlement(
      planName: xboardAsString(json['plan_name']),
      quotaCents: quota,
      usedCents: used,
      reservedCents: reserved,
      extraQuotaCents: extra,
      remainingCents: remaining == null
          ? quota + extra - used - reserved
          : xboardAsInt(remaining),
      keyLimit: xboardAsInt(json['key_limit']),
      concurrency: xboardAsInt(json['concurrency']),
      rpm: xboardAsInt(json['rpm']),
      expiresAt: xboardAsEpochSeconds(json['expires_at']),
    );
  }

  final String planName;
  final int quotaCents;
  final int usedCents;
  final int reservedCents;
  final int extraQuotaCents;
  final int remainingCents;
  final int keyLimit;
  final int concurrency;
  final int rpm;
  final int expiresAt;

  int get totalCents => quotaCents + extraQuotaCents;

  double get usedFraction {
    if (totalCents <= 0) return 0;
    return ((usedCents + reservedCents) / totalCents)
        .clamp(0.0, 1.0)
        .toDouble();
  }

  /// 0 none, 80/95 near the end, 100 exhausted. Judged on what is left
  /// (remaining/total), and an expired cycle whose only balance is an
  /// add-on pack never warns: the pack is fresh money, not a dwindling
  /// cycle quota.
  int quotaWarningLevel({DateTime? now}) {
    if (remainingCents <= 0) return 100;
    final expired =
        expiresAt > 0 &&
        expiresAt * 1000 < (now ?? DateTime.now()).millisecondsSinceEpoch;
    if (expired && remainingCents <= extraQuotaCents) return 0;
    if (totalCents <= 0) return 0;
    final remainingFraction = remainingCents / totalCents;
    if (remainingFraction <= 0.05) return 95;
    if (remainingFraction <= 0.2) return 80;
    return 0;
  }

  DateTime? get expireDate {
    return expiresAt > 0
        ? DateTime.fromMillisecondsSinceEpoch(expiresAt * 1000)
        : null;
  }
}

class XboardAiModel {
  const XboardAiModel({
    required this.id,
    this.provider = '',
    this.name = '',
    this.category = '',
    this.contextLength = 0,
    this.capabilities = const [],
    this.priceTier = '',
    this.aliases = const [],
    this.promptPrice,
    this.completionPrice,
  });

  factory XboardAiModel.fromJson(Map<String, Object?> json) {
    final id = xboardAsString(json['id']);
    return XboardAiModel(
      id: id,
      provider: xboardAsString(json['provider']),
      name: xboardAsString(json['name'], id),
      category: xboardAsString(json['category']),
      contextLength: xboardAsInt(json['context_length']),
      capabilities: xboardAsStringList(json['capabilities']),
      priceTier: xboardAsString(json['price_tier']),
      aliases: xboardAsStringList(json['aliases']),
      promptPrice: xboardAsNullableDouble(json['prompt_price']),
      completionPrice: xboardAsNullableDouble(json['completion_price']),
    );
  }

  final String id;
  final String provider;
  final String name;
  final String category;
  final int contextLength;
  final List<String> capabilities;
  final String priceTier;
  final List<String> aliases;

  /// OpenRouter upstream price in USD per token, as the panel stores it;
  /// null when the panel did not report one.
  final double? promptPrice;
  final double? completionPrice;

  bool get isEmbedding =>
      category.toLowerCase().contains('embed') ||
      capabilities.any((item) => item.toLowerCase().contains('embed'));

  bool matches(String query) {
    final needle = query.trim().toLowerCase();
    if (needle.isEmpty) return true;
    return id.toLowerCase().contains(needle) ||
        name.toLowerCase().contains(needle) ||
        provider.toLowerCase().contains(needle) ||
        aliases.any((alias) => alias.toLowerCase().contains(needle));
  }
}

class XboardAiKey {
  const XboardAiKey({
    required this.id,
    this.name = '',
    this.keyPrefix = '',
    this.monthlySubquotaCents,
    this.usedCents = 0,
    this.remainingCents,
    this.allowedModels = const [],
    this.enabled = true,
    this.lastUsedAt = 0,
    this.expiresAt = 0,
  });

  factory XboardAiKey.fromJson(Map<String, Object?> json) {
    return XboardAiKey(
      id: xboardAsInt(json['id']),
      name: xboardAsString(json['name']),
      keyPrefix: xboardAsString(json['key_prefix']),
      monthlySubquotaCents: xboardAsNullableInt(
        json['monthly_subquota_cny_cents'],
      ),
      usedCents: xboardAsInt(json['used_cny_cents']),
      remainingCents: xboardAsNullableInt(json['remaining_cny_cents']),
      allowedModels: xboardAsStringList(json['allowed_models']),
      enabled: xboardAsBool(json['enabled'], true),
      lastUsedAt: xboardAsEpochSeconds(json['last_used_at']),
      expiresAt: xboardAsEpochSeconds(json['expires_at']),
    );
  }

  final int id;
  final String name;
  final String keyPrefix;
  final int? monthlySubquotaCents;
  final int usedCents;
  final int? remainingCents;
  final List<String> allowedModels;
  final bool enabled;
  final int lastUsedAt;
  final int expiresAt;
}

/// A freshly created key: [secret] is shown once and never stored.
class XboardAiCreatedKey {
  const XboardAiCreatedKey({required this.key, required this.secret});

  factory XboardAiCreatedKey.fromJson(Map<String, Object?> json) {
    final nested = xboardAsMap(json['key']);
    return XboardAiCreatedKey(
      key: XboardAiKey.fromJson(nested ?? json),
      secret: xboardAsString(json['secret'] ?? json['api_key']),
    );
  }

  final XboardAiKey key;
  final String secret;
}

class XboardAiUsageBucket {
  const XboardAiUsageBucket({
    this.label = '',
    this.costCents = 0,
    this.requestCount = 0,
  });

  factory XboardAiUsageBucket.fromJson(
    Map<String, Object?> json, [
    String fallbackLabel = '',
  ]) {
    return XboardAiUsageBucket(
      label: xboardAsString(
        json['model'] ?? json['key_name'] ?? json['name'] ?? json['id'],
        fallbackLabel,
      ),
      costCents: xboardAsInt(
        json['cost_cny_cents'] ?? json['month_cost_cny_cents'],
      ),
      requestCount: xboardAsInt(json['request_count']),
    );
  }

  final String label;
  final int costCents;
  final int requestCount;
}

List<XboardAiUsageBucket> xboardAiUsageBuckets(Object? value) {
  if (value is List) {
    return [
      for (final item in value)
        if (xboardAsMap(item) case final map?)
          XboardAiUsageBucket.fromJson(map),
    ];
  }
  final map = xboardAsMap(value);
  if (map != null) {
    return [
      for (final entry in map.entries)
        if (xboardAsMap(entry.value) case final bucket?)
          XboardAiUsageBucket.fromJson(bucket, entry.key)
        else
          XboardAiUsageBucket(
            label: entry.key,
            costCents: xboardAsInt(entry.value),
          ),
    ];
  }
  return const [];
}

class XboardAiUsageSummary {
  const XboardAiUsageSummary({
    this.monthCostCents = 0,
    this.requestCount = 0,
    this.byModel = const [],
    this.byKey = const [],
  });

  factory XboardAiUsageSummary.fromJson(Map<String, Object?> json) {
    final nested = xboardAsMap(json['usage_summary']) ?? json;
    return XboardAiUsageSummary(
      monthCostCents: xboardAsInt(nested['month_cost_cny_cents']),
      requestCount: xboardAsInt(nested['request_count']),
      byModel: xboardAiUsageBuckets(nested['by_model']),
      byKey: xboardAiUsageBuckets(nested['by_key']),
    );
  }

  final int monthCostCents;
  final int requestCount;
  final List<XboardAiUsageBucket> byModel;
  final List<XboardAiUsageBucket> byKey;
}

class XboardAiOverview {
  const XboardAiOverview({
    this.entitlement,
    this.models = const [],
    this.sceneModels = const {},
    this.keys = const [],
    this.usageSummary = const XboardAiUsageSummary(),
    this.aiBaseUrl = '',
  });

  factory XboardAiOverview.fromJson(Map<String, Object?> json) {
    final entitlement = xboardAsMap(json['entitlement']);
    final models = json['models'];
    final sceneModels = json['scene_models'];
    final keys = json['keys'];
    final usage = xboardAsMap(json['usage_summary']);
    return XboardAiOverview(
      entitlement: entitlement == null
          ? null
          : XboardAiEntitlement.fromJson(entitlement),
      models: models is List
          ? [
              for (final item in models)
                if (xboardAsMap(item) case final map?)
                  XboardAiModel.fromJson(map),
            ]
          : const [],
      sceneModels: sceneModels is Map
          ? {
              for (final entry in sceneModels.entries)
                if (entry.value is List)
                  entry.key.toString(): [
                    for (final id in entry.value as List)
                      if (id is String) id,
                  ],
            }
          : const {},
      keys: keys is List
          ? [
              for (final item in keys)
                if (xboardAsMap(item) case final map?)
                  XboardAiKey.fromJson(map),
            ]
          : const [],
      usageSummary: usage == null
          ? const XboardAiUsageSummary()
          : XboardAiUsageSummary.fromJson(usage),
      aiBaseUrl: xboardAsString(json['ai_base_url']),
    );
  }

  final XboardAiEntitlement? entitlement;
  final List<XboardAiModel> models;

  /// Panel scene -> preferred model ids/aliases, already resolved to catalog
  /// ids server-side; empty when the panel predates the mapping.
  final Map<String, List<String>> sceneModels;
  final List<XboardAiKey> keys;
  final XboardAiUsageSummary usageSummary;
  final String aiBaseUrl;

  bool get hasEntitlement => entitlement != null;

  List<XboardAiModel> get chatModels {
    return [
      for (final model in models)
        if (!model.isEmbedding) model,
    ];
  }
}

class XboardAiChatMessage {
  const XboardAiChatMessage({required this.role, required this.content});

  final String role;
  final String content;

  Map<String, Object?> toJson() => {'role': role, 'content': content};
}

/// Reads assistant text from an OpenAI-shaped reply or a plain
/// `{content}` body; empty when neither shape is present.
String xboardAiChatContent(Map<String, Object?> json) {
  final content = json['content'];
  if (content is String && content.isNotEmpty) return content;
  final choices = json['choices'];
  if (choices is List && choices.isNotEmpty) {
    final choice = xboardAsMap(choices.first);
    final message = xboardAsMap(choice?['message']);
    final text = message?['content'] ?? choice?['text'];
    if (text is String) return text;
    if (text is List) {
      return [
        for (final part in text)
          if (xboardAsMap(part) case final map?) xboardAsString(map['text']),
      ].join();
    }
  }
  return '';
}
