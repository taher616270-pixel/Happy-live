import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/vip/data/vip_remotely_data_source/vip_remotely_data_source.dart';
import 'package:general/src/features/vip/vip_end_points.dart';
import 'package:general/src/features/vip/vip_parameters.dart';

/// The owner's rule: the shown number (public id, special id) is for searching only; a VIP sent to a person goes by users.id,
/// under the one name `to_user_id`.
void main() {
  test('sending a VIP posts to_user_id (the small id) and no other person key', () async {
    final dio = _Dio();
    dio.answer = {'success': true, 'message': 'ok', 'data': null};
    final remote = VipRemotelyDataSource(dioFactory: dio);

    await remote.sendVip(const BuyVipParameter(type: '0', toUserId: '5000', vipId: '9', idempotencyKey: 'k'));

    expect(dio.path, VipEndPoints.sendVip);
    expect(dio.data, {'to_user_id': '5000', 'vip_id': '9'});
    expect(dio.data.containsKey('user_id'), isFalse);
    expect(dio.data.containsKey('uid'), isFalse);
  });
}

class _Dio implements DioFactory {
  Map<String, dynamic> answer = {};
  String? path;
  dynamic data;

  @override
  Future<Response<dynamic>> post(
    String path, {
    dynamic data,
    Map<String, dynamic>? queryParameters,
    Options? options,
    Map<String, dynamic>? headers,
    ProgressCallback? onSendProgress,
  }) async {
    this.path = path;
    this.data = data;
    return Response<dynamic>(requestOptions: RequestOptions(path: path), data: answer);
  }

  @override
  dynamic noSuchMethod(Invocation invocation) => throw UnimplementedError('${invocation.memberName}');
}
