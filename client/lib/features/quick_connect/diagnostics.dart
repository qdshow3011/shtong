import 'dart:async';

import 'package:shtong/common/common.dart';
import 'package:shtong/enum/enum.dart';
import 'package:shtong/features/xboard/state.dart';
import 'package:shtong/models/models.dart';
import 'package:shtong/providers/providers.dart';
import 'package:shtong/state.dart';
import 'package:shtong/ui/icons/icons.dart';
import 'package:shtong/ui/ui.dart';
import 'package:shtong/widgets/widgets.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'logic.dart';

Future<void> showDiagnosticsSheet(BuildContext context) {
  return showNestedSheet<void>(
    context,
    builder: (_) => const _DiagnosticsView(),
  );
}

/// One-tap diagnostics over state the app already owns. Refresh re-reads the
/// panel session/subscription and node status; it never imports a profile,
/// changes a node, or probes through a route the user did not ask for.
class _DiagnosticsView extends ConsumerStatefulWidget {
  const _DiagnosticsView();

  @override
  ConsumerState<_DiagnosticsView> createState() => __DiagnosticsViewState();
}

class __DiagnosticsViewState extends ConsumerState<_DiagnosticsView> {
  var _refreshing = false;

  @override
  void initState() {
    super.initState();
    unawaited(_refresh());
  }

