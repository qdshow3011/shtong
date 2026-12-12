import Flutter
import UIKit

/// DIAG 0408: adopt the UIScene lifecycle. Flutter 3.41+ defaults to the
/// scene lifecycle and auto-migrates only unmodified AppDelegates; this
/// project has a custom AppDelegate (CoreChannel) and was never migrated,
/// so no scene manifest existed and the window was never attached on
/// iOS 27.3 (black screen, status bar visible, process alive).
class SceneDelegate: FlutterSceneDelegate {
    private var diagOverlay: UIView?

    override func scene(
        _ scene: UIScene,
        willConnectTo session: UISceneSession,
        options connectionOptions: UIScene.ConnectionOptions
    ) {
        super.scene(scene, willConnectTo: session, options: connectionOptions)
        installDiagOverlay()
    }

    /// Native overlay above the Flutter view. Visible = scene/window/UIKit
    /// presentation works. Tap removes it to reveal the Flutter page.
    private func installDiagOverlay() {
        guard let window = window else { return }
        let overlay = UIView(frame: window.bounds)
        overlay.backgroundColor = .white
        overlay.autoresizingMask = [.flexibleWidth, .flexibleHeight]

        let label = UILabel()
        label.text = "DIAG NATIVE 0408"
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
}
