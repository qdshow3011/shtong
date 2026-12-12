import 'package:shtong/enum/enum.dart';
import 'package:shtong/models/models.dart';

import 'logic.dart';

/// Overseas app / scene selection, simplified taxonomy (2026-12-12):
/// 5 level-1 classes only. AI 应用 is the only one with a level-2 split
/// ([AiApp], by which AI), and an optional [AiTask] preference inside it.
/// Tasks are never scenes of their own. The panel subscription still
/// generates one hidden proxy group per AI app plus one per level-1 class;
/// old flat scene names survive only as those group names and as legacy
/// mapping keys on the panel.
enum OverseasScenario { general, streaming, social, work, ai }

/// Level-2 under AI 应用: which AI to use.
enum AiApp { general, chatgpt, claude, muse, gemini }

extension AiAppInfo on AiApp {
  String get storageKey => name;

  /// Vendor prefix of this app's models; null for 通用 AI (no vendor pin).
  String? get provider => switch (this) {
    AiApp.chatgpt => 'openai',
    AiApp.claude => 'anthropic',
    AiApp.muse => 'meta-llama',
    AiApp.gemini => 'google',
    AiApp.general => null,
  };

  /// Panel-generated proxy group for this app.
  String get groupName => switch (this) {
    AiApp.general => 'AI应用',
    AiApp.chatgpt => 'ChatGPT',
    AiApp.claude => 'Claude',
    AiApp.muse => 'Muse',
    AiApp.gemini => 'Gemini',
  };

  static AiApp fromStorageKey(String? key) {
    for (final app in AiApp.values) {
      if (app.name == key) return app;
    }
    return AiApp.general;
  }
}

/// Optional task preference inside an AI app; [none] means the app's
/// default best model. A task fine-tunes within the app, never switches it.
enum AiTask { none, chat, coding, translate, longform, writing, review }

extension AiTaskInfo on AiTask {
  String get storageKey => name;

  static AiTask fromStorageKey(String? key) {
    for (final task in AiTask.values) {
      if (task.name == key) return task;
    }
    return AiTask.none;
  }
}

extension OverseasScenarioInfo on OverseasScenario {
  String get storageKey => name;

  bool get isAi => this == OverseasScenario.ai;

  /// Panel-generated proxy group for this scene; null for the general scene,
  /// which uses the main selector group. The AI group depends on [app].
  String? groupNameFor(AiApp app) => switch (this) {
    OverseasScenario.general => null,
    OverseasScenario.ai => app.groupName,
    OverseasScenario.streaming => '流媒体',
    OverseasScenario.social => '社交通讯',
    OverseasScenario.work => '开发办公',
  };

  static OverseasScenario fromStorageKey(String? key) {
    // Stored flat AI scenes from before the simplification land on AI 应用;
    // the app itself is recovered by AiAppNotifier from the same key.
    if (key == 'chatgpt' ||
        key == 'claude' ||
        key == 'muse' ||
        key == 'gemini') {
      return OverseasScenario.ai;
    }
    for (final scenario in OverseasScenario.values) {
      if (scenario.name == key) return scenario;
    }
    return OverseasScenario.general;
  }
}

const aiExcludedRegionCodes = {'HK', 'MO', 'CN'};

const _preferredRegionCodes = [
  'US',
  'JP',
  'SG',
  'TW',
  'KR',
  'GB',
  'DE',
  'FR',
  'NL',
  'CA',
  'AU',
];

