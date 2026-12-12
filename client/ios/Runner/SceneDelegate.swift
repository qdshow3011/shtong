import Flutter
import UIKit

/// DIAG 0409: 0408 (scene lifecycle adopted) turned black screen into a
/// white screen with no visible text. The native overlay and the Flutter
/// page were both white, so they could not be told apart, and the overlay
/// sat in the scene window where the Flutter view may cover it.
/// 0409 puts the overlay in its own red UIWindow above everything and
/// makes the Flutter page green: red = native overlay, green = Flutter
/// rendering, white = neither.
class SceneDelegate: FlutterSceneDelegate {
    private var diagWindow: UIWindow?

    override func scene(
        _ scene: UIScene,
        willConnectTo session: UISceneSession,
        options connectionOptions: UIScene.ConnectionOptions
    ) {
        super.scene(scene, willConnectTo: session, options: connectionOptions)
        DispatchQueue.main.async { [weak self] in
            self?.installDiagWindow(scene: scene)
        }
    }

    override func sceneDidBecomeActive(_ scene: UIScene) {
        super.sceneDidBecomeActive(scene)
        if diagWindow == nil {
            installDiagWindow(scene: scene)
        }
    }

    private func installDiagWindow(scene: UIScene) {
        guard diagWindow == nil, let windowScene = scene as? UIWindowScene else { return }
        let overlayWindow = UIWindow(windowScene: windowScene)
        overlayWindow.windowLevel = .alert + 1
        overlayWindow.backgroundColor = .red

        let controller = UIViewController()
        controller.view.backgroundColor = .red

        let label = UILabel()
        label.text = "DIAG NATIVE 0409"
        label.textColor = .white
        label.font = .boldSystemFont(ofSize: 34)
        label.textAlignment = .center
        label.numberOfLines = 0
        label.translatesAutoresizingMaskIntoConstraints = false

        let button = UIButton(type: .system)
        button.setTitle("Tap for Flutter", for: .normal)
        button.setTitleColor(.white, for: .normal)
        button.titleLabel?.font = .boldSystemFont(ofSize: 26)
        button.translatesAutoresizingMaskIntoConstraints = false
        button.addTarget(self, action: #selector(removeDiagWindow), for: .touchUpInside)

        controller.view.addSubview(label)
        controller.view.addSubview(button)
        NSLayoutConstraint.activate([
            label.centerXAnchor.constraint(equalTo: controller.view.centerXAnchor),
            label.centerYAnchor.constraint(equalTo: controller.view.centerYAnchor, constant: -40),
            label.leadingAnchor.constraint(equalTo: controller.view.leadingAnchor, constant: 16),
            label.trailingAnchor.constraint(equalTo: controller.view.trailingAnchor, constant: -16),
            button.centerXAnchor.constraint(equalTo: controller.view.centerXAnchor),
            button.topAnchor.constraint(equalTo: label.bottomAnchor, constant: 24),
        ])

        overlayWindow.rootViewController = controller
        overlayWindow.isHidden = false
        diagWindow = overlayWindow
    }

    @objc private func removeDiagWindow() {
        diagWindow?.isHidden = true
        diagWindow = nil
        window?.makeKeyAndVisible()
    }
}
