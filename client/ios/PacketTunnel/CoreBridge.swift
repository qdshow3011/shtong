import Foundation

#if canImport(Mobile)
import Mobile
#endif

/// The only place that names the gomobile-generated `Mobile` API.
///
/// The framework is built by CI from `core/mobile` and dropped into
/// `ios/Frameworks`; until it exists this file compiles without it and
/// every entry point reports the core as unavailable instead of
/// pretending to run. gomobile's Swift naming is assumed to be
/// `MobileInvokeMethod`/`MobileQuickSetup`/`MobileStartTunFd`/
/// `MobileStopTun`/`MobileSetEventListener` with
/// `MobileResultHandlerProtocol`; if the
/// generated names differ, this file is the only one to adjust.
enum CoreBridge {
    static let unavailableMessage =
        "shtong iOS core (Mobile framework) is not linked in this build"

    static var isAvailable: Bool {
        #if canImport(Mobile)
        return true
        #else
        return false
        #endif
    }

    #if canImport(Mobile)
    private static var eventHandler: ResultHandler?
    #endif

    static func setEventListener(_ handler: ((Data) -> Void)?) {
        #if canImport(Mobile)
        guard let handler = handler else {
            eventHandler = nil
            MobileSetEventListener(nil)
            return
        }
        let resultHandler = ResultHandler { data in
            if let data = data {
                handler(data)
            }
        }
        eventHandler = resultHandler
        MobileSetEventListener(resultHandler)
        #endif
    }

    /// The completion receives the Go answer: empty on success, otherwise
    /// the setup error message.
    static func quickSetup(
        initParams: String,
        setupParams: String,
        completion: @escaping (String) -> Void
    ) {
        #if canImport(Mobile)
        MobileQuickSetup(
            initParams,
            setupParams,
            ResultHandler { data in
                completion(
                    data.flatMap { String(data: $0, encoding: .utf8) } ?? ""
                )
            }
        )
        #else
        completion(unavailableMessage)
        #endif
    }

    static func invokeMethod(
        _ data: String,
        completion: @escaping (Data?) -> Void
    ) {
        #if canImport(Mobile)
        MobileInvokeMethod(data, ResultHandler(completion))
        #else
        completion(nil)
        #endif
    }

    static func startTun(
        fd: Int32,
        stack: String,
        address: String,
        dns: String,
        options: String
    ) -> Bool {
        #if canImport(Mobile)
        return MobileStartTunFd(fd, stack, address, dns, options)
        #else
        return false
        #endif
    }

    static func stopTun() {
        #if canImport(Mobile)
        MobileStopTun()
        #endif
    }
}

#if canImport(Mobile)
private final class ResultHandler: NSObject, MobileResultHandlerProtocol {
    private let callback: (Data?) -> Void

    init(_ callback: @escaping (Data?) -> Void) {
        self.callback = callback
    }

    func onResult(_ data: Data?) throws {
        callback(data)
    }
}

#endif
