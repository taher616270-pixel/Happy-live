import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/account_deleted.dart';
import 'package:general/src/core/network/network_exceptions.dart';

Response<dynamic> _answer(int status, Map<String, dynamic> body) =>
    Response(requestOptions: RequestOptions(path: '/auth/login'), statusCode: status, data: body);

void main() {
  test('the 403 of a deleted account keeps its code and its date (from data, or from the top of the body)', () {
    final fromData = NetworkExceptions.handleResponse(_answer(403, {
      'success': false,
      'ok': false,
      'code': 'account_deleted',
      'message': 'deleted',
      'data': {'restore_until': '2030-01-15'},
    }));
    final notice = AccountDeletedNotice.from(fromData)!;
    expect(notice.restoreUntil!.year, 2030);
    expect(notice.restoreUntil!.month, 1);

    final fromTop = NetworkExceptions.handleResponse(_answer(403, {
      'success': false,
      'code': 'account_deleted',
      'message': 'deleted',
      'restore_until': '2031-02-03',
    }));
    expect(AccountDeletedNotice.from(fromTop)!.restoreUntil!.year, 2031);
  });

}
