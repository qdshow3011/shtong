import 'package:shtong/enum/enum.dart';
import 'package:shtong/features/quick_connect/logic.dart';
import 'package:shtong/features/quick_connect/scenario.dart';
import 'package:shtong/features/xboard/models.dart';
import 'package:shtong/models/models.dart';
import 'package:flutter_test/flutter_test.dart';

CatalogNode _node(
  String name, {
  String region = '',
  List<String> tags = const [],
  int? delayMs,
  double? rate,
  bool? online = true,
  bool favorite = false,
  bool recent = false,
}) {
  return CatalogNode(
    name: name,
    groupName: 'BestHubs',
    groupType: GroupType.Selector,
    region: region,
    tags: tags,
    delayMs: delayMs,
    rate: rate,
    online: online,
    favorite: favorite,
    recent: recent,
  );
}

void main() {
  group('region code recognition', () {
    test('panel field, tags, names and flags', () {
      expect(regionCodeOf(region: '香港', name: 'Node'), 'HK');
      expect(regionCodeOf(tags: ['region:澳门'], name: 'Node'), 'MO');
      expect(regionCodeOf(name: '🇺🇸 Los Angeles 01'), 'US');
      expect(regionCodeOf(name: 'JP Tokyo'), 'JP');
      expect(regionCodeOf(name: '新加坡 SG 01'), 'SG');
      expect(regionCodeOf(name: '中国大陆 01'), 'CN');
      expect(regionCodeOf(name: 'BUSINESS Node'), isNull);
      expect(regionCodeOf(name: 'Node 1'), isNull);
    });
  });

  group('AI eligibility', () {
    final nodes = [
      _node('香港 01', delayMs: 10),
      _node('澳门 01', delayMs: 12),
      _node('大陆 01', region: 'CN', delayMs: 8),
      _node('Mystery 01', delayMs: 5),
      _node('日本 01', delayMs: 60),
      _node('美国 01', delayMs: 150),
    ];

    test('ChatGPT/Claude/Muse/Gemini never pick HK, MO, CN or unknown', () {
      for (final scenario in [
        OverseasScenario.ai,
        OverseasScenario.chatgpt,
        OverseasScenario.claude,
        OverseasScenario.muse,
        OverseasScenario.gemini,
      ]) {
        expect(selectScenarioNode(nodes, scenario)?.name, '日本 01');
      }
    });

    test('general scene may use Hong Kong but not mainland', () {
      expect(
        selectScenarioNode(nodes, OverseasScenario.general)?.name,
        'Mystery 01',
      );
      expect(
        scenarioEligible(
          _node('大陆 01', region: 'CN'),
          OverseasScenario.general,
        ),
        isFalse,
      );
    });

    test('no eligible node returns null instead of a blocked exit', () {
      expect(
        selectScenarioNode([
          _node('香港 01'),
          _node('澳门 01'),
          _node('Mystery 01'),
        ], OverseasScenario.chatgpt),
        isNull,
      );
    });

    test('offline and maintenance nodes are skipped', () {
      final pick = selectScenarioNode([
        _node('日本 01', delayMs: 30, online: false),
        _node('美国 01', delayMs: 200),
      ], OverseasScenario.ai);
      expect(pick?.name, '美国 01');
    });
  });

  group('scenario selection', () {
    test('favorites and delay decide among eligible nodes', () {
      final pick = selectScenarioNode([
        _node('日本 01', delayMs: 40),
        _node('美国 01', delayMs: 300, favorite: true),
      ], OverseasScenario.claude);
      expect(pick?.name, '美国 01');
    });

    test('scene group wins, main selector is the fallback', () {
      Group group(String name, {bool? hidden}) => Group(
        type: GroupType.Selector,
        name: name,
        hidden: hidden,
        all: const [Proxy(name: '日本 01', type: 'ss')],
      );
      final withScene = [group('BestHubs'), group('ChatGPT', hidden: true)];
      expect(
        scenarioGroupFor(withScene, OverseasScenario.chatgpt)?.name,
        'ChatGPT',
      );
      expect(
        scenarioGroupFor([group('BestHubs')], OverseasScenario.chatgpt)?.name,
        'BestHubs',
      );
      expect(
        scenarioGroupFor(withScene, OverseasScenario.general)?.name,
        'BestHubs',
      );
    });

    test('subscription update revalidation catches a vanished node', () {
      final nodes = [_node('日本 01'), _node('香港 01')];
      expect(
        scenarioSelectionStillEligible(
          nodes: nodes,
          scenario: OverseasScenario.gemini,
          selectedNodeName: '日本 01',
        ),
        isTrue,
      );
      expect(
        scenarioSelectionStillEligible(
          nodes: nodes,
          scenario: OverseasScenario.gemini,
          selectedNodeName: '香港 01',
        ),
        isFalse,
      );
      expect(
        scenarioSelectionStillEligible(
          nodes: nodes,
          scenario: OverseasScenario.gemini,
          selectedNodeName: '美国 01',
        ),
        isFalse,
      );
    });

    test('storage key round-trips and defaults to general', () {
      expect(
        OverseasScenarioInfo.fromStorageKey('chatgpt'),
        OverseasScenario.chatgpt,
      );
      expect(
        OverseasScenarioInfo.fromStorageKey('nope'),
        OverseasScenario.general,
      );
      expect(OverseasScenario.claude.storageKey, 'claude');
    });
  });

  group('bootstrap scenarios', () {
    test('parses scenario metadata without node credentials', () {
      final bootstrap = XboardBootstrap.fromJson({
        'scenarios': [
          {
            'key': 'chatgpt',
            'group': 'ChatGPT',
            'ai': true,
            'excluded_regions': ['HK', 'MO', 'CN'],
            'preferred_regions': ['US', 'JP'],
          },
          {'key': 'general', 'group': null, 'ai': false},
        ],
      });
      expect(bootstrap.scenarios.length, 2);
      expect(bootstrap.scenarios.first.group, 'ChatGPT');
      expect(bootstrap.scenarios.first.excludedRegions, ['HK', 'MO', 'CN']);
      expect(bootstrap.scenarios.last.group, isNull);
    });
  });
}
