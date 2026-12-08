import 'package:flutter/services.dart';

/// iOS core stub — NOT an implementation.
///
/// The mihomo core does not run on iOS yet: there is no iOS `CoreController`,
/// no gomobile XCFramework, and the `PacketTunnel` Network Extension in
/// `ios/PacketTunnel/` fails closed. This file exists only to mark where the
/// iOS core integration plugs in. The remaining work is:
/// 1. build the mihomo core for iOS (gomobile XCFramework or an embedded
///    mihomo build) and drive it from `PacketTunnelProvider`;
/// 2. share the active profile with the extension through the app group
///    `group.io.shtong.app`;
/// 3. implement the iOS branch of the core controller behind this channel
///    and wire it into `lib/core/controller.dart`.
///
/// See `ios/README.md`. Do not call [IOSTunnelCore.start] expecting traffic
/// to flow — it always throws [UnimplementedError].
abstract final class IOSTunnelCore {
  static const channel = MethodChannel('io.shtong.app/core');

  static Future<void> start() async {
    throw UnimplementedError(
      'shtong iOS core is not integrated yet (see ios/README.md)',
    );
  }
}
