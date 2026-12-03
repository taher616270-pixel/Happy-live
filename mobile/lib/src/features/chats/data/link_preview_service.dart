import 'package:general/src/core/network/dio_factory.dart';
import 'package:general/src/features/chats/chats_end_points.dart';
import 'package:general/src/features/chats/common/link_preview.dart';

/// Asks the server for the card of a link (it opens the page itself; the app never does). A link with no data, a refusal and a
/// failed request all answer null, and no failure is ever shown: the link is simply sent as text. What was answered is kept for
/// the session, so typing the same link again, or sending it, asks nothing new.
class LinkPreviewService {
  LinkPreviewService(this._dio);

  static const int _kept = 40;

  final DioFactory _dio;
  final Map<String, LinkPreview?> _known = {};
  final Map<String, Future<LinkPreview?>> _asking = {};

  Future<LinkPreview?> preview(String url) {
    if (_known.containsKey(url)) return Future.value(_known[url]);
    return _asking[url] ??= _ask(url).whenComplete(() => _asking.remove(url));
  }

  Future<LinkPreview?> _ask(String url) async {
    try {
      final response = await _dio.get(ChatsEndPoints.linkPreview, queryParameters: {'url': url});
      final body = response.data;
      final card = LinkPreview.fromWire(body is Map ? body['preview'] : null);
      _remember(url, card);
      return card;
    } catch (_) {
      return null;
    }
  }

  void _remember(String url, LinkPreview? card) {
    if (_known.length >= _kept) _known.remove(_known.keys.first);
    _known[url] = card;
  }
}
