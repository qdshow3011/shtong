import 'dart:async';

import 'package:shtong/common/common.dart';
import 'package:shtong/state.dart';
import 'package:shtong/ui/icons/icons.dart';
import 'package:shtong/ui/ui.dart';
import 'package:shtong/widgets/widgets.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'state.dart';

class XboardDevicesView extends ConsumerStatefulWidget {
  const XboardDevicesView({super.key});

  @override
  ConsumerState<XboardDevicesView> createState() => _XboardDevicesViewState();
}

class _XboardDevicesViewState extends ConsumerState<XboardDevicesView> {
  @override
  void initState() {
    super.initState();
    unawaited(ref.read(xboardProvider.notifier).refreshDevices());
  }

  @override
  Widget build(BuildContext context) {
    final state = ref.watch(xboardProvider);
    final l10n = context.appLocalizations;
    final limit = state.bootstrap?.deviceLimit ?? state.subscribe?.deviceLimit;
    return Scaffold(
      title: l10n.devices,
      iconActions: [
        IconButtonData(
          glyph: AppGlyphs.refresh,
          tooltip: l10n.xboardRefresh,
          isLoading: state.busy,
          onPressed: () =>
              unawaited(ref.read(xboardProvider.notifier).refreshDevices()),
        ),
      ],
      body: ListView(
        padding: context.listInsets.page().copyWith(
          top: context.sectionsTopPadding,
          bottom: 20 + context.bottomInset,
        ),
        children: [
          generateSection(
            title: limit == null
                ? l10n.devices
                : '${l10n.xboardDeviceLimit}: $limit',
            items: [
              if (state.devicesUnavailable)
                DecorationListItem(title: Text(l10n.devicesUnavailable)),
              if (!state.devicesUnavailable && state.devices.isEmpty)
                DecorationListItem(title: Text(l10n.devicesEmpty)),
              for (final device in state.devices)
                DecorationListItem(
                  leading: const GlyphIcon(AppGlyphs.devices),
                  title: Text(device.name.isEmpty ? device.id : device.name),
                  subtitle: Text(
                    [
                      if (device.platform.isNotEmpty) device.platform,
                      if (device.current) l10n.currentDevice,
                      if (device.lastSeenAt > 0)
                        DateTime.fromMillisecondsSinceEpoch(
                          device.lastSeenAt * 1000,
                        ).show,
                    ].join(' · '),
                  ),
                  trailing: device.id.isEmpty || device.current
                      ? null
                      : Text(l10n.deviceRemove),
                  onPressed: device.id.isEmpty || device.current
                      ? null
                      : () {
                          unawaited(
                            globalState.safeRun(
                              () => ref
                                  .read(xboardProvider.notifier)
                                  .removeDevice(device.id),
                              silence: false,
                              title: l10n.deviceRemove,
                            ),
                          );
                        },
                ),
            ],
          ),
        ],
      ),
    );
  }
}
