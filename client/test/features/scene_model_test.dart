import 'package:shtong/features/quick_connect/scenario.dart';
import 'package:shtong/features/quick_connect/scene_model.dart';
import 'package:shtong/features/xboard/models.dart';
import 'package:flutter_test/flutter_test.dart';

XboardAiModel _model(
  String id, {
  String provider = '',
  List<String> aliases = const [],
  double? promptPrice,
  double? completionPrice,
}) {
  return XboardAiModel(
    id: id,
    name: id,
    provider: provider,
    aliases: aliases,
    promptPrice: promptPrice,
    completionPrice: completionPrice,
  );
}

final _catalog = [
  _model('openai/gpt-6-luna', provider: 'openai', promptPrice: 0.1),
  _model('openai/gpt-6.2-sol', provider: 'openai', promptPrice: 1.0),
  _model(
    'anthropic/claude-sonnet-5.5',
    provider: 'anthropic',
    aliases: ['besthubs/balanced', 'besthubs/coding'],
    promptPrice: 0.5,
  ),
  _model(
    'meta-llama/llama-4-maverick',
    provider: 'meta-llama',
    promptPrice: 0.2,
  ),
  _model('google/gemini-4-neon', provider: 'google', promptPrice: 0.3),
];

const _mapping = {
  'general': ['besthubs/fast', 'besthubs/balanced'],
  'streaming': ['besthubs/fast', 'besthubs/balanced'],
  'ai': ['besthubs/balanced', 'besthubs/flagship'],
  'ai.chatgpt': ['openai/gpt-6.2-sol', 'besthubs/flagship'],
  'ai.claude': ['anthropic/claude-sonnet-5.5', 'besthubs/balanced'],
  'ai.muse': ['meta-llama/llama-4-maverick', 'besthubs/balanced'],
  'ai.gemini': ['google/gemini-4-neon', 'besthubs/balanced'],
  'ai.general': ['besthubs/balanced', 'besthubs/flagship'],
  'task.chat': ['besthubs/fast', 'besthubs/balanced'],
  'task.coding': ['besthubs/coding', 'anthropic/claude-sonnet-5.5'],
  'task.longform': ['besthubs/flagship', 'besthubs/balanced'],
};

void main() {
  group('pickSceneModel', () {
    test('AI app mapping wins, aliases resolve to catalog ids', () {
      final pick = pickSceneModel(
        models: _catalog,
        scenario: OverseasScenario.ai,
        app: AiApp.chatgpt,
        sceneModels: _mapping,
      );
      expect(pick?.modelId, 'openai/gpt-6.2-sol');
      expect(pick?.reason, SceneModelReason.mapping);
      expect(pick?.manual, isFalse);
    });

    test('task fine-tunes within the app vendor, never switches it', () {
      final pick = pickSceneModel(
        models: _catalog,
        scenario: OverseasScenario.ai,
        app: AiApp.chatgpt,
        task: AiTask.coding,
        sceneModels: _mapping,
      );
      expect(pick?.modelId, 'openai/gpt-6.2-sol');
      expect(pick?.reason, SceneModelReason.mapping);
    });

    test('task picks its candidate when it matches the app vendor', () {
      final pick = pickSceneModel(
        models: _catalog,
        scenario: OverseasScenario.ai,
        app: AiApp.claude,
        task: AiTask.coding,
        sceneModels: _mapping,
      );
      expect(pick?.modelId, 'anthropic/claude-sonnet-5.5');
      expect(pick?.reason, SceneModelReason.task);
    });

    test('task falls through to the app mapping when the vendor has none', () {
      final pick = pickSceneModel(
        models: _catalog,
        scenario: OverseasScenario.ai,
        app: AiApp.gemini,
        task: AiTask.coding,
        sceneModels: _mapping,
      );
      expect(pick?.modelId, 'google/gemini-4-neon');
      expect(pick?.reason, SceneModelReason.mapping);
    });

    test('missing app mapping falls back to the ai default', () {
      final pick = pickSceneModel(
        models: _catalog,
        scenario: OverseasScenario.ai,
        app: AiApp.muse,
        sceneModels: {'ai': _mapping['ai']!},
      );
      expect(pick?.modelId, 'anthropic/claude-sonnet-5.5');
      expect(pick?.reason, SceneModelReason.mapping);
    });

    test('no mapping falls back to the app vendor, then cheapest', () {
      final vendorPick = pickSceneModel(
        models: _catalog,
        scenario: OverseasScenario.ai,
        app: AiApp.muse,
      );
      expect(vendorPick?.modelId, 'meta-llama/llama-4-maverick');
      expect(vendorPick?.reason, SceneModelReason.provider);
      final cheapPick = pickSceneModel(
        models: _catalog,
        scenario: OverseasScenario.ai,
        app: AiApp.general,
      );
      expect(cheapPick?.modelId, 'openai/gpt-6-luna');
      expect(cheapPick?.reason, SceneModelReason.cheapest);
    });

    test('non-AI scenes use their own mapping', () {
      final pick = pickSceneModel(
        models: _catalog,
        scenario: OverseasScenario.streaming,
        sceneModels: _mapping,
      );
      expect(pick?.modelId, 'anthropic/claude-sonnet-5.5');
      expect(pick?.reason, SceneModelReason.mapping);
    });

    test('empty catalog returns null', () {
      expect(pickSceneModel(models: [], scenario: OverseasScenario.ai), isNull);
    });

    test('alias labels are stable and unknown aliases pass through', () {
      expect(aliasLabel('besthubs/fast'), '快速');
      expect(aliasLabel('besthubs/coding'), '编程');
      expect(aliasLabel('besthubs/flagship'), '旗舰');
      expect(aliasLabel('besthubs/new'), 'besthubs/new');
    });
  });

  group('XboardAiOverview scene_models parsing', () {
    test('parses the panel mapping and drops non-string entries', () {
      final overview = XboardAiOverview.fromJson({
        'scene_models': {
          'ai.chatgpt': ['openai/gpt-6.2-sol'],
          'task.coding': ['besthubs/coding', 42],
          'bogus': 'not-a-list',
        },
        'models': [],
      });
      expect(overview.sceneModels['ai.chatgpt'], ['openai/gpt-6.2-sol']);
      expect(overview.sceneModels['task.coding'], ['besthubs/coding']);
      expect(overview.sceneModels.containsKey('bogus'), isFalse);
    });
  });

  test('cheapest ignores unknown prices and counts output price', () {
    final pick = pickSceneModel(
      models: [
        _model('unknown/free-looking'),
        _model('cheap-in/dear-out', promptPrice: 0.01, completionPrice: 9),
        _model('balanced/model', promptPrice: 0.5, completionPrice: 0.5),
      ],
      scenario: OverseasScenario.streaming,
    );
    expect(pick?.modelId, 'balanced/model');
    expect(pick?.reason, SceneModelReason.cheapest);
  });

  test('task candidates walk to the same-vendor entry', () {
    final pick = pickSceneModel(
      models: _catalog,
      scenario: OverseasScenario.ai,
      app: AiApp.chatgpt,
      task: AiTask.coding,
      sceneModels: {
        'task.coding': ['anthropic/claude-sonnet-5.5', 'openai/gpt-6-luna'],
      },
    );
    expect(pick?.modelId, 'openai/gpt-6-luna');
    expect(pick?.reason, SceneModelReason.task);
  });
}
