import 'package:shtong/common/constant.dart';

import 'models.dart';

/// One finished delay measurement, as the Core answered it.
class LatencyTestResult {
  const LatencyTestResult({
    required this.proxyName,
    required this.delayMs,
    required this.testedAt,
  });

  final String proxyName;

  /// Milliseconds the Core reported, or null when it gave no value.
  final int? delayMs;

  final DateTime testedAt;
}

/// One mapped row ready to send to the panel.
class LatencyReportEntry {
  const LatencyReportEntry({
    required this.serverId,
    required this.delayMs,
    required this.status,
    required this.testedAt,
  });

  final int serverId;

  /// Milliseconds, only set for an ok result; timeout and failed carry null.
  final int? delayMs;

  final String status;

  /// Unix seconds.
  final int testedAt;

  Map<String, Object?> toJson() => {
    'server_id': serverId,
    'delay_ms': delayMs,
    'status': status,
    'tested_at': testedAt,
  };
}

/// Maps a Core delay value to the panel status vocabulary.
String latencyStatusOf(int? delayMs) {
  if (delayMs == null) return 'failed';
  if (delayMs == delayTimedOutValue) return 'timeout';
  if (delayMs >= 0) return 'ok';
  return 'failed';
}

/// Maps finished delay results to panel server ids by subscription node
/// name. The name mapping mirrors the panel's subscription dedup: servers
/// in sort order, the first keeps its name, later ones take ' #2', ' #3'.
/// Results with no matching server are dropped.
List<LatencyReportEntry> mapLatencyResults({
  required List<LatencyTestResult> results,
  required List<XboardNode> servers,
}) {
  final idsByName = serverIdsByName(servers);
  // One row per server: the same node tested through several groups
  // would otherwise multiply rows past the panel's batch cap. The best
  // result wins (ok over timeout over failed, then lowest delay, then
  // most recent).
  final bestByServer = <int, LatencyReportEntry>{};
  int rank(LatencyReportEntry entry) => switch (entry.status) {
    'ok' => 0,
    'timeout' => 1,
    _ => 2,
  };
  for (final result in results) {
    final serverId = idsByName[result.proxyName];
    if (serverId == null) continue;
    final status = latencyStatusOf(result.delayMs);
    final entry = LatencyReportEntry(
      serverId: serverId,
      delayMs: status == 'ok' ? result.delayMs : null,
      status: status,
      testedAt: result.testedAt.millisecondsSinceEpoch ~/ 1000,
    );
    final current = bestByServer[serverId];
    if (current == null ||
        rank(entry) < rank(current) ||
        (rank(entry) == rank(current) &&
            ((entry.delayMs ?? 1 << 30) < (current.delayMs ?? 1 << 30) ||
                (entry.delayMs == current.delayMs &&
                    entry.testedAt > current.testedAt)))) {
      bestByServer[serverId] = entry;
    }
  }
  return bestByServer.values.toList();
}

/// Subscription node name to panel server id, with the panel's dedup:
/// servers in sort order, the first keeps its name, later ones take
/// ' #2', ' #3'. Shared by the latency and traffic reports.
Map<String, int> serverIdsByName(List<XboardNode> servers) {
  final ordered = List.of(servers)..sort((a, b) => a.sort.compareTo(b.sort));
  final seen = <String, int>{};
  final idsByName = <String, int>{};
  for (final server in ordered) {
    final name = server.name;
    final count = (seen[name] ?? 0) + 1;
    seen[name] = count;
    idsByName[count == 1 ? name : '$name #$count'] = server.id;
  }
  return idsByName;
}
