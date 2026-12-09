import 'package:shtong/enum/enum.dart';
import 'package:shtong/features/xboard/models.dart';
import 'package:shtong/models/models.dart';

/// The account states the home card can explain without another account
/// system: it reads the existing Xboard session and subscription only.
enum AccountSummaryKind { loading, signedOut, signedInNoPlan, signedIn }

class AccountSummary {
  const AccountSummary({
    required this.kind,
    this.planName = '',
    this.remainingBytes = 0,
    this.expireDate,
    this.busy = false,
  });

  final AccountSummaryKind kind;
  final String planName;
  final int remainingBytes;
  final DateTime? expireDate;
  final bool busy;

  bool get canImport => kind == AccountSummaryKind.signedIn;
}

AccountSummary accountSummaryOf({
  required bool initialized,
  required bool authed,
  required bool busy,
  XboardSubscribe? subscribe,
}) {
  if (!initialized) {
    return AccountSummary(kind: AccountSummaryKind.loading, busy: busy);
  }
  if (!authed) {
    return AccountSummary(kind: AccountSummaryKind.signedOut, busy: busy);
  }
  final plan = subscribe?.plan;
  if (subscribe == null || plan == null || subscribe.subscribeUrl.isEmpty) {
    return AccountSummary(
      kind: AccountSummaryKind.signedInNoPlan,
      planName: plan?.name ?? '',
      busy: busy,
    );
  }
  final used = subscribe.upload + subscribe.download;
  final remaining = subscribe.transferEnable > used
      ? subscribe.transferEnable - used
      : 0;
  return AccountSummary(
    kind: AccountSummaryKind.signedIn,
    planName: plan.name,
    remainingBytes: remaining,
    expireDate: subscribe.expireDate,
    busy: busy,
  );
}

/// The group/node pair the home card names. In global mode the GLOBAL group
/// is the answer; in smart routing the first visible selector is the closest
/// plain-language equivalent, and direct mode has no node by definition.
({String group, String node})? currentSelectionOf({
  required Mode mode,
  required List<Group> groups,
  required Map<String, String> selectedMap,
}) {
  if (mode == Mode.direct) return null;
  final candidates = mode == Mode.global
      ? [
          ...groups.where((group) => group.name == GroupName.GLOBAL.name),
          ...groups.where((group) => group.name != GroupName.GLOBAL.name),
        ]
      : groups.where((group) => group.hidden != true);
  for (final group in candidates) {
    final node = group.getCurrentSelectedName(selectedMap[group.name] ?? '');
    if (node.isNotEmpty) return (group: group.name, node: node);
  }
  return null;
}

/// Local node marks. Names only: no subscription URL, credential, or panel
/// data is persisted with a favorite or a recent pick.
class ProxyMarks {
  const ProxyMarks({this.favorites = const {}, this.recent = const []});

  factory ProxyMarks.fromLists({
    List<String>? favorites,
    List<String>? recent,
  }) {
    return ProxyMarks(
      favorites: _clean(favorites).toSet(),
      recent: _clean(recent).take(recentLimit).toList(),
    );
  }

  static const recentLimit = 12;

  final Set<String> favorites;
  final List<String> recent;

  bool get isEmpty => favorites.isEmpty && recent.isEmpty;

  bool isFavorite(String name) => favorites.contains(name);

  bool isRecent(String name) => recent.contains(name);

  ProxyMarks toggleFavorite(String name) {
    final next = {...favorites};
    if (!next.remove(name)) next.add(name);
    return ProxyMarks(favorites: next, recent: recent);
  }

  ProxyMarks recordRecent(String name) {
    if (name.isEmpty) return this;
    return ProxyMarks(
      favorites: favorites,
      recent: [
        name,
        ...recent.where((item) => item != name),
      ].take(recentLimit).toList(),
    );
  }

  static List<String> _clean(List<String>? names) {
    final seen = <String>{};
    return [
      for (final name in names ?? const <String>[])
        if (name.isNotEmpty && seen.add(name)) name,
    ];
  }
}

/// Favorites first, then recent picks in recency order, then the order the
/// caller already produced. With delay sorting that existing order is the
/// delay order, so marked nodes rise without losing the delay ranking inside
/// each band. The sort is stable by construction.
List<Proxy> prioritizeMarkedProxies(List<Proxy> proxies, ProxyMarks marks) {
  if (marks.isEmpty || proxies.length < 2) return proxies;
  final recentRank = {
    for (final (index, name) in marks.recent.indexed) name: index,
  };
  final indexed = proxies.indexed.toList();
  int band(Proxy proxy) {
    if (marks.isFavorite(proxy.name)) return 0;
    if (recentRank.containsKey(proxy.name)) return 1;
    return 2;
  }

  indexed.sort((a, b) {
    final bandCompare = band(a.$2).compareTo(band(b.$2));
    if (bandCompare != 0) return bandCompare;
    if (band(a.$2) == 1) {
      final recentCompare = recentRank[a.$2.name]!.compareTo(
        recentRank[b.$2.name]!,
      );
      if (recentCompare != 0) return recentCompare;
    }
    return a.$1.compareTo(b.$1);
  });
  return [for (final (_, proxy) in indexed) proxy];
}

