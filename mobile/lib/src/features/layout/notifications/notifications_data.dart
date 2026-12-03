import 'package:general/src/core/index.dart';
import 'package:general/src/core/network/time_zone_header.dart';
import 'package:general/src/features/layout/notifications/system_chat_model.dart';
import 'package:general/src/features/layout/notifications/system_official_param.dart';

/// Where the notifications page and the official-messages page read the messages the app sends the person.
abstract final class NotificationsEndPoints {
  static String fetchAppMessages(int type, int page) =>
      "${EndPoints.baseURL}/community/notifications?type=$type&page=$page";

  /// The person opened notification [id] (a tap on the push or on its row): the server counts it and marks it read.
  static String open(int id) =>
      "${EndPoints.baseURL}/community/notifications/$id/open";

  static String get readAll =>
      "${EndPoints.baseURL}/community/notifications/read_all";
}

abstract class NotificationsRemoteDataSource {
  Future<BaseResponse<List<SystemAndOfficialMessagesModel>>> getSystemMessage(
      SystemOfficialParam params);

  Future<void> open(int id);

  Future<void> markAllRead();
}

class NotificationsRemoteDataSourceImp extends NotificationsRemoteDataSource {
  NotificationsRemoteDataSourceImp(this._dio);

  final DioFactory _dio;

  @override
  Future<BaseResponse<List<SystemAndOfficialMessagesModel>>> getSystemMessage(
      SystemOfficialParam params) async {
    final response = await _dio.get(
        NotificationsEndPoints.fetchAppMessages(params.type, params.page),
        headers: {'tz': timeZoneHeaderValue()});
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => (json as List<dynamic>)
          .map((element) => SystemAndOfficialMessagesModel.fromJson(element))
          .toList(),
    );
  }

  @override
  Future<void> open(int id) async {
    await _dio.post(NotificationsEndPoints.open(id), data: const {});
  }

  @override
  Future<void> markAllRead() async {
    await _dio.post(NotificationsEndPoints.readAll, data: const {});
  }
}

abstract class NotificationsRepository {
  ResultFuture<BaseResponse<List<SystemAndOfficialMessagesModel>>>
      getSystemMessage(SystemOfficialParam params);

  ResultFuture<void> open(int id);

  ResultFuture<void> markAllRead();
}

class NotificationsRepositoryImp extends NotificationsRepository {
  NotificationsRepositoryImp(this._source);

  final NotificationsRemoteDataSource _source;

  @override
  ResultFuture<BaseResponse<List<SystemAndOfficialMessagesModel>>>
      getSystemMessage(SystemOfficialParam params) async {
    return execute<BaseResponse<List<SystemAndOfficialMessagesModel>>>(
        () => _source.getSystemMessage(params));
  }

  @override
  ResultFuture<void> open(int id) => execute<void>(() => _source.open(id));

  @override
  ResultFuture<void> markAllRead() => execute<void>(() => _source.markAllRead());
}
