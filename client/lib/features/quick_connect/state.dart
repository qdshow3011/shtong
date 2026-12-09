import 'dart:async';

import 'package:shtong/common/preferences.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'logic.dart';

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
