import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/data/model/colors_model.dart';
import 'package:general/src/features/auth/domain/repository/base_auth_repository.dart';
import 'package:general/src/features/auth/domain/use_cases/fetch_colors_uc.dart';

import 'panel_colors_fixture.dart';

/// The two things the boot asks the panel for, as fakes the boot tests share (test/core/boot/): the language endpoints behind a
/// network that can be switched away, and the colours endpoint reached through the real `ColorsBloc`, the way main.dart reaches it.

/// The language endpoints of the panel, or a network that is away.
class BootDio implements DioFactory {
  bool online = true;
  final List<String> asked = [];

  @override
  Future<Response<dynamic>> get(
    String path, {
    Map<String, dynamic>? queryParameters,
    Options? options,
    Map<String, dynamic>? headers,
    Duration? cacheDuration,
    bool forceRefresh = false,
    CancelToken? cancelToken,
    ProgressCallback? onSendProgress,
  }) async {
    asked.add(path);
    final request = RequestOptions(path: path);
    if (!online) throw DioException.connectionError(requestOptions: request, reason: 'no network');
    if (path == EndPoints.i18nLanguages) {
      return Response<dynamic>(requestOptions: request, data: [
        {'code': 'ar', 'native_name': 'العربية', 'direction': 'rtl', 'bundle_version': 1, 'is_default': true},
      ]);
    }
    if (path == EndPoints.i18nBundle('ar')) {
      return Response<dynamic>(requestOptions: request, data: {
        'version': 1,
        'full': true,
        'strings': {'Other': 'آخر'},
      });
    }
    throw StateError('the boot asked for $path');
  }

  @override
  dynamic noSuchMethod(Invocation invocation) => throw UnimplementedError('${invocation.memberName}');
}

class _NoRepo implements BaseAuthenticationRepository {
  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

/// The panel's colours endpoint, reached through the real `ColorsBloc` the way main.dart reaches it. It answers HTTP 200 with the
/// body the test gives it, or a failure when the network is away.
class BootPanel extends FetchColorsUc {
  BootPanel(this.answer) : super(_NoRepo());

  /// The `palette` block of the reply. Null (and [body] null too): the network is away, the use case answers a failure as the
  /// repository does.
  Map<String, dynamic>? answer;

  /// When set, the whole body of the reply instead of `{palette: answer}`: a backend that has no `palette` at all.
  Map<String, dynamic>? body;

  int asked = 0;
  final Stopwatch _clock = Stopwatch()..start();

  /// When each ask came, from the creation of the panel.
  final List<Duration> askedAt = [];

  @override
  ResultFuture<BaseResponse<ColorsModel>> call({bool forceRefresh = false}) async {
    asked++;
    askedAt.add(_clock.elapsed);
    final Map<String, dynamic>? reply = body ?? (answer == null ? null : <String, dynamic>{'palette': answer});
    if (reply == null) return const Left(NoInternetConnection());
    return Right(BaseResponse(success: true, message: '', data: ColorsModel.fromJson(reply)));
  }
}

/// What the panel answers: every role in both looks, with its own `primary` so it can be told from the fixture.
Map<String, dynamic> serverAnswer({String primary = '#C81E5A', String version = 'srv-1'}) {
  final answer = panelColorsFixture();
  (answer['light'] as Map)['primary'] = primary;
  (answer['dark'] as Map)['primary'] = primary;
  answer['version'] = version;
  return answer;
}
