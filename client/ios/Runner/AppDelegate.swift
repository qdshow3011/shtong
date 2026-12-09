import Flutter
import UIKit

@main
@objc class AppDelegate: FlutterAppDelegate {
    private var coreChannel: CoreChannel?

    override func application(
        _ application: UIApplication,
        didFinishLaunchingWithOptions launchOptions: [UIApplication.LaunchOptionsKey: Any]?
    ) -> Bool {
        GeneratedPluginRegistrant.register(with: self)
        if let registrar = registrar(forPlugin: "CoreChannel") {
            coreChannel = CoreChannel(messenger: registrar.messenger())
        }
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
