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

  bool get soldOut => capacityLimit is String;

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
}

class XboardCheckoutResult {
  const XboardCheckoutResult({required this.type, this.data});

  final int type;
  final Object? data;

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

class XboardTrafficLog {
  const XboardTrafficLog({
    this.recordAt = 0,
    this.upload = 0,
    this.download = 0,
  });

  factory XboardTrafficLog.fromJson(Map<String, Object?> json) {
    return XboardTrafficLog(
      recordAt: xboardAsInt(json['record_at']),
      upload: xboardAsInt(json['u']),
      download: xboardAsInt(json['d']),
    );
  }

  final int recordAt;
  final int upload;
  final int download;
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
