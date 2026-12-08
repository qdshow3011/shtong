import NetworkExtension

/// Packet tunnel provider for shtong (四海通).
///
/// UNVERIFIED: this scaffold has never been built (no Mac/Xcode on the build
/// VM), and the mihomo core is NOT integrated on iOS yet. `startTunnel`
/// currently fails closed so the extension can never claim to run traffic
/// it cannot handle. The remaining work is to build the core for iOS
/// (gomobile XCFramework, or an embedded mihomo build) and drive it from
/// here, reading the active profile from the shared app group
/// (`group.io.shtong.app`). See `ios/README.md`.
final class PacketTunnelProvider: NEPacketTunnelProvider {
    override func startTunnel(
        options: [String: NSObject]?,
        completionHandler: @escaping (Error?) -> Void
    ) {
        completionHandler(
            NSError(
                domain: "io.shtong.app.PacketTunnel",
                code: -1,
                userInfo: [
                    NSLocalizedDescriptionKey:
                        "shtong iOS core is not integrated yet",
                ]
            )
        )
    }

    override func stopTunnel(
        with reason: NEProviderStopReason,
        completionHandler: @escaping () -> Void
    ) {
        completionHandler()
    }
}
