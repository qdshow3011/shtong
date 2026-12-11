import 'package:shtong/models/models.dart';
import 'dart:async';

import 'package:shtong/common/common.dart';
import 'package:shtong/features/quick_connect/logic.dart';
import 'package:shtong/features/quick_connect/scenario.dart';
import 'package:shtong/features/quick_connect/state.dart';
import 'package:shtong/providers/providers.dart';
import 'package:shtong/state.dart';
import 'package:shtong/ui/icons/icons.dart';
import 'package:shtong/ui/ui.dart';
import 'package:shtong/views/proxies/card.dart';
import 'package:shtong/widgets/widgets.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'plans_view.dart';
import 'state.dart';
import 'view.dart';

/// Merged node list: subscription proxies (pickable, with delay) joined
/// with panel metadata (rate, online, maintenance, region) by name.
class XboardNodesView extends ConsumerStatefulWidget {
  const XboardNodesView({super.key});

  @override
  ConsumerState<XboardNodesView> createState() => _XboardNodesViewState();
}

class _XboardNodesViewState extends ConsumerState<XboardNodesView> {
  var _query = '';
  var _sort = NodeSort.recommended;

  @override
  void initState() {
    super.initState();
    unawaited(_refresh());
  }

  Future<void> _refresh() async {
    final notifier = ref.read(xboardProvider.notifier);
    await notifier.init().catchError((Object _) {});
    if (ref.read(xboardProvider).authed) {
      await notifier.syncAccount().catchError((Object _) {});
    }
    if (mounted) _validateScenario();
  }

  Future<void> _syncNow() async {
    final summary = await globalState.safeRun(
      () => ref.read(xboardProvider.notifier).syncConfigNow(),
      silence: false,
      title: currentAppLocalizations.xboardNodes,
    );
    if (summary == null) return;
    dialogs.showBanner(
      summary.applied
          ? currentAppLocalizations.configSyncDone(
              summary.syncedAt.show,
              summary.nodes,
              summary.groups,
            )
          : currentAppLocalizations.configSyncOtherProfile,
    );
    if (mounted) _validateScenario();
  }

  List<CatalogNode> _catalog() {
    final delayMap = ref.read(delayDataSourceProvider);
    return buildNodeCatalog(
      groups: ref.read(groupsProvider),
      selectedMap: ref.read(selectedMapProvider),
      panelNodes: ref.read(xboardProvider).servers,
      delays: {for (final byName in delayMap.values) ...byName},
      marks: ref.read(proxyMarksProvider),
    );
  }

  void _selectInGroup(Group group, CatalogNode node) {
    selectGroupProxy(
      ref,
      groupName: group.name,
      groupType: group.type,
      proxyName: node.name,
    );
    if (!ref.read(isStartProvider)) {
      unawaited(ref.read(setupActionProvider.notifier).setRunning(true));
    }
    dialogs.showBanner('${currentAppLocalizations.nodeSelected}: ${node.name}');
  }

  void _applyScenario(OverseasScenario scenario) {
    ref.read(overseasScenarioProvider.notifier).select(scenario);
    final pick = selectScenarioNode(_catalog(), scenario);
    final group = scenarioGroupFor(ref.read(groupsProvider), scenario);
    if (pick == null || group == null) {
      dialogs.showBanner(
        currentAppLocalizations.overseasScenarioNoEligible,
        level: BannerLevel.warning,
      );
      return;
    }
    _selectInGroup(group, pick);
  }

  void _validateScenario() {
    final scenario = ref.read(overseasScenarioProvider);
    if (scenario == OverseasScenario.general) return;
    final catalog = _catalog();
    if (catalog.isEmpty) return;
    final group = scenarioGroupFor(ref.read(groupsProvider), scenario);
    final selected = group?.getCurrentSelectedName(
      ref.read(selectedMapProvider)[group.name] ?? '',
    );
    if (scenarioSelectionStillEligible(
      nodes: catalog,
      scenario: scenario,
      selectedNodeName: selected,
    )) {
      return;
    }
    _applyScenario(scenario);
  }

  void _connect(CatalogNode node) {
    final scenario = ref.read(overseasScenarioProvider);
    if (scenario != OverseasScenario.general &&
        scenarioEligible(node, scenario)) {
      final group = scenarioGroupFor(ref.read(groupsProvider), scenario);
      if (group != null) {
        _selectInGroup(group, node);
        return;
      }
    }
    if (scenario.isAi && !scenarioEligible(node, scenario)) {
      ref
          .read(overseasScenarioProvider.notifier)
          .select(OverseasScenario.general);
      dialogs.showBanner(
        currentAppLocalizations.overseasScenarioManualExcluded,
        level: BannerLevel.warning,
      );
    }
    final groupName = node.groupName;
    final groupType = node.groupType;
    if (groupName == null || groupType == null) return;
    selectGroupProxy(
      ref,
      groupName: groupName,
      groupType: groupType,
      proxyName: node.name,
    );
    if (!ref.read(isStartProvider)) {
      unawaited(ref.read(setupActionProvider.notifier).setRunning(true));
    }
    dialogs.showBanner('${currentAppLocalizations.nodeSelected}: ${node.name}');
  }

