import Flutter
import UIKit

@main
@objc class AppDelegate: FlutterAppDelegate, FlutterImplicitEngineDelegate {
    private var coreChannel: CoreChannel?

    override func application(
        _ application: UIApplication,
        didFinishLaunchingWithOptions launchOptions: [UIApplication.LaunchOptionsKey: Any]?
    ) -> Bool {
        // DIAG 0410: UIScene lifecycle adopted in 0408 (black -> white),
        // native red overlay visible in 0409 but Flutter page stayed
        // white: the implicit engine was never initialized because
        // AppDelegate did not conform to FlutterImplicitEngineDelegate.
        // Plugin registration moves to didInitializeImplicitFlutterEngine
        // per Flutter's UIScene migration guide. CoreChannel still
        // skipped to isolate the engine-start variable.
        return super.application(application, didFinishLaunchingWithOptions: launchOptions)
    }

    func didInitializeImplicitFlutterEngine(_ engineBridge: FlutterImplicitEngineBridge) {
        GeneratedPluginRegistrant.register(with: engineBridge.pluginRegistry)
    }

    override func application(
        _ app: UIApplication,
        open url: URL,
        options: [UIApplication.OpenURLOptionsKey: Any] = [:]
    ) -> Bool {
        coreChannel?.handleLink(url)
        return true
    }
}
