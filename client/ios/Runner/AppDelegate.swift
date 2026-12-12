import Flutter
import UIKit

@main
@objc class AppDelegate: FlutterAppDelegate {
    private var coreChannel: CoreChannel?
    private var diagOverlay: UIView?

    override func application(
        _ application: UIApplication,
        didFinishLaunchingWithOptions launchOptions: [UIApplication.LaunchOptionsKey: Any]?
    ) -> Bool {
        // DIAG 0407: skip GeneratedPluginRegistrant and CoreChannel entirely
        // to isolate whether native plugin registration hangs launch.
        let launched = super.application(application, didFinishLaunchingWithOptions: launchOptions)
        installDiagOverlay()
        return launched
    }

    /// DIAG 0407: native UIKit overlay above the Flutter view. If this white
    /// screen is visible, window/scene/UIKit presentation works and the
    /// black screen is inside the Flutter view/engine. Tapping the button
    /// removes the overlay to reveal the Flutter diagnostic page beneath.
    private func installDiagOverlay() {
        guard let window = window else { return }
        let overlay = UIView(frame: window.bounds)
        overlay.backgroundColor = .white
        overlay.autoresizingMask = [.flexibleWidth, .flexibleHeight]

        let label = UILabel()
        label.text = "DIAG NATIVE 0407"
        label.textColor = .black
        label.font = .boldSystemFont(ofSize: 32)
        label.textAlignment = .center
        label.translatesAutoresizingMaskIntoConstraints = false

        let button = UIButton(type: .system)
        button.setTitle("Tap for Flutter", for: .normal)
        button.titleLabel?.font = .systemFont(ofSize: 24)
        button.translatesAutoresizingMaskIntoConstraints = false
        button.addTarget(self, action: #selector(removeDiagOverlay), for: .touchUpInside)

        overlay.addSubview(label)
        overlay.addSubview(button)
        NSLayoutConstraint.activate([
            label.centerXAnchor.constraint(equalTo: overlay.centerXAnchor),
            label.centerYAnchor.constraint(equalTo: overlay.centerYAnchor, constant: -40),
            button.centerXAnchor.constraint(equalTo: overlay.centerXAnchor),
            button.topAnchor.constraint(equalTo: label.bottomAnchor, constant: 24),
        ])
        window.addSubview(overlay)
        window.bringSubviewToFront(overlay)
        diagOverlay = overlay
    }

    @objc private func removeDiagOverlay() {
        diagOverlay?.removeFromSuperview()
        diagOverlay = nil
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
