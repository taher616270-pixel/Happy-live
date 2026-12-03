import 'package:general/src/core/index.dart';
import 'package:general/src/features/wallet/diamonds/user_diamond_models.dart';
import 'package:general/src/features/wallet/wallet_end_points.dart';

/// Why a conversion did not happen: the server's own (translated) message, and whether it is the price that moved.
class UserDiamondRefusal implements Exception {
  const UserDiamondRefusal(this.message, {this.priceChanged = false, this.newRate});

  final String message;
  final bool priceChanged;
  final int? newRate;
}

/// The user diamond endpoints: the balance and the price, the ledger, and the conversion (one idempotency key per attempt).
class UserDiamondApi {
  UserDiamondApi(this._dio);

  final DioFactory _dio;

  Future<UserDiamondSummary> summary() async {
    final response = await _dio.get(WalletEndPoints.userDiamonds);
    return UserDiamondSummary.fromJson(Map<String, dynamic>.from(response.data['data'] as Map));
  }

  /// One page (1-based) of the ledger, newest first, and whether another page follows.
  Future<({List<UserDiamondLine> lines, bool hasMore})> log(int page) async {
    final response = await _dio.get(WalletEndPoints.userDiamondsLog(page));
    final data = response.data;
    final rows = (data['data'] as List<dynamic>? ?? const []).whereType<Map>().map((m) => UserDiamondLine.fromJson(Map<String, dynamic>.from(m))).toList();
    final paginates = data['paginates'];
    final meta = paginates is Map ? paginates['meta'] : null;
    final last = meta is Map ? AppNum.toInt64OrNull(meta['last_page']) : null;
    return (lines: rows, hasMore: last != null ? page < last : rows.length >= 15);
  }

  /// [expectedCoins] is what the screen promised the user: a server whose price moved answers the new price instead of converting.
  Future<UserDiamondConversion> convert({required int amount, required int expectedCoins, required String key}) async {
    final response = await _dio.post(
      WalletEndPoints.userDiamondsConvert,
      data: {'amount': amount, 'expected_coins': expectedCoins},
      options: Options(headers: {'Idempotency-Key': key}, validateStatus: (status) => status != null && status < 500),
    );
    final body = response.data;
    if (response.statusCode == 200 && body is Map && body['data'] is Map) {
      return UserDiamondConversion.fromJson(Map<String, dynamic>.from(body['data'] as Map));
    }
    final message = body is Map ? '${body['message'] ?? ''}' : '';
    if (response.statusCode == 409 && body is Map) {
      final data = body['data'];
      throw UserDiamondRefusal(message, priceChanged: true, newRate: data is Map ? AppNum.toInt64OrNull(data['diamonds_per_coin']) : null);
    }
    throw UserDiamondRefusal(message);
  }
}