const _regionCodeKeywords = <String, List<String>>{
  'HK': ['hk', 'hong kong', 'hongkong', '香港'],
  'MO': ['mo', 'macao', 'macau', '澳门', '澳門'],
  'CN': ['cn', 'china', '中国', '中國', '大陆', '大陸', '内地', '內地'],
  'TW': ['tw', 'taiwan', 'taipei', '台湾', '台灣', '台北'],
  'JP': ['jp', 'japan', 'tokyo', 'osaka', '日本', '东京', '東京', '大阪'],
  'KR': ['kr', 'korea', 'seoul', '韩国', '韓國', '首尔', '首爾'],
  'SG': ['sg', 'singapore', '新加坡', '狮城', '獅城'],
  'US': [
    'us',
    'usa',
    'united states',
    'america',
    'los angeles',
    '洛杉矶',
    '洛杉磯',
    'san jose',
    '圣何塞',
    '聖何塞',
    'seattle',
    '西雅图',
    '西雅圖',
    'dallas',
    '达拉斯',
    '達拉斯',
    'silicon valley',
    '硅谷',
    '矽谷',
    'new york',
    '纽约',
    '紐約',
    '美国',
    '美國',
  ],
  'CA': ['ca', 'canada', 'toronto', '加拿大', '多伦多', '多倫多'],
  'GB': ['gb', 'uk', 'united kingdom', 'london', '英国', '英國', '伦敦', '倫敦'],
  'DE': ['de', 'germany', 'frankfurt', '德国', '德國', '法兰克福', '法蘭克福'],
  'FR': ['fr', 'france', 'paris', '法国', '法國', '巴黎'],
  'NL': ['nl', 'netherlands', 'amsterdam', '荷兰', '荷蘭', '阿姆斯特丹'],
  'AU': ['au', 'australia', 'sydney', '澳大利亚', '澳大利亞', '悉尼'],
  'IN': ['in', 'india', 'mumbai', '印度', '孟买', '孟買'],
  'TH': ['th', 'thailand', 'bangkok', '泰国', '泰國', '曼谷'],
  'VN': ['vn', 'vietnam', '越南'],
  'PH': ['ph', 'philippines', 'manila', '菲律宾', '菲律賓', '马尼拉', '馬尼拉'],
  'MY': ['my', 'malaysia', 'kuala lumpur', '马来西亚', '馬來西亞', '吉隆坡'],
  'ID': ['id', 'indonesia', 'jakarta', '印度尼西亚', '印度尼西亞', '雅加达', '雅加達'],
  'RU': ['ru', 'russia', 'moscow', '俄罗斯', '俄羅斯', '莫斯科'],
  'TR': ['tr', 'turkey', 'istanbul', '土耳其', '伊斯坦布尔', '伊斯坦布爾'],
  'BR': ['br', 'brazil', '巴西'],
  'AE': ['ae', 'uae', 'dubai', '阿联酋', '阿聯酋', '迪拜'],
};

String? _flagRegionCode(String value) {
  final letters = <int>[];
  for (final rune in value.runes) {
    if (rune >= 0x1F1E6 && rune <= 0x1F1FF) letters.add(rune);
  }
  if (letters.length < 2) return null;
  final code = String.fromCharCodes([
    0x41 + letters[0] - 0x1F1E6,
    0x41 + letters[1] - 0x1F1E6,
  ]);
  return _regionCodeKeywords.containsKey(code) ? code : null;
}

bool _matchesRegionCode(String code, String haystack) {
  final lower = haystack.toLowerCase();
  for (final keyword in _regionCodeKeywords[code]!) {
    if (keyword.length <= 3 && RegExp(r'^[a-z]+$').hasMatch(keyword)) {
      if (lower.split(RegExp(r'[^a-z]+')).contains(keyword)) return true;
    } else if (lower.contains(keyword)) {
      return true;
    }
  }
  return false;
}

/// Normalised region code from the panel region field, tags, then the node
/// name (flags included). Null means unknown; AI scenes never pick unknown.
String? regionCodeOf({
  String region = '',
  List<String> tags = const [],
  String name = '',
}) {
  final haystacks = [region, ...tags, name];
  for (final haystack in haystacks) {
    final flag = _flagRegionCode(haystack);
    if (flag != null) return flag;
  }
  if (region.trim().isNotEmpty) {
    for (final code in _regionCodeKeywords.keys) {
      if (_matchesRegionCode(code, region)) return code;
    }
  }
  for (final code in _regionCodeKeywords.keys) {
    for (final haystack in haystacks) {
      if (_matchesRegionCode(code, haystack)) return code;
    }
  }
  return null;
}

String? regionCodeOfNode(CatalogNode node) =>
    regionCodeOf(region: node.region, tags: node.tags, name: node.name);

bool scenarioEligible(CatalogNode node, OverseasScenario scenario) {
  if (!node.usable) return false;
  final code = regionCodeOfNode(node);
  if (scenario.isAi) {
    return code != null && !aiExcludedRegionCodes.contains(code);
  }
  return code != 'CN';
}

