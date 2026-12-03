import 'package:general/src/core/index.dart';
import 'package:general/src/features/moment/data/models/moment_model.dart';
import 'package:general/src/features/moment/data/moment_end_points.dart';

/// One page of the one feed: the moments and the cursor of the page after it (null at the end).
class MomentFeedPage {
  const MomentFeedPage({required this.items, required this.nextCursor, required this.hasMore});

  final List<MomentModel> items;
  final String? nextCursor;
  final bool hasMore;
}

/// One page of search results and how many moments match in all.
class MomentSearchPage {
  const MomentSearchPage({required this.items, required this.total, required this.lastPage});

  final List<MomentModel> items;
  final int total;
  final int lastPage;
}

/// The feed and the search of the moments. Any failure is thrown to the caller, who shows the failed state.
class MomentFeedSource {
  MomentFeedSource(this._dio);

  final DioFactory _dio;

  List<MomentModel> _moments(dynamic data) =>
      (data is List ? data : const []).whereType<Map<String, dynamic>>().map(MomentModel.fromJson).toList();

  Future<MomentFeedPage> feed(String cursor) async {
    final response = await _dio.get(MomentEndPoints.feed(cursor));
    final body = response.data as Map<String, dynamic>;
    final paginates = body['paginates'] is Map<String, dynamic> ? body['paginates'] as Map<String, dynamic> : const <String, dynamic>{};
    final next = paginates['next_cursor'];
    return MomentFeedPage(
      items: _moments(body['data']),
      nextCursor: next is String && next.isNotEmpty ? next : null,
      hasMore: paginates['has_more'] == true,
    );
  }

  Future<MomentSearchPage> search(String query, int page) async {
    final response = await _dio.get(MomentEndPoints.search(query, '$page'));
    final body = response.data as Map<String, dynamic>;
    final meta = body['paginates'] is Map<String, dynamic> ? (body['paginates'] as Map<String, dynamic>)['meta'] : null;
    final m = meta is Map<String, dynamic> ? meta : const <String, dynamic>{};
    return MomentSearchPage(
      items: _moments(body['data']),
      total: parseValue<int>(m['total'], 0),
      lastPage: parseValue<int>(m['last_page'], 1),
    );
  }

  /// A moment became visible to the viewer: the server counts it once for each user and never for its author.
  void recordView(int momentId) => _dio.post(MomentEndPoints.momentView('$momentId')).ignore();

  /// The viewer shared a moment: the server counts it once for each user and never for its author.
  void recordShare(int momentId) => _dio.post(MomentEndPoints.momentShare('$momentId')).ignore();
}
