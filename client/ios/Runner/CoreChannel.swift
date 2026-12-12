import Flutter
import Foundation
import NetworkExtension

/// Bridges the Dart core/service channels to the PacketTunnel extension.
///
/// `io.shtong.app/core` carries one `invokeMethod` call whose argument and
/// result are the JSON `CoreMethodCall`/`CoreMethodResponse` bytes, exactly
/// as on Android; the Runner forwards them to the extension with
/// `sendProviderMessage`. `io.shtong.app/service` carries tunnel lifecycle
/// (`start`, `stop`, `status`, `setCapture`, `appGroupPath`, `shutdown`)
/// from Dart and `event`/`stopped` reports back to Dart. The extension
/// cannot push, so events are polled once a second while it is connected.
final class CoreChannel: NSObject {
    private static let providerBundleIdentifier = "io.shtong.app.PacketTunnel"
    private static let appGroupIdentifier = "group.io.shtong.app"

    private let coreChannel: FlutterMethodChannel
    private let serviceChannel: FlutterMethodChannel
    private let linkChannel: FlutterMethodChannel
    private var pendingLinks: [String] = []
    private var linksTaken = false
    private var manager: NETunnelProviderManager?
    private var expectedStop = false
    private var wasRunning = false
    private var pollTimer: Timer?
    private var pollInFlight = false
    private var statusWaiters: [(Set<NEVPNStatus>, (Bool) -> Void)] = []

    init(messenger: FlutterBinaryMessenger) {
        coreChannel = FlutterMethodChannel(
            name: "io.shtong.app/core",
            binaryMessenger: messenger
        )
        serviceChannel = FlutterMethodChannel(
            name: "io.shtong.app/service",
            binaryMessenger: messenger
        )
        linkChannel = FlutterMethodChannel(
            name: "io.shtong.app/link",
            binaryMessenger: messenger
        )
        super.init()
        coreChannel.setMethodCallHandler { [weak self] call, result in
            guard let self = self else { return }
            switch call.method {
            case "invokeMethod":
                self.invokeMethod(call.arguments, result: result)
            default:
                result(FlutterMethodNotImplemented)
            }
        }
        serviceChannel.setMethodCallHandler { [weak self] call, result in
            guard let self = self else { return }
            switch call.method {
            case "start":
                self.start(result: result)
            case "stop", "shutdown":
                self.stop(result: result)
            case "status":
                self.status(result: result)
            case "setCapture":
                self.setCapture(call.arguments, result: result)
            case "appGroupPath":
                result(self.appGroupPath())
            default:
                result(FlutterMethodNotImplemented)
            }
        }
        linkChannel.setMethodCallHandler { [weak self] call, result in
            guard let self = self else { return }
            switch call.method {
            case "takeLinks":
                self.linksTaken = true
                let links = self.pendingLinks
                self.pendingLinks = []
                result(links)
            default:
                result(FlutterMethodNotImplemented)
            }
        }
    }

    /// A shtong:// (or clash://) URL the app was opened with. Held until
    /// Dart takes links, then pushed, mirroring the Android contract.
    func handleLink(_ url: URL) {
        if linksTaken {
            linkChannel.invokeMethod("link", arguments: url.absoluteString)
        } else {
            pendingLinks.append(url.absoluteString)
        }
    }

    private var statusName: String {
        switch manager?.connection.status {
        case .connected:
            return "connected"
        case .connecting:
            return "connecting"
        case .disconnecting:
            return "disconnecting"
        case .disconnected:
            return "disconnected"
        case .reasserting:
            return "reasserting"
        default:
            return "invalid"
        }
    }

    private func appGroupPath() -> String? {
        guard
            let container = FileManager.default.containerURL(
                forSecurityApplicationGroupIdentifier:
                    CoreChannel.appGroupIdentifier
            )
        else {
            return nil
        }
        let home = container.appendingPathComponent("home", isDirectory: true)
        try? FileManager.default.createDirectory(
            at: home,
            withIntermediateDirectories: true
        )
        return home.path
    }

