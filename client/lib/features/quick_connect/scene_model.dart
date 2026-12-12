import 'package:shtong/features/xboard/models.dart';

import 'scenario.dart';

/// Why a model was picked for a scene, in order of preference.
enum SceneModelReason { mapping, task, provider, cheapest, first }

/// A model picked for a scene: [modelId] is a catalog model id, never an
/// alias, so the chat and one-click config can use it directly.
class SceneModelPick {
  const SceneModelPick({
    required this.modelId,
    required this.reason,
    this.manual = false,
  });

  final String modelId;
  final SceneModelReason reason;
  final bool manual;

  SceneModelPick asManual() =>
      SceneModelPick(modelId: modelId, reason: reason, manual: true);

  SceneModelPick asAuto() =>
      SceneModelPick(modelId: modelId, reason: reason, manual: false);
}

/// Display label for a stable model alias id, e.g. `besthubs/fast` -> 快速.
/// Unknown aliases fall back to the id itself so a new alias never renders
/// blank.
String aliasLabel(String alias) {
  return switch (alias) {
    'besthubs/fast' => '快速',
    'besthubs/balanced' => '均衡',
    'besthubs/coding' => '编程',
    'besthubs/flagship' => '旗舰',
    _ => alias,
  };
}

SceneModelReason? sceneModelReasonFromKey(String? key) {
  if (key == null) return null;
  for (final reason in SceneModelReason.values) {
    if (reason.name == key) return reason;
  }
  return null;
}

XboardAiModel? _resolveCandidate(
  String candidate,
  Map<String, XboardAiModel> byId,
  Map<String, XboardAiModel> byAlias,
) {
  return byId[candidate] ?? byAlias[candidate];
}

XboardAiModel? _firstCandidate(
  List<String>? candidates,
  Map<String, XboardAiModel> byId,
  Map<String, XboardAiModel> byAlias,
) {
  if (candidates == null) return null;
  for (final candidate in candidates) {
    final model = _resolveCandidate(candidate, byId, byAlias);
    if (model != null) return model;
  }
  return null;
}

/// Best model for a scene from [models] (chat models only, in directory
/// order). [sceneModels] is the panel mapping; keys are level-1 scene names
/// (`general`, `ai`, …), AI level-2 names (`ai.chatgpt`, …) and task names
/// (`task.coding`, …). Entries missing from the catalog are skipped, so a
/// stale mapping can never pick a model the panel no longer serves.
///
/// Order for an AI app: task candidates within the app's vendor (a task
/// fine-tunes the app, never switches it), then the app's own mapping, the
/// `ai` default, the vendor's first model, the cheapest model, the first.
/// Order for other scenes: the scene mapping, then cheapest, then first.
SceneModelPick? pickSceneModel({
  required List<XboardAiModel> models,
  required OverseasScenario scenario,
  AiApp app = AiApp.general,
  AiTask task = AiTask.none,
  Map<String, List<String>>? sceneModels,
}) {
  if (models.isEmpty) return null;
  final byId = {for (final model in models) model.id: model};
  final byAlias = <String, XboardAiModel>{};
  for (final model in models) {
    for (final alias in model.aliases) {
      byAlias.putIfAbsent(alias, () => model);
    }
  }
  if (scenario == OverseasScenario.ai) {
    if (task != AiTask.none) {
      final vendor = app.provider;
      // Walk every task candidate: the first may belong to another
      // vendor while a later one matches this app.
      for (final candidate
          in sceneModels?['task.${task.name}'] ?? const <String>[]) {
        final taskModel = _resolveCandidate(candidate, byId, byAlias);
        if (taskModel != null &&
            (vendor == null || taskModel.provider == vendor)) {
          return SceneModelPick(
            modelId: taskModel.id,
            reason: SceneModelReason.task,
          );
        }
      }
    }
    final appModel = _firstCandidate(
      sceneModels?['ai.${app.name}'],
      byId,
      byAlias,
    );
    if (appModel != null) {
      return SceneModelPick(
        modelId: appModel.id,
        reason: SceneModelReason.mapping,
      );
    }
    final aiModel = _firstCandidate(sceneModels?['ai'], byId, byAlias);
    if (aiModel != null) {
      return SceneModelPick(
        modelId: aiModel.id,
        reason: SceneModelReason.mapping,
      );
    }
    final provider = app.provider;
    if (provider != null) {
      for (final model in models) {
        if (model.provider == provider) {
          return SceneModelPick(
            modelId: model.id,
            reason: SceneModelReason.provider,
          );
        }
      }
    }
  } else {
    final mapped = _firstCandidate(sceneModels?[scenario.name], byId, byAlias);
    if (mapped != null) {
      return SceneModelPick(
        modelId: mapped.id,
        reason: SceneModelReason.mapping,
      );
    }
  }
  // Unknown price is not free: unpriced models rank last. Input and
  // output both count (output usually dominates chat cost).
  double? priceOf(XboardAiModel model) {
    final prompt = model.promptPrice;
    final completion = model.completionPrice;
    if (prompt == null && completion == null) return null;
    return (prompt ?? completion!) + (completion ?? prompt!);
  }

  XboardAiModel? cheapest;
  for (final model in models) {
    final price = priceOf(model);
    if (price == null) continue;
    final best = cheapest == null ? null : priceOf(cheapest);
    if (best == null || price < best) cheapest = model;
  }
  if (cheapest != null && scenario != OverseasScenario.general) {
    return SceneModelPick(
      modelId: cheapest.id,
      reason: SceneModelReason.cheapest,
    );
  }
  return SceneModelPick(
    modelId: models.first.id,
    reason: SceneModelReason.first,
  );
}
