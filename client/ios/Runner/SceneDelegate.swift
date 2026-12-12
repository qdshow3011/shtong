import Flutter
import UIKit

/// DIAG 0411: 0410 red native overlay was visible but tapping through
/// still showed a white Flutter page, so the storyboard implicit
/// engine never rendered Dart even with FlutterImplicitEngineDelegate.
/// This build creates the engine programmatically: FlutterEngine run(),
/// plugin registration on the engine, FlutterViewController(engine:)
/// as the scene window root. No storyboard, no implicit engine.
/// Red overlay (with engine run result) = native layer,
/// green page = Dart rendering, white = engine still not rendering.
class SceneDelegate: UIResponder, UIWindowSceneDelegate {
    var window: UIWindow?
    private var engine: FlutterEngine?
    private var diagWindow: UIWindow?
    private var engineRunResult = false

    func scene(
        _ scene: UIScene,
        willConnectTo session: UISceneSession,
        options connectionOptions: UIScene.ConnectionOptions
    ) {
        guard let windowScene = scene as? UIWindowScene else { return }

        let flutterEngine = FlutterEngine(name: "main")
        engineRunResult = flutterEngine.run()
        GeneratedPluginRegistrant.register(with: flutterEngine)
        engine = flutterEngine

        let flutterViewController = FlutterViewController(
            engine: flutterEngine,
            nibName: nil,
            bundle: nil
        )

        let sceneWindow = UIWindow(windowScene: windowScene)
        sceneWindow.rootViewController = flutterViewController
        sceneWindow.makeKeyAndVisible()
        window = sceneWindow

        DispatchQueue.main.async { [weak self] in
            self?.installDiagWindow(scene: scene)
        }
    }

    func sceneDidBecomeActive(_ scene: UIScene) {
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
        label.text = "DIAG NATIVE 0411\nengine.run = \(engineRunResult)"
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
