import 'package:general/src/components/word_filter/word_filter.dart';
import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/index.dart';

/// Loads the forbidden-word list (`GET /bad-words`, no token, every language)
/// into [WordFilter], only from a server that has the word filter installed and
/// open: a client package without it has no such route. A failed load leaves
/// the filter as it was: the server refuses a forbidden word anyway.
class WordFilterService {
  const WordFilterService._();

  /// The server's slug for this feature (its row in the app-check `features`).
  static const String feature = 'word_filter';

  static bool _loading = false;

  /// The server answered a list this run (an empty one too): it is not asked again.
  static bool _answered = false;

  static String get _endpoint => "${EndPoints.baseURL}/bad-words";

  static bool get _open => AppFeatures.isInstalledAndOpen(feature);

  /// Test seam: [fetch] replaces the network call.
  static Future<void> refresh({
    Future<List<String>> Function()? fetch,
  }) async {
    if (!_open) {
      _answered = false;
      WordFilter.clear();
      return;
    }
    if (_answered || _loading) return;
    _loading = true;
    try {
      final words = await (fetch ?? _fetch)();
      // The feature may have been closed while the list was on its way.
      if (!_open) return;
      WordFilter.load(words);
      _answered = true;
    } catch (e) {
      Methods.printLog('word filter: list not loaded: $e');
    } finally {
      _loading = false;
    }
  }

  @visibleForTesting
  static void reset() {
    _answered = false;
    _loading = false;
    WordFilter.clear();
  }

  static Future<List<String>> _fetch() async {
    final response = await GetIt.I<DioFactory>().get(_endpoint);
    final parsed = BaseResponse<List<String>>.fromJson(
      response.data,
      fromJsonT: (json) =>
          (json as List<dynamic>).map((e) => e.toString()).toList(),
    );
    return parsed.data ?? const [];
  }
}