enum DiagnosticStatus { ready, attention, unknown }

enum DiagnosticKind {
  panel,
  subscription,
  nodeDelay,
  dns,
  takeover,
  localPorts,
}

class DiagnosticItem {
  const DiagnosticItem({
    required this.kind,
    required this.status,
    required this.valueKey,
    this.nextKey,
    this.delayMs,
  });

  final DiagnosticKind kind;
  final DiagnosticStatus status;

  /// A stable key the view maps to localized text; logic stays locale-free.
  final String valueKey;
  final String? nextKey;
  final int? delayMs;
}

class DiagnosticSummary {
  const DiagnosticSummary(this.items);

  final List<DiagnosticItem> items;

  bool get allReady =>
      items.every((item) => item.status == DiagnosticStatus.ready);

  String? get firstNextKey {
    for (final item in items) {
      if (item.status != DiagnosticStatus.ready && item.nextKey != null) {
        return item.nextKey;
      }
    }
    return null;
  }
}

/// A read-only summary of state the app already knows. It deliberately does
/// not probe the panel or a node from here: routed probes and delay tests
/// keep their existing owners, and this only explains their last result.
DiagnosticSummary summarizeDiagnostics({
  required bool panelUrlSet,
  required bool authed,
  required bool hasSubscriptionProfile,
  required bool running,
  required int? currentDelayMs,
  required bool dnsEnabled,
  required bool systemProxyEnabled,
  required bool tunEnabled,
  required int mixedPort,
  required int socksPort,
}) {
  final panel = !panelUrlSet
      ? const DiagnosticItem(
          kind: DiagnosticKind.panel,
          status: DiagnosticStatus.attention,
          valueKey: 'panelMissingUrl',
          nextKey: 'login',
        )
      : authed
      ? const DiagnosticItem(
          kind: DiagnosticKind.panel,
          status: DiagnosticStatus.ready,
          valueKey: 'panelReady',
        )
      : const DiagnosticItem(
          kind: DiagnosticKind.panel,
          status: DiagnosticStatus.attention,
          valueKey: 'panelLogin',
          nextKey: 'login',
        );
  final subscription = hasSubscriptionProfile
      ? const DiagnosticItem(
          kind: DiagnosticKind.subscription,
          status: DiagnosticStatus.ready,
          valueKey: 'subscriptionReady',
        )
      : const DiagnosticItem(
          kind: DiagnosticKind.subscription,
          status: DiagnosticStatus.attention,
          valueKey: 'subscriptionMissing',
          nextKey: 'import',
        );
  final delay = switch (currentDelayMs) {
    final value? when value > 0 => DiagnosticItem(
      kind: DiagnosticKind.nodeDelay,
      status: DiagnosticStatus.ready,
      valueKey: 'delayValue',
      delayMs: value,
    ),
    final value? when value < 0 => const DiagnosticItem(
      kind: DiagnosticKind.nodeDelay,
      status: DiagnosticStatus.attention,
      valueKey: 'delayTimeout',
      nextKey: 'delayTest',
    ),
    _ => DiagnosticItem(
      kind: DiagnosticKind.nodeDelay,
      status: DiagnosticStatus.unknown,
      valueKey: 'delayUnknown',
      nextKey: running ? 'delayTest' : 'start',
    ),
  };
  final dns = dnsEnabled
      ? const DiagnosticItem(
          kind: DiagnosticKind.dns,
          status: DiagnosticStatus.ready,
          valueKey: 'dnsOn',
        )
      : const DiagnosticItem(
          kind: DiagnosticKind.dns,
          status: DiagnosticStatus.unknown,
          valueKey: 'dnsOff',
          nextKey: 'dns',
        );
  final takeover = systemProxyEnabled || tunEnabled
      ? const DiagnosticItem(
          kind: DiagnosticKind.takeover,
          status: DiagnosticStatus.ready,
          valueKey: 'takeoverValue',
        )
      : const DiagnosticItem(
          kind: DiagnosticKind.takeover,
          status: DiagnosticStatus.unknown,
          valueKey: 'takeoverValue',
          nextKey: 'takeover',
        );
  final ports = mixedPort > 0
      ? const DiagnosticItem(
          kind: DiagnosticKind.localPorts,
          status: DiagnosticStatus.ready,
          valueKey: 'portsValue',
        )
      : const DiagnosticItem(
          kind: DiagnosticKind.localPorts,
          status: DiagnosticStatus.attention,
          valueKey: 'portsValue',
          nextKey: 'start',
        );
  return DiagnosticSummary([panel, subscription, delay, dns, takeover, ports]);
}

/// Panel node metadata matched to a subscription proxy by exact name. A
/// renamed upstream node simply has no badge instead of a guessed one.
XboardNode? xboardNodeFor(String proxyName, List<XboardNode> nodes) {
  for (final node in nodes) {
    if (node.name == proxyName) return node;
  }
  return null;
}

String formatProxyRate(double rate) {
  if (rate == rate.roundToDouble()) return rate.toStringAsFixed(0);
  return rate
      .toStringAsFixed(2)
      .replaceFirst(RegExp(r'0+$'), '')
      .replaceFirst(RegExp(r'\.$'), '');
}