  String _scenarioLabel(OverseasScenario scenario) {
    final l10n = context.appLocalizations;
    return switch (scenario) {
      OverseasScenario.general => l10n.overseasScenarioGeneral,
      OverseasScenario.ai => l10n.overseasScenarioAi,
      OverseasScenario.chatgpt => 'ChatGPT',
      OverseasScenario.claude => 'Claude',
      OverseasScenario.muse => 'Muse',
      OverseasScenario.gemini => 'Gemini',
      OverseasScenario.streaming => l10n.overseasScenarioStreaming,
      OverseasScenario.social => l10n.overseasScenarioSocial,
      OverseasScenario.work => l10n.overseasScenarioWork,
    };
  }

  String _emptyText(NodeEmptyReason reason) {
    final l10n = context.appLocalizations;
    return switch (reason) {
      NodeEmptyReason.signedOut => l10n.nodesEmptySignedOut,
      NodeEmptyReason.noPlan => l10n.nodesEmptyNoPlan,
      NodeEmptyReason.notSynced => l10n.nodesEmptyNotSynced,
      NodeEmptyReason.noNodes => l10n.nodesEmptyNoNodes,
      NodeEmptyReason.none => l10n.xboardNodesEmpty,
    };
  }

  String _subtitle(CatalogNode node) {
    final l10n = context.appLocalizations;
    return [
      if (node.rate != null) l10n.proxyRate(formatProxyRate(node.rate!)),
      if (node.maintenance)
        l10n.nodeMaintenance
      else if (node.online != null)
        node.online! ? l10n.xboardNodeOnline : l10n.xboardNodeOffline,
      if (node.favorite) l10n.favorite,
      if (node.recent) l10n.recentUse,
      if (!node.inSubscription) l10n.nodeNotInSubscription,
    ].join(' · ');
  }

  String _delayText(CatalogNode node) {
    final delay = node.delayMs;
    if (delay == null) return '';
    if (delay < 0) return context.appLocalizations.delayFailed;
    return '$delay ms';
  }

