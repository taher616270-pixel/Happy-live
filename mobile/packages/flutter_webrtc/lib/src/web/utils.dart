class WebRTC {
  /// Web has no native engine to build; mirrors the native flag so callers
  /// (utd_media_client) can read it on every platform. Set by [initialize].
  static bool initialized = false;
  static bool get platformIsDesktop => false;

  static bool get platformIsWindows => false;

  static bool get platformIsMacOS => false;

  static bool get platformIsLinux => false;

  static bool get platformIsMobile => false;

  static bool get platformIsIOS => false;

  static bool get platformIsAndroid => false;

  static bool get platformIsWeb => true;

  static Future<T?> invokeMethod<T, P>(String methodName,
          [dynamic param]) async =>
      throw UnimplementedError();

  static Future<void> initialize({Map<String, dynamic>? options}) async {
    // No native engine on web: the browser's WebRTC stack is always ready.
    initialized = true;
  }
}
