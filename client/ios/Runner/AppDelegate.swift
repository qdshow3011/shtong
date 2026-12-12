import Flutter
import UIKit

@main
@objc class AppDelegate: FlutterAppDelegate {
    override func application(
        _ application: UIApplication,
        didFinishLaunchingWithOptions launchOptions: [UIApplication.LaunchOptionsKey: Any]?
    ) -> Bool {
        // UIScene lifecycle: the Flutter engine, plugin registration and
        // CoreChannel are created in SceneDelegate. Registering plugins
        // here against an implicit engine that never connects was the
        // black-screen root cause; do not re-add it.
        return super.application(application, didFinishLaunchingWithOptions: launchOptions)
    }
}