  @override
  Widget build(BuildContext context) {
    final state = ref.watch(xboardProvider);
    final l10n = context.appLocalizations;
    final groups = ref.watch(groupsProvider);
    final delayMap = ref.watch(delayDataSourceProvider);
    final delays = <String, int?>{
      for (final byName in delayMap.values) ...byName,
    };
    final catalog = buildNodeCatalog(
      groups: groups,
      selectedMap: ref.watch(selectedMapProvider),
      panelNodes: state.servers,
      delays: delays,
      marks: ref.watch(proxyMarksProvider),
    );
    final visible = sortCatalog(filterCatalog(catalog, _query), _sort);
    final grouped = groupCatalogByRegion(visible);
    final hasProfile = ref.watch(
      profilesProvider.select((profiles) => profiles.isNotEmpty),
    );
    final reason = nodeEmptyReason(
      authed: state.authed,
      hasPlan:
          state.subscribe?.plan != null ||
          (state.bootstrap?.planName.isNotEmpty ?? false),
      hasSubscriptionProfile: hasProfile,
      catalogCount: catalog.length,
    );
    final auto = autoSelectNode(catalog);
    final scenario = ref.watch(overseasScenarioProvider);
    final scenarioGroup = scenarioGroupFor(groups, scenario);
    final scenarioNode = scenarioGroup?.getCurrentSelectedName(
      ref.watch(selectedMapProvider)[scenarioGroup.name] ?? '',
    );
    final scenarioPick = selectScenarioNode(catalog, scenario);
    return Scaffold(
      title: l10n.xboardNodes,
      searchState: AppBarSearchState(
        onSearch: (value) => setState(() => _query = value),
      ),
      iconActions: [
        IconButtonData(
          glyph: AppGlyphs.bolt,
          tooltip: l10n.delayTest,
          onPressed: groups.isEmpty
              ? null
              : () => unawaited(
                  ref
                      .read(proxiesActionProvider.notifier)
                      .delayTestGroups(groups),
                ),
        ),
        IconButtonData(
          glyph: AppGlyphs.refresh,
          tooltip: l10n.xboardRefresh,
          isLoading: state.busy,
          onPressed: () => unawaited(_syncNow()),
        ),
      ],
      body: Builder(
        builder: (context) => NullStatusSwitcher(
          isLoading: catalog.isEmpty && state.busy,
          child: ListView(
            padding: context.listInsets.page().copyWith(
              top: context.sectionsTopPadding,
              bottom: 20 + context.bottomInset,
            ),
            children: [
              generateSection(
                title: l10n.overseasAppSelection,
                footer: l10n.overseasScenarioHint,
                items: [
                  ListItem<OverseasScenario>.options(
                    leading: const GlyphIcon(AppGlyphs.sparkle),
                    title: Text(l10n.overseasAppSelection),
                    subtitle: Text(
                      scenarioPick == null
                          ? l10n.overseasScenarioNoEligible
                          : '${_scenarioLabel(scenario)} · '
                                '${scenarioNode == null || scenarioNode.isEmpty ? scenarioPick.name : scenarioNode}',
                    ),
                    options: OverseasScenario.values,
                    value: scenario,
                    textBuilder: _scenarioLabel,
                    onChanged: _applyScenario,
                  ),
                ],
              ),
              generateSection(
                footer: l10n.nodeRateTrafficHint,
                items: [
                  DecorationListItem(
                    leading: const GlyphIcon(AppGlyphs.status),
                    title: Text(
                      catalog
                              .where((node) => node.selected)
                              .firstOrNull
                              ?.name ??
                          l10n.noCurrentNode,
                    ),
                    subtitle: Text(
                      ref.watch(isStartProvider)
                          ? l10n.running
                          : l10n.notRunning,
                    ),
                  ),
                  ListItem<NodeSort>.options(
                    leading: const GlyphIcon(AppGlyphs.sort),
                    title: Text(l10n.sort),
                    options: NodeSort.values,
                    value: _sort,
                    textBuilder: (sort) => switch (sort) {
                      NodeSort.recommended => l10n.sortRecommended,
                      NodeSort.delay => l10n.sortByDelay,
                      NodeSort.rate => l10n.sortByRate,
                    },
                    onChanged: (sort) => setState(() => _sort = sort),
                  ),
                  DecorationListItem(
                    leading: const GlyphIcon(AppGlyphs.sparkle),
                    title: Text(l10n.autoSelectNode),
                    subtitle: Text(auto?.name ?? _emptyText(reason)),
                    onPressed: auto == null ? null : () => _connect(auto),
                  ),
                  if (state.syncError != null)
                    DecorationListItem(
                      leading: const GlyphIcon(AppGlyphs.warning),
                      title: Text(l10n.syncFailedRetry),
                      subtitle: Text(state.syncError!),
                      onPressed: () => unawaited(_refresh()),
                    ),
                ],
              ),
              if (visible.isEmpty)
                generateSection(
                  items: [
                    DecorationListItem(title: Text(_emptyText(reason))),
                    if (reason == NodeEmptyReason.signedOut)
                      ListItem.open(
                        leading: const GlyphIcon(AppGlyphs.account),
                        title: Text(l10n.registerOrLogin),
                        widget: const XboardView(),
                      ),
                    if (reason == NodeEmptyReason.noPlan)
                      ListItem.open(
                        leading: const GlyphIcon(AppGlyphs.sparkle),
                        title: Text(l10n.goBuyPlan),
                        widget: const XboardPlansView(),
                      ),
                    if (reason == NodeEmptyReason.notSynced)
                      DecorationListItem(
                        leading: const GlyphIcon(AppGlyphs.refresh),
                        title: Text(l10n.syncNow),
                        onPressed: () => unawaited(_refresh()),
                      ),
                    if (reason == NodeEmptyReason.noNodes)
                      DecorationListItem(
                        leading: const GlyphIcon(AppGlyphs.refresh),
                        title: Text(l10n.xboardRefresh),
                        onPressed: () => unawaited(_refresh()),
                      ),
                  ],
                ),
              for (final entry in grouped.entries)
                generateSection(
                  title: entry.key,
                  items: [
                    for (final node in entry.value)
                      DecorationListItem(
                        leading: GlyphIcon(
                          node.maintenance || node.online == false
                              ? AppGlyphs.block
                              : AppGlyphs.status,
                        ),
                        title: Text(node.name),
                        subtitle: Text(_subtitle(node)),
                        trailing: Row(
                          mainAxisSize: MainAxisSize.min,
                          spacing: 8,
                          children: [
                            if (_delayText(node).isNotEmpty)
                              Text(_delayText(node)),
                            if (node.selected)
                              const GlyphIcon(AppGlyphs.checkCircle, size: 18),
                            GestureDetector(
                              onTap: () => ref
                                  .read(proxyMarksProvider.notifier)
                                  .toggleFavorite(node.name),
                              child: GlyphIcon(
                                AppGlyphs.star,
                                size: 18,
                                fill: node.favorite ? 1 : 0,
                              ),
                            ),
                          ],
                        ),
                        onPressed: node.usable ? () => _connect(node) : null,
                      ),
                  ],
                ),
            ],
          ),
        ),
      ),
    );
  }
}
