// The four calls of the games, against the shapes the server answers: the path, the parameters, the keys the app
// reads, and that a failed call comes back as an error value, never a hang.

import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/network/dio_factory.dart';
import 'package:general/src/features/games/data/data_source/base_games_remote_data_source.dart';
import 'package:general/src/features/games/data/repository_imp/repository_imp.dart';

class _Dio implements DioFactory {
  _Dio(this.body, {this.fail = false});
  final Map<String, dynamic> body;
  final bool fail;
  final List<String> calls = [];
  Map<String, dynamic>? query;
  Object? sent;

  Response<dynamic> _answer(String path) {
    calls.add(path);
    if (fail) {
      throw DioException(requestOptions: RequestOptions(path: path), type: DioExceptionType.connectionError);
    }
    return Response(data: body, requestOptions: RequestOptions(path: path), statusCode: 200);
  }

  @override
  Future<Response<dynamic>> get(String path, {Map<String, dynamic>? queryParameters, Options? options, Map<String, dynamic>? headers, bool forceRefresh = false, Duration? cacheDuration, CancelToken? cancelToken, ProgressCallback? onSendProgress}) async {
    query = queryParameters;
    return _answer(path);
  }

  @override
  Future<Response<dynamic>> post(String path, {data, Map<String, dynamic>? queryParameters, Options? options, Map<String, dynamic>? headers, CancelToken? cancelToken, ProgressCallback? onSendProgress, ProgressCallback? onReceiveProgress}) async {
    sent = data;
    return _answer(path);
  }

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

const _game = {'id': 3, 'custom_id': '101', 'name': 'Ludo', 'image': 'a.png', 'url': 'https://g.invalid', 'high_safety': 0, 'high': null, 'screen_mode': 0, 'is_hot': 0, 'type': 0};

void main() {
  test('the catalogue is one read, and the answer is read as the full games with their screen mode', () async {
    final out = _Dio({'success': true, 'message': '', 'data': {'full': [{..._game, 'screen_mode': 2}]}});
    final fetched = await GamesRemoteDataSoursImp(out).fetchGames();
    expect(out.calls.single, endsWith('/all-games1/v2/catalogue'));
    expect(fetched.data!.fullGames!.single.id, 3);
    expect(fetched.data!.fullGames!.single.screenMode, 2);
  });

  test('the players list sends the page and reads data as a list of users with the picture', () async {
    final dio = _Dio({
      'success': true,
      'message': 'Done',
      'data': [{'id': 5, 'profile': {'image': 'p.png'}}],
      'paginates': {'meta': {'current_page': 1, 'last_page': 2}},
    });
    final r = await GamesRemoteDataSoursImp(dio).fetchGamers('2');
    expect(dio.calls.single, endsWith('/users/play'));
    expect(dio.query, {'page': '2'});
    expect(r.data!.single.id, 5);
    expect(r.paginates!.currentPage, 1);
    expect(r.paginates!.lastPage, 2);
  });

  test('stop-play returns the message, and opening a game posts game_id and reads success', () async {
    final stop = _Dio({'success': true, 'message': 'Done', 'data': []});
    expect(await GamesRemoteDataSoursImp(stop).stopGamers(), 'Done');
    expect(stop.calls.single, endsWith('/users/stop-play'));

    final open = _Dio({'success': true, 'message': 'updated', 'data': 200});
    expect(await GamesRemoteDataSoursImp(open).openGame(3), 'true');
    expect(open.calls.single, endsWith('/all-games1/update-game'));
    expect(open.sent, {'game_id': 3});
  });

  test('a failed call comes back from the repository as an error value, so the bloc leaves the loading state', () async {
    final repo = GamesRepositoryImp(GamesRemoteDataSoursImp(_Dio({}, fail: true)));
    for (final result in [await repo.fetchGames(), await repo.fetchGamers(''), await repo.stopGamers(), await repo.openGame(3)]) {
      expect(result.isLeft(), isTrue);
    }
  });
}
