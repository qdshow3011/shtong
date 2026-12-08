import 'dart:async';

import 'package:shtong/common/common.dart';
import 'package:shtong/state.dart';
import 'package:shtong/ui/icons/icons.dart';
import 'package:shtong/ui/ui.dart';
import 'package:shtong/widgets/widgets.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'state.dart';

class XboardNodesView extends ConsumerStatefulWidget {
  const XboardNodesView({super.key});

  @override
  ConsumerState<XboardNodesView> createState() => _XboardNodesViewState();
}

class _XboardNodesViewState extends ConsumerState<XboardNodesView> {
  @override
  void initState() {
    super.initState();
    unawaited(
      ref
          .read(xboardProvider.notifier)
          .refreshServers()
          .catchError((Object _) {}),
    );
  }

  @override
  Widget build(BuildContext context) {
    final state = ref.watch(xboardProvider);
    final appLocalizations = context.appLocalizations;
    return Scaffold(
      title: appLocalizations.xboardNodes,
      iconActions: [
        IconButtonData(
          glyph: AppGlyphs.refresh,
          tooltip: appLocalizations.xboardRefresh,
          isLoading: state.busy,
          onPressed: () {
            unawaited(
              globalState.safeRun(
                () => ref.read(xboardProvider.notifier).refreshServers(),
                silence: false,
                title: appLocalizations.xboardNodes,
              ),
            );
          },
        ),
      ],
      body: NullStatusSwitcher(
        isLoading: state.servers.isEmpty && state.busy,
        child: ListView(
          padding: context.listInsets.page().copyWith(
                top: context.sectionsTopPadding,
                bottom: 20 + context.bottomInset,
              ),
          children: [
            generateSection(
              footer: appLocalizations.xboardNodeMetaOnly,
              items: [
                if (state.servers.isEmpty && !state.busy)
                  DecorationListItem(
                    title: Text(appLocalizations.xboardNodesEmpty),
                  ),
                for (final node in state.servers)
                  DecorationListItem(
                    leading: GlyphIcon(
                      node.isOnline ? AppGlyphs.status : AppGlyphs.block,
                    ),
                    title: Text(node.name),
                    subtitle: Text(
                      [
                        node.type,
                        if (node.tags.isNotEmpty) node.tags.join(', '),
                        '${appLocalizations.xboardRate} ${node.rate}',
                      ].join(' · '),
                    ),
                    trailing: Text(
                      node.isOnline
                          ? appLocalizations.xboardNodeOnline
                          : appLocalizations.xboardNodeOffline,
                    ),
                  ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}
