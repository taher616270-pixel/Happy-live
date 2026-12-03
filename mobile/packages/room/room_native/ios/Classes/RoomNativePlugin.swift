import Flutter
import UIKit

/// Native half of the room on iOS: `room_service_channel` keeps the credentials the
/// app-kill cleanup needs, and `applicationWillTerminate` posts quit_room with them.
/// Registered by Flutter's plugin registrant, so an app without the room feature
/// carries none of it.
public class RoomNativePlugin: NSObject, FlutterPlugin {
  private static let keys = ["room_id", "room_token", "room_language_code", "room_type", "api_base_url"]

  public static func register(with registrar: FlutterPluginRegistrar) {
    let channel = FlutterMethodChannel(
      name: "room_service_channel",
      binaryMessenger: registrar.messenger()
    )
    let instance = RoomNativePlugin()
    registrar.addMethodCallDelegate(instance, channel: channel)
    registrar.addApplicationDelegate(instance)
  }

  public func handle(_ call: FlutterMethodCall, result: @escaping FlutterResult) {
    switch call.method {
    case "startRoomService":
      if let args = call.arguments as? [String: Any],
         let roomId = args["room_id"] as? String,
         let token = args["token"] as? String {
        let defaults = UserDefaults.standard
        defaults.set(roomId, forKey: "room_id")
        defaults.set(token, forKey: "room_token")
        defaults.set(args["language_code"] as? String ?? "en", forKey: "room_language_code")
        defaults.set(args["room_type"] as? String ?? "audio", forKey: "room_type")
        defaults.set(args["api_base_url"] as? String ?? "", forKey: "api_base_url")
        result("Service Started")
      } else {
        result(FlutterError(code: "INVALID_ARGS", message: "Missing args", details: nil))
      }

    case "stopRoomService":
      clearStored()
      result("Stopped")

    default:
      result(FlutterMethodNotImplemented)
    }
  }

  // App termination cleanup.
  public func applicationWillTerminate(_ application: UIApplication) {
    let defaults = UserDefaults.standard
    guard let roomId = defaults.string(forKey: "room_id"),
          let token = defaults.string(forKey: "room_token") else {
      return
    }
    let lang = defaults.string(forKey: "room_language_code") ?? "en"
    // No hardcoded host: the URL is built from the runtime base persisted by
    // Dart. Without it there is nothing to call (white-label).
    guard let apiBaseUrl = defaults.string(forKey: "api_base_url"),
          !apiBaseUrl.isEmpty else {
      return
    }

    // Synchronous: we have about 5 seconds.
    sendExitRoomRequest(apiBaseUrl: apiBaseUrl, roomId: roomId, token: token, languageCode: lang)
    clearStored()
  }

  private func clearStored() {
    let defaults = UserDefaults.standard
    for key in RoomNativePlugin.keys {
      defaults.removeObject(forKey: key)
    }
  }

  private func sendExitRoomRequest(apiBaseUrl: String, roomId: String, token: String, languageCode: String) {
    let base = apiBaseUrl.hasSuffix("/") ? String(apiBaseUrl.dropLast()) : apiBaseUrl
    guard let url = URL(string: "\(base)/rooms/quit_room") else { return }

    var request = URLRequest(url: url)
    request.httpMethod = "POST"
    request.timeoutInterval = 5
    request.setValue("application/json", forHTTPHeaderField: "Accept")
    request.setValue("application/json; charset=utf-8", forHTTPHeaderField: "Content-Type")
    request.setValue("Bearer \(token)", forHTTPHeaderField: "Authorization")
    request.setValue(languageCode, forHTTPHeaderField: "X-localization")
    request.httpBody = "{\"room_id\":\"\(roomId)\"}".data(using: .utf8)

    let semaphore = DispatchSemaphore(value: 0)
    let task = URLSession.shared.dataTask(with: request) { _, _, _ in
      semaphore.signal()
    }
    task.resume()
    _ = semaphore.wait(timeout: .now() + 4)
  }
}
