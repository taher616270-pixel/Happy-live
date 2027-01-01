import 'package:general/src/core/index.dart';
import 'package:general/src/features/vip/presentation/center/vip_center_models.dart';

/// What the VIP centre asks the server beyond the levels and the bag (those are the VipCenterBloc's): the settings list with a button for every
/// privilege, the gift history and the look-up of the person a gift goes to.
abstract class VipCenterApi {
  ResultFuture<VipSettingsData> settings();

  /// Turns one privilege on or off; answers the row as the server now has it.
  ResultFuture<VipSettingRow> switchPrivilege(int type, bool on);

  ResultFuture<List<VipGiftEntry>> gifts();

  /// The person with this number (the one people see and search by); a number nobody has, or one's own, is a failure.
  ResultFuture<VipRecipient> recipient(String number);
}

class DioVipCenterApi implements VipCenterApi {
  DioVipCenterApi(this._dio);

  final DioFactory _dio;

  static String get _base => '${EndPoints.baseURL}/vips';

  Map<String, dynamic> _data(Response<dynamic>? response) {
    final body = response?.data;
    final data = body is Map ? body['data'] : null;
    return data is Map<String, dynamic> ? data : <String, dynamic>{};
  }

  @override
  ResultFuture<VipSettingsData> settings() => execute(() async => VipSettingsData.fromJson(_data(await _dio.get('$_base/settings', forceRefresh: true))));

  @override
  ResultFuture<VipSettingRow> switchPrivilege(int type, bool on) =>
      execute(() async => VipSettingRow.fromJson(_data(await _dio.post('$_base/settings/switch', data: {'type': type, 'on': on}))));

  @override
  ResultFuture<List<VipGiftEntry>> gifts() => execute(() async {
        final response = await _dio.get('$_base/gifts', forceRefresh: true);
        final body = response.data;
        final list = body is Map ? body['data'] : null;
        return list is List ? [for (final g in list) if (g is Map<String, dynamic>) VipGiftEntry.fromJson(g)] : <VipGiftEntry>[];
      });

  @override
  ResultFuture<VipRecipient> recipient(String number) =>
      execute(() async => VipRecipient.fromJson(_data(await _dio.get('$_base/recipient', queryParameters: {'number': number}, forceRefresh: true))));
}
