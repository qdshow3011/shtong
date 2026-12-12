import Flutter
import UIKit

@main
@objc class AppDelegate: FlutterAppDelegate {
    private var coreChannel: CoreChannel?

    override func application(
        _ application: UIApplication,
        didFinishLaunchingWithOptions launchOptions: [UIApplication.LaunchOptionsKey: Any]?
    ) -> Bool {
        // DIAG 0408: still skipping GeneratedPluginRegistrant and
        // CoreChannel to isolate the UIScene migration. Window/scene
        // setup lives in SceneDelegate (FlutterSceneDelegate).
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