int _regionPreference(String? code) {
  final index = _preferredRegionCodes.indexOf(code ?? '');
  return index < 0 ? _preferredRegionCodes.length : index;
}

/// Best eligible node for a scene: online first, then favorites/recent,
/// measured delay, preferred region, rate, panel order. Nodes that failed
/// a live verification this session ([demoted]) sink below all others.
CatalogNode? selectScenarioNode(
  List<CatalogNode> nodes,
  OverseasScenario scenario, {
  Set<String> demoted = const {},
}) {
  final ranked = rankScenarioNodes(nodes, scenario, demoted: demoted);
  return ranked.firstOrNull;
}

/// Ranked eligible nodes for a scene, best first; the verification gate
/// walks this list until one node actually connects.
List<CatalogNode> rankScenarioNodes(
  List<CatalogNode> nodes,
  OverseasScenario scenario, {
  Set<String> demoted = const {},
}) {
  final eligible = [
    for (final node in nodes)
      if (scenarioEligible(node, scenario)) node,
  ];
  if (eligible.isEmpty) return const [];
  final indexed = eligible.indexed.toList();
  int delayRank(CatalogNode node) {
    final delay = node.delayMs;
    if (delay == null) return 1 << 30;
    if (delay < 0) return 1 << 29;
    return delay;
  }

  indexed.sort((a, b) {
    int compare() {
      final demote = (demoted.contains(a.$2.name) ? 1 : 0).compareTo(
        demoted.contains(b.$2.name) ? 1 : 0,
      );
      if (demote != 0) return demote;
      final online = (b.$2.online == true ? 1 : 0).compareTo(
        a.$2.online == true ? 1 : 0,
      );
      if (online != 0) return online;
      final favorite = (b.$2.favorite ? 1 : 0).compareTo(a.$2.favorite ? 1 : 0);
      if (favorite != 0) return favorite;
      final recent = (b.$2.recent ? 1 : 0).compareTo(a.$2.recent ? 1 : 0);
      if (recent != 0) return recent;
      final delay = delayRank(a.$2).compareTo(delayRank(b.$2));
      if (delay != 0) return delay;
      final region = _regionPreference(
        regionCodeOfNode(a.$2),
      ).compareTo(_regionPreference(regionCodeOfNode(b.$2)));
      if (region != 0) return region;
      final rate = (a.$2.rate ?? double.infinity).compareTo(
        b.$2.rate ?? double.infinity,
      );
      if (rate != 0) return rate;
      final sort = a.$2.sort.compareTo(b.$2.sort);
      if (sort != 0) return sort;
      return a.$1.compareTo(b.$1);
    }

    return compare();
  });
  return [for (final entry in indexed) entry.$2];
}

/// The group a scene selection writes to: the panel-generated scene group
/// when the subscription carries it, otherwise the main visible selector
/// (older subscriptions still get an eligible node picked for them).
Group? scenarioGroupFor(
  List<Group> groups,
  OverseasScenario scenario, {
  AiApp app = AiApp.general,
}) {
  final groupName = scenario.groupNameFor(app);
  if (groupName != null) {
    for (final group in groups) {
      if (group.name == groupName) return group;
    }
  }
  final sceneGroupNames = {
    for (final item in OverseasScenario.values)
      item.groupNameFor(AiApp.general),
    for (final aiApp in AiApp.values) aiApp.groupName,
  }.whereType<String>().toSet();
  for (final group in groups) {
    if (group.hidden == true ||
        group.name == 'GLOBAL' ||
        sceneGroupNames.contains(group.name) ||
        group.type != GroupType.Selector) {
      continue;
    }
    return group;
  }
  for (final group in groups) {
    if (group.name != 'GLOBAL' && !sceneGroupNames.contains(group.name)) {
      return group;
    }
  }
  return null;
}

/// Whether the node currently selected for [scenario] is still eligible
/// after a subscription update; false also when it vanished.
bool scenarioSelectionStillEligible({
  required List<CatalogNode> nodes,
  required OverseasScenario scenario,
  required String? selectedNodeName,
}) {
  if (selectedNodeName == null || selectedNodeName.isEmpty) return false;
  for (final node in nodes) {
    if (node.name == selectedNodeName) {
      return scenarioEligible(node, scenario);
    }
  }
  return false;
}
