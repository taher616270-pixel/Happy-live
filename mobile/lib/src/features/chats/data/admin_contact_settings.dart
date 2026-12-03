import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/foundation.dart';
import 'package:general/src/core/constants/constants_manager.dart';
import 'package:general/src/core/network/dio_factory.dart';
import 'package:general/src/features/chats/chats_end_points.dart';

@immutable
class AdminContact {
  const AdminContact({this.name = '', this.image = ''});

  final String name;
  final String image;

  String get title {
    if (name.trim().isNotEmpty) return name.trim();
    final app = ConstantsManager.appDisplayName.trim();
    final text = '{name} Team'.tr(namedArgs: {'name': app});
    return text.contains('{name}') ? '$app Team' : text;
  }

  @override
  bool operator ==(Object other) =>
      other is AdminContact && other.name == name && other.image == image;

  @override
  int get hashCode => Object.hash(name, image);
}

class AdminContactSettings {
  AdminContactSettings(this._dio);

  static const String nameKey = 'chat_admin_contact_name';
  static const String imageKey = 'chat_admin_contact_image';

  final DioFactory _dio;
  final ValueNotifier<AdminContact> contact =
      ValueNotifier(const AdminContact());
  Future<void>? _inflight;
  bool _loaded = false;

  Future<void> ensureLoaded() {
    if (_loaded) return Future.value();
    return _inflight ??= _fetch().whenComplete(() => _inflight = null);
  }

  Future<void> _fetch() async {
    try {
      final response = await _dio
          .post(ChatsEndPoints.configKeys, data: {'keys': [nameKey, imageKey]});
      final body = response.data;
      final data = body is Map ? body['data'] : null;
      if (data is! Map) return;
      contact.value = AdminContact(
        name: '${data[nameKey] ?? ''}',
        image: '${data[imageKey] ?? ''}',
      );
      _loaded = true;
    } catch (_) {}
  }
}
