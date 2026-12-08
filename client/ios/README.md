# iOS scaffold — UNVERIFIED

This `ios/` directory is a **best-effort scaffold**: it has never been built.
There was no Mac/Xcode on the machine that produced it, so nothing here has
been compiled, `pod install` has never run, and the mihomo core does **not**
run on iOS yet. Do not treat this as a working iOS build.

## What is here

- `Runner.xcodeproj` — Flutter iOS app target `Runner` (product `Shtong`,
  bundle id `io.shtong.app`, display name 四海通, iOS 13.0+, Swift 5) with
  the standard Flutter `Run Script` / `Thin Binary` phases, plus a Network
  Extension target `PacketTunnel` (bundle id `io.shtong.app.PacketTunnel`).
- `Runner/AppDelegate.swift` — standard Flutter app delegate.
- `Runner/Info.plist` — display name 四海通, URL schemes
  `clash` / `clashmeta` / `flclash` / `shtong` (same set as Android/macOS).
- `Runner/Runner.entitlements` — VPN API (`allow-vpn`) and the shared app
  group `group.io.shtong.app`.
- `PacketTunnel/` — `PacketTunnelProvider.swift` (an `NEPacketTunnelProvider`
  stub that fails closed: `startTunnel` reports "shtong iOS core is not
  integrated yet"), its `Info.plist` (packet-tunnel extension point) and
  `PacketTunnel.entitlements` (packet-tunnel-provider + app group).
- `Flutter/Debug.xcconfig`, `Flutter/Release.xcconfig`,
  `Flutter/AppFrameworkInfo.plist` — standard Flutter files. `Generated.xcconfig`
  and `ephemeral/` are created by `flutter pub get` / `flutter build` and are
  git-ignored.
- `Podfile` — standard Flutter Podfile (iOS 13.0).
- `Runner/Assets.xcassets/AppIcon.appiconset/Contents.json` — intentionally
  empty: the app icon PNGs have not been generated for iOS. Generate them
  from `assets_source/images/icon/glyph.svg` (or the 1024px
  `assets/images/icon.png`) with `flutter_launcher_icons` or Xcode, on a Mac.

## What is NOT done (main remaining work)

1. **Core integration.** The Dart side has no iOS core yet. The mihomo
   core must be built for iOS
   (gomobile XCFramework, or an embedded mihomo build) and driven from
   `PacketTunnelProvider`, reading the active profile from the shared app
   group. The desktop/mobile `CoreController` in `lib/core/` has no iOS
   implementation yet.
2. **Signing.** `DEVELOPMENT_TEAM` is empty in the project; set your Apple
   Developer team, create the App IDs `io.shtong.app` and
   `io.shtong.app.PacketTunnel` with the Network Extension + VPN + App Groups
   capabilities, and provision them. A paid Apple Developer account is
   required (Network Extension is not available with free provisioning).
3. **First build on a Mac.** `flutter pub get`, then
   `cd ios && pod install`, then open `Runner.xcworkspace` (not the
   `.xcodeproj`) in Xcode and build. Expect the project file, entitlements,
   and the extension wiring to need fixes — it has never been opened in Xcode.
4. **CI.** The GitHub workflow does not build iOS yet; add an
   `macos-latest` job once a manual build succeeds.

## Dart side

There is no iOS core integration on the Dart side yet: no iOS
`CoreController`, no gomobile XCFramework, and the `PacketTunnel` Network
Extension in `ios/PacketTunnel/` fails closed. The iOS core must be built
and driven from `PacketTunnelProvider` through the app group
`group.io.shtong.app`, behind the `io.shtong.app/core` platform channel.
It is not wired into `lib/core/controller.dart` and must not be treated as
an implementation.
