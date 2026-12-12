import 'package:flutter_test/flutter_test.dart';
import 'package:shtong/features/xboard/latency_report.dart';
import 'package:shtong/features/xboard/models.dart';

void main() {
  group('latencyStatusOf', () {
    test('maps delay values to panel statuses', () {
      expect(latencyStatusOf(0), 'ok');
      expect(latencyStatusOf(123), 'ok');
      expect(latencyStatusOf(-1), 'timeout');
      expect(latencyStatusOf(null), 'failed');
      expect(latencyStatusOf(-2), 'failed');
    });
  });

  group('mapLatencyResults', () {
    final testedAt = DateTime.fromMillisecondsSinceEpoch(1790000000000);

    test('maps names to ids in sort order', () {
      final entries = mapLatencyResults(
        results: [
          LatencyTestResult(
            proxyName: 'HK-01',
            delayMs: 42,
            testedAt: testedAt,
          ),
          LatencyTestResult(
            proxyName: 'HK-02',
            delayMs: -1,
            testedAt: testedAt,
          ),
          LatencyTestResult(
            proxyName: 'HK-03',
            delayMs: null,
            testedAt: testedAt,
          ),
        ],
        servers: const [
          XboardNode(id: 8, name: 'HK-02', sort: 2),
          XboardNode(id: 7, name: 'HK-01', sort: 1),
          XboardNode(id: 9, name: 'HK-03', sort: 3),
        ],
      );

      expect(entries, hasLength(3));
      expect(entries[0].serverId, 7);
      expect(entries[0].delayMs, 42);
      expect(entries[0].status, 'ok');
      expect(entries[0].testedAt, 1790000000);
      expect(entries[1].serverId, 8);
      expect(entries[1].delayMs, isNull);
      expect(entries[1].status, 'timeout');
      expect(entries[2].serverId, 9);
      expect(entries[2].delayMs, isNull);
      expect(entries[2].status, 'failed');
    });

    test('mirrors the panel dedup suffixes for repeated names', () {
      final entries = mapLatencyResults(
        results: [
          LatencyTestResult(
            proxyName: 'HK-01',
            delayMs: 10,
            testedAt: testedAt,
          ),
          LatencyTestResult(
            proxyName: 'HK-01 #2',
            delayMs: 20,
            testedAt: testedAt,
          ),
          LatencyTestResult(
            proxyName: 'HK-01 #3',
            delayMs: 30,
            testedAt: testedAt,
          ),
        ],
        servers: const [
          XboardNode(id: 1, name: 'HK-01', sort: 1),
          XboardNode(id: 2, name: 'HK-01', sort: 2),
          XboardNode(id: 3, name: 'HK-01', sort: 3),
        ],
      );

      expect([for (final entry in entries) entry.serverId], [1, 2, 3]);
      expect([for (final entry in entries) entry.delayMs], [10, 20, 30]);
    });

    test('same server through several groups reports once, best wins', () {
      final entries = mapLatencyResults(
        results: [
          LatencyTestResult(
            proxyName: 'HK-01',
            delayMs: -1,
            testedAt: testedAt,
          ),
          LatencyTestResult(
            proxyName: 'HK-01',
            delayMs: 80,
            testedAt: testedAt,
          ),
          LatencyTestResult(
            proxyName: 'HK-01',
            delayMs: 50,
            testedAt: testedAt,
          ),
        ],
        servers: const [XboardNode(id: 1, name: 'HK-01', sort: 1)],
      );
      expect(entries, hasLength(1));
      expect(entries.single.status, 'ok');
      expect(entries.single.delayMs, 50);
    });

    test('drops results with no matching server', () {
      final entries = mapLatencyResults(
        results: [
          LatencyTestResult(
            proxyName: 'HK-01',
            delayMs: 10,
            testedAt: testedAt,
          ),
          LatencyTestResult(
            proxyName: 'Elsewhere',
            delayMs: 10,
            testedAt: testedAt,
          ),
        ],
        servers: const [XboardNode(id: 1, name: 'HK-01', sort: 1)],
      );

      expect(entries, hasLength(1));
      expect(entries[0].serverId, 1);
    });

    test('returns nothing for empty results or servers', () {
      expect(
        mapLatencyResults(
          results: const [],
          servers: const [XboardNode(id: 1, name: 'HK-01')],
        ),
        isEmpty,
      );
      expect(
        mapLatencyResults(
          results: [
            LatencyTestResult(
              proxyName: 'HK-01',
              delayMs: 10,
              testedAt: testedAt,
            ),
          ],
          servers: const [],
        ),
        isEmpty,
      );
    });
  });
}
