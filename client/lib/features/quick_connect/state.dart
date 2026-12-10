import 'dart:async';

import 'package:shtong/common/preferences.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'logic.dart';
import 'scenario.dart';

/// Favorites and recent picks, loaded once from local preferences and kept
/// in memory afterwards. Writes are fire-and-forget name lists; a failed
/// write only loses a mark, never a connection setting.
class ProxyMarksNotifier extends Notifier<ProxyMarks> {
  var _loaded = false;

  @override
  ProxyMarks build() {
    unawaited(_load());
    return const ProxyMarks();
  }

  Future<void> _load() async {
    if (_loaded) return;
    _loaded = true;
    final preferences = Preferences();
    final marks = ProxyMarks.fromLists(
      favorites: await preferences.getFavoriteProxies(),
      recent: await preferences.getRecentProxies(),
    );
    if (!ref.mounted) return;
    // A pick made before the load finished is newer than the stored lists.
    if (state.isEmpty) state = marks;
  }

  void toggleFavorite(String name) {
    state = state.toggleFavorite(name);
    unawaited(Preferences().saveFavoriteProxies(state.favorites.toList()));
  }

  void recordRecent(String name) {
    final next = state.recordRecent(name);
    if (identical(next, state)) return;
    state = next;
    unawaited(Preferences().saveRecentProxies(state.recent));
  }
}

final proxyMarksProvider = NotifierProvider<ProxyMarksNotifier, ProxyMarks>(
  ProxyMarksNotifier.new,
);

/// Persisted overseas app / scene selection.
class OverseasScenarioNotifier extends Notifier<OverseasScenario> {
  var _loaded = false;

  @override
  OverseasScenario build() {
    unawaited(_load());
    return OverseasScenario.general;
  }

  Future<void> _load() async {
    if (_loaded) return;
    _loaded = true;
    final stored = await Preferences().getOverseasScenario();
    if (!ref.mounted) return;
    if (state == OverseasScenario.general) {
      state = OverseasScenarioInfo.fromStorageKey(stored);
    }
  }

  void select(OverseasScenario scenario) {
    state = scenario;
    unawaited(Preferences().saveOverseasScenario(scenario.storageKey));
  }
}

final overseasScenarioProvider =
    NotifierProvider<OverseasScenarioNotifier, OverseasScenario>(
      OverseasScenarioNotifier.new,
    );
