import Flutter
import UIKit

@main
@objc class AppDelegate: FlutterAppDelegate {
    private var coreChannel: CoreChannel?

    override func application(
        _ application: UIApplication,
        didFinishLaunchingWithOptions launchOptions: [UIApplication.LaunchOptionsKey: Any]?
    ) -> Bool {
        // DIAG 0411: engine is created programmatically in SceneDelegate;
        // no implicit engine, no plugin registration here. CoreChannel
        // still skipped to isolate the engine-start variable.
        return super.application(application, didFinishLaunchingWithOptions: launchOptions)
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