    /// Wraps a NetworkExtension error with the stage that failed and
    /// the NEVPNError domain/code, so the Dart banner shows where the
    /// start died instead of a generic message.
    private func stageError(_ stage: String, _ error: Error) -> NSError {
        let nsError = error as NSError
        return NSError(
            domain: nsError.domain,
            code: nsError.code,
            userInfo: [
                NSLocalizedDescriptionKey:
                    "\(stage) failed: \(nsError.localizedDescription) "
                    + "[\(nsError.domain) \(nsError.code)]"
            ]
        )
    }

    /// The PacketTunnel provider writes its start failure here (app
    /// group) because startVPNTunnel itself only reports a status
    /// change; without it the real reason never reaches the UI.
    private func tunnelError() -> String? {
        guard
            let container = FileManager.default.containerURL(
                forSecurityApplicationGroupIdentifier:
                    CoreChannel.appGroupIdentifier
            )
        else {
            return nil
        }
        let file = container
            .appendingPathComponent("home", isDirectory: true)
            .appendingPathComponent("tunnel-error.txt")
        guard
            let text = try? String(contentsOf: file, encoding: .utf8),
            !text.isEmpty
        else {
            return nil
        }
        return text
    }

    private func status(result: @escaping FlutterResult) {
        if manager != nil {
            result(statusName)
            return
        }
        loadManager(createIfMissing: false) { [weak self] _, _ in
            result(self?.statusName ?? "invalid")
        }
    }

    private func loadManager(
        createIfMissing: Bool = true,
        completion: @escaping (NETunnelProviderManager?, Error?) -> Void
    ) {
        if let manager = manager {
            completion(manager, nil)
            return
        }
        NETunnelProviderManager.loadAllFromPreferences { [weak self] managers, error in
            DispatchQueue.main.async {
                guard let self = self else { return }
                if let error = error {
                    completion(
                        nil,
                        self.stageError("load VPN configurations", error)
                    )
                    return
                }
                let existing = (managers ?? []).first { candidate in
                    let proto = candidate.protocolConfiguration
                        as? NETunnelProviderProtocol
                    return proto?.providerBundleIdentifier
                        == CoreChannel.providerBundleIdentifier
                }
                if let existing = existing {
                    if existing.isEnabled {
                        self.adopt(existing)
                        completion(existing, nil)
                        return
                    }
                    existing.isEnabled = true
                    existing.saveToPreferences { saveError in
                        DispatchQueue.main.async {
                            if let saveError = saveError {
                                completion(
                                    nil,
                                    self.stageError(
                                        "save existing VPN configuration",
                                        saveError
                                    )
                                )
                                return
                            }
                            existing.loadFromPreferences { loadError in
                                DispatchQueue.main.async {
                                    if let loadError = loadError {
                                        completion(
                                            nil,
                                            self.stageError(
                                                "reload VPN configuration",
                                                loadError
                                            )
                                        )
                                        return
                                    }
                                    self.adopt(existing)
                                    completion(existing, nil)
                                }
                            }
                        }
                    }
                    return
                }
                guard createIfMissing else {
                    completion(nil, nil)
                    return
                }
                let manager = NETunnelProviderManager()
                let proto = NETunnelProviderProtocol()
                proto.providerBundleIdentifier =
                    CoreChannel.providerBundleIdentifier
                proto.serverAddress = "shtong"
                manager.protocolConfiguration = proto
                manager.localizedDescription = "BestHubs"
                manager.isEnabled = true
                manager.saveToPreferences { saveError in
                    DispatchQueue.main.async {
                        if let saveError = saveError {
                            completion(
                                nil,
                                self.stageError(
                                    "save VPN configuration",
                                    saveError
                                )
                            )
                            return
                        }
                        manager.loadFromPreferences { loadError in
                            DispatchQueue.main.async {
                                if let loadError = loadError {
                                    completion(
                                        nil,
                                        self.stageError(
                                            "reload VPN configuration",
                                            loadError
                                        )
                                    )
                                    return
                                }
                                self.adopt(manager)
                                completion(manager, nil)
                            }
                        }
                    }
                }
            }
        }
    }