  Future<void> _refresh() async {
    if (_refreshing) return;
    setState(() => _refreshing = true);
    try {
      final notifier = ref.read(xboardProvider.notifier);
      await notifier.init();
      if (ref.read(xboardProvider).authed) {
        await notifier
            .syncAccount(importProfile: false)
            .catchError((Object _) {});
      }
    } finally {
      if (mounted) setState(() => _refreshing = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final appLocalizations = context.appLocalizations;
    final xboard = ref.watch(xboardProvider);
    final mode = ref.watch(
      patchClashConfigProvider.select((state) => state.mode),
    );
    final groups = ref.watch(groupsProvider);
    final selectedMap = ref.watch(selectedMapProvider);
    final selection = currentSelectionOf(
      mode: mode,
      groups: groups,
      selectedMap: selectedMap,
    );
    final delay = selection == null
        ? null
        : ref.watch(delayProvider(proxyName: selection.group));
    final config = ref.watch(patchClashConfigProvider);
    final network = ref.watch(networkSettingProvider);
    final vpn = ref.watch(vpnSettingProvider);
    final profiles = ref.watch(profilesProvider);
    final running = ref.watch(isStartProvider);
    final summary = summarizeDiagnostics(
      panelUrlSet: xboard.baseUrl.isNotEmpty,
      authed: xboard.authed,
      hasSubscriptionProfile: profiles.any(
        (profile) => profile.type == ProfileType.url,
      ),
      running: running,
      currentDelayMs: delay,
      dnsEnabled:
          config.dns.enable ||
          !config.dnsOverrideKeys.contains(DnsOverrideKey.enable),
      systemProxyEnabled: system.isAndroid
          ? vpn.enable
          : system.isIOS
          ? running
          : network.systemProxy,
      tunEnabled:
          config.tun.enable ||
          (system.isAndroid && vpn.enable) ||
          (system.isIOS && running),
      mixedPort: config.mixedPort,
      socksPort: config.socksPort == 0 ? config.mixedPort : config.socksPort,
    );
    return Scaffold(
      title: appLocalizations.diagnostics,
      iconActions: [
        IconButtonData(
          glyph: AppGlyphs.refresh,
          tooltip: appLocalizations.xboardRefresh,
          isLoading: _refreshing || xboard.busy,
          onPressed: () {
            unawaited(
              globalState.safeRun(
                _refresh,
                silence: false,
                title: appLocalizations.diagnostics,
              ),
            );
          },
        ),
      ],
      body: ListView(
        padding: context.listInsets.page().copyWith(
          top: context.sectionsTopPadding,
          bottom: 20 + context.bottomInset,
        ),
        children: [
          generateSection(
            title: appLocalizations.diagnostics,
            footer: _nextText(context, summary),
            items: [
              for (final item in summary.items)
                DecorationListItem(
                  leading: GlyphIcon(_glyphOf(item)),
                  title: Text(_titleOf(context, item.kind)),
                  subtitle: Text(
                    _valueOf(context, item, config, network, vpn, running),
                  ),
                  trailing: Text(_statusOf(context, item.status)),
                ),
            ],
          ),
        ],
      ),
    );
  }

  Glyph _glyphOf(DiagnosticItem item) => switch (item.status) {
    DiagnosticStatus.ready => AppGlyphs.checkCircle,
    DiagnosticStatus.attention => AppGlyphs.warning,
    DiagnosticStatus.unknown => AppGlyphs.info,
  };

  String _titleOf(BuildContext context, DiagnosticKind kind) {
    final l10n = context.appLocalizations;
    return switch (kind) {
      DiagnosticKind.panel => l10n.diagnosticPanel,
      DiagnosticKind.subscription => l10n.diagnosticSubscription,
      DiagnosticKind.nodeDelay => l10n.diagnosticNodeDelay,
      DiagnosticKind.dns => l10n.diagnosticDns,
      DiagnosticKind.takeover => l10n.diagnosticTakeover,
      DiagnosticKind.localPorts => l10n.diagnosticLocalPorts,
    };
  }

  String _statusOf(BuildContext context, DiagnosticStatus status) {
    final l10n = context.appLocalizations;
    return switch (status) {
      DiagnosticStatus.ready => l10n.diagnosticReady,
      DiagnosticStatus.attention => l10n.diagnosticAttention,
      DiagnosticStatus.unknown => l10n.diagnosticUnknown,
    };
  }

  String _valueOf(
    BuildContext context,
    DiagnosticItem item,
    PatchClashConfig config,
    NetworkProps network,
    VpnProps vpn,
    bool running,
  ) {
    final l10n = context.appLocalizations;
    return switch (item.valueKey) {
      'panelReady' => l10n.diagnosticPanelReady,
      'panelLogin' => l10n.diagnosticPanelLogin,
      'panelMissingUrl' => l10n.diagnosticPanelMissingUrl,
      'subscriptionReady' => l10n.diagnosticSubscriptionReady,
      'subscriptionMissing' => l10n.diagnosticSubscriptionMissing,
      'delayValue' => l10n.diagnosticDelayValue('${item.delayMs ?? 0}'),
      'delayTimeout' => l10n.diagnosticDelayTimeout,
      'delayUnknown' => l10n.diagnosticDelayUnknown,
      'dnsOn' => l10n.diagnosticDnsOn,
      'dnsOff' => l10n.diagnosticDnsOff,
      'takeoverValue' => l10n.diagnosticTakeoverValue(
        (system.isAndroid
                ? vpn.enable
                : system.isIOS
                ? running
                : network.systemProxy)
            ? l10n.enabled
            : l10n.disabled,
        (config.tun.enable ||
                (system.isAndroid && vpn.enable) ||
                (system.isIOS && running))
            ? l10n.enabled
            : l10n.disabled,
      ),
      'portsValue' => l10n.diagnosticPortsValue(
        '${config.mixedPort}',
        '${config.socksPort == 0 ? config.mixedPort : config.socksPort}',
      ),
      _ => l10n.diagnosticUnknown,
    };
  }

  String _nextText(BuildContext context, DiagnosticSummary summary) {
    final l10n = context.appLocalizations;
    if (summary.allReady) return l10n.diagnosticNextAllGood;
    return switch (summary.firstNextKey) {
      'login' => l10n.diagnosticNextLogin,
      'import' => l10n.diagnosticNextImport,
      'start' => l10n.diagnosticNextStart,
      'delayTest' => l10n.diagnosticNextDelayTest,
      'takeover' => l10n.diagnosticNextTakeover,
      'dns' => l10n.diagnosticNextDns,
      _ => l10n.diagnosticsDesc,
    };
  }
}
