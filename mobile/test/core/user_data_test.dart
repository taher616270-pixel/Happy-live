import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/user_data/user_data_repository.dart';

class _Dio extends Fake implements DioFactory {
  final paths = <String>[];

  @override
  Future<Response<dynamic>> get(
    String path, {
    Map<String, dynamic>? queryParameters,
    Options? options,
    Map<String, dynamic>? headers,
    bool forceRefresh = false,
    Duration? cacheDuration,
    ProgressCallback? onSendProgress,
    CancelToken? cancelToken,
  }) async {
    paths.add(path);
    return Response<dynamic>(
      requestOptions: RequestOptions(path: path),
      data: {
        'success': true,
        'message': 'ok',
        'data': {'id': 7, 'name': 'Ada'},
      },
    );
  }
}

void main() {
  setUp(() => const MyDataModel().clearInstance());

  test('my data reads the my-data endpoint and parses the signed-in user', () async {
    final dio = _Dio();
    final result = await UserDataRepositoryImp(dioFactory: dio).getMyData();
    expect(dio.paths, [EndPoints.getMyDataUrl]);
    expect(result.fold((l) => null, (r) => r.data!.name), 'Ada');
  });

}