    private func adopt(_ manager: NETunnelProviderManager) {
        self.manager = manager
        NotificationCenter.default.removeObserver(
            self,
            name: .NEVPNStatusDidChange,
            object: nil
        )
        NotificationCenter.default.addObserver(
            self,
            selector: #selector(statusDidChange),
            name: .NEVPNStatusDidChange,
            object: manager.connection
        )
        if manager.connection.status == .connected {
            wasRunning = true
            beginPolling()
        }
    }

    @objc private func statusDidChange() {
        guard let status = manager?.connection.status else { return }
        let waiters = statusWaiters
        statusWaiters = waiters.filter { !$0.0.contains(status) }
        for waiter in waiters where waiter.0.contains(status) {
            waiter.1(true)
        }
        switch status {
        case .connected:
            wasRunning = true
            beginPolling()
        case .connecting, .reasserting:
            wasRunning = true
        case .disconnected, .invalid:
            endPolling()
            if wasRunning && !expectedStop {
                serviceChannel.invokeMethod(
                    "stopped",
                    arguments: ["message": "iOS VPN tunnel stopped"]
                )
            }
            wasRunning = false
            expectedStop = false
        default:
            break
        }
    }

    private func waitForStatus(
        _ statuses: Set<NEVPNStatus>,
        timeout: TimeInterval,
        completion: @escaping (Bool) -> Void
    ) {
        if let status = manager?.connection.status, statuses.contains(status) {
            completion(true)
            return
        }
        var finished = false
        let finish: (Bool) -> Void = { reached in
            if finished { return }
            finished = true
            completion(reached)
        }
        statusWaiters.append((statuses, finish))
        DispatchQueue.main.asyncAfter(deadline: .now() + timeout) {
            finish(false)
        }
    }

    private func start(result: @escaping FlutterResult) {
        expectedStop = false
        loadManager { [weak self] manager, error in
            guard let self = self else { return }
            guard let manager = manager else {
                result(
                    FlutterError(
                        code: "core_unavailable",
                        message: error?.localizedDescription
                            ?? "VPN configuration could not be loaded",
                        details: nil
                    )
                )
                return
            }
            if manager.connection.status == .connected {
                self.wasRunning = true
                self.beginPolling()
                result(true)
                return
            }
            let begin: () -> Void = {
                do {
                    try manager.connection.startVPNTunnel(options: nil)
                } catch {
                    result(
                        FlutterError(
                            code: "core_unavailable",
                            message: error.localizedDescription,
                            details: nil
                        )
                    )
                    return
                }
                self.waitForStatus(
                    [.connected, .disconnected, .invalid],
                    timeout: 60
                ) { _ in
                    if self.manager?.connection.status == .connected {
                        result(true)
                    } else {
                        let providerError = self.tunnelError()
                        result(
                            FlutterError(
                                code: "core_unavailable",
                                message:
                                    "VPN tunnel did not connect (status "
                                    + "\(self.statusName))"
                                    + (providerError.map { ": \($0)" }
                                        ?? "; no provider error recorded"),
                                details: nil
                            )
                        )
                    }
                }
            }
            if manager.connection.status == .disconnecting {
                self.waitForStatus([.disconnected, .invalid], timeout: 10) { _ in
                    begin()
                }
            } else if manager.connection.status == .connecting
                || manager.connection.status == .reasserting
            {
                self.waitForStatus([.connected], timeout: 60) { reached in
                    result(reached)
                }
            } else {
                begin()
            }
        }
    }

    private func stop(result: @escaping FlutterResult) {
        expectedStop = true
        endPolling()
        guard let manager = manager else {
            result(true)
            return
        }
        manager.connection.stopVPNTunnel()
        waitForStatus([.disconnected, .invalid], timeout: 10) { _ in
            result(true)
        }
    }

