/// Extra headers a module wants on every API request. The HTTP client asks for
/// them when it builds its headers and again when they are refreshed; the base
/// knows none of them. A module re-registering under the same [owner] replaces
/// its earlier provider.
abstract final class RequestHeaders {
  static final Map<String, Map<String, dynamic> Function()> _providers = {};

  static void provide(String owner, Map<String, dynamic> Function() headers) =>
      _providers[owner] = headers;

  static void clear() => _providers.clear();

  static Map<String, dynamic> collect() => {
        for (final provider in _providers.values) ...provider(),
      };
}