    private var session: NETunnelProviderSession? {
        guard
            let session = manager?.connection as? NETunnelProviderSession,
            session.status == .connected
        else {
            return nil
        }
        return session
    }

    private func sendProviderMessage(
        _ message: [String: Any],
        result: @escaping FlutterResult,
        onResponse: @escaping (Data?) -> Void
    ) {
        guard let session = session else {
            result(
                FlutterError(
                    code: "core_unavailable",
                    message: "iOS VPN tunnel is not running",
                    details: nil
                )
            )
            return
        }
        guard
            let data = try? JSONSerialization.data(withJSONObject: message)
        else {
            result(
                FlutterError(
                    code: "transport_error",
                    message: "Provider message could not be encoded",
                    details: nil
                )
            )
            return
        }
        do {
            try session.sendProviderMessage(data) { response in
                DispatchQueue.main.async {
                    onResponse(response)
                }
            }
        } catch {
            result(
                FlutterError(
                    code: "core_unavailable",
                    message: error.localizedDescription,
                    details: nil
                )
            )
        }
    }

    private func invokeMethod(
        _ arguments: Any?,
        result: @escaping FlutterResult
    ) {
        guard let payload = arguments as? String else {
            result(
                FlutterError(
                    code: "transport_error",
                    message: "invokeMethod expects a JSON string",
                    details: nil
                )
            )
            return
        }
        sendProviderMessage(
            ["type": "invokeMethod", "payload": payload],
            result: result
        ) { response in
            guard let response = response else {
                result(
                    FlutterError(
                        code: "core_unavailable",
                        message: "PacketTunnel extension did not answer",
                        details: nil
                    )
                )
                return
            }
            result(FlutterStandardTypedData(bytes: response))
        }
    }

    private func setCapture(
        _ arguments: Any?,
        result: @escaping FlutterResult
    ) {
        let enabled = (arguments as? NSNumber)?.boolValue ?? false
        sendProviderMessage(
            ["type": "setCapture", "enabled": enabled],
            result: result
        ) { response in
            guard
                let response = response,
                let object = try? JSONSerialization.jsonObject(with: response)
                    as? [String: Any]
            else {
                result(
                    FlutterError(
                        code: "core_unavailable",
                        message: "PacketTunnel extension did not answer",
                        details: nil
                    )
                )
                return
            }
            if (object["ok"] as? NSNumber)?.boolValue == true {
                result(true)
            } else {
                result(
                    FlutterError(
                        code: "core_unavailable",
                        message: object["error"] as? String
                            ?? "Capture could not be changed",
                        details: nil
                    )
                )
            }
        }
    }

    private func beginPolling() {
        if pollTimer != nil {
            return
        }
        pollTimer = Timer.scheduledTimer(
            withTimeInterval: 1,
            repeats: true
        ) { [weak self] _ in
            self?.pollEvents()
        }
    }

    private func endPolling() {
        pollTimer?.invalidate()
        pollTimer = nil
    }

    private func pollEvents() {
        guard !pollInFlight, let session = session else {
            return
        }
        guard
            let data = try? JSONSerialization.data(
                withJSONObject: ["type": "pollEvents"]
            )
        else {
            return
        }
        pollInFlight = true
        do {
            try session.sendProviderMessage(data) { [weak self] response in
                DispatchQueue.main.async {
                    guard let self = self else { return }
                    self.pollInFlight = false
                    guard
                        let response = response,
                        let object = try? JSONSerialization.jsonObject(
                            with: response
                        ) as? [String: Any],
                        let events = object["events"] as? [String]
                    else {
                        return
                    }
                    for event in events {
                        self.serviceChannel.invokeMethod(
                            "event",
                            arguments: FlutterStandardTypedData(
                                bytes: Data(event.utf8)
                            )
                        )
                    }
                }
            }
        } catch {
            pollInFlight = false
        }
    }
}
