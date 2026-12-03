import 'package:general/src/core/index.dart';
import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/core/entities/my_data_entity.dart';
import 'package:general/src/core/entities/user_profile_entity.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/core/model/user_profile_model.dart';

class MyDataModel extends MyDataEntity {
  const MyDataModel({
    super.id,
    super.notificationId,
    super.name,
    super.email,
    super.phone,
    super.isFirst,
    super.needsInfo,
    super.missingInfo,
    super.bio,
    super.profile,
    super.onlineTime,
    super.authToken,
    super.extras,
  });

  static MyDataModel? _instance;

  /// A feature that keeps something of its own out of the signed-in user's answer registers here: [updateHooks] hear every answer
  /// (`sameUser` is false for a first load or another account), [clearHooks] hear the account being forgotten.
  static final List<void Function(Map<String, dynamic> map, {required bool sameUser})> updateHooks = [];
  static final List<void Function()> clearHooks = [];

  void clearInstance() {
    _instance = null;
    for (final hook in clearHooks) {
      hook();
    }
  }

  /// A feature changes a field it owns after an action (the server shape, under
  /// the server key); the held user keeps everything else.
  static void updateExtras(Map<String, Object?> patch) {
    final held = getInstance();
    var next = held.extras;
    patch.forEach((key, value) => next = next.withValue(key, value));
    _instance = held.copyWith(extras: next);
  }

  static MyDataModel getInstance() {
    return _instance ?? const MyDataModel();
  }

  factory MyDataModel.fromJson(Map<String, dynamic> map) {
    // A response that does not carry a key (POST /profile/update answers with
    // UserResource, which lacks the keys listed below) must keep what this
    // user already holds, not blank it. Only the same account may inherit:
    // another id (or a first load) starts from nothing.
    final current = _instance;
    final incomingId = map['id'];
    final sameUser = current != null &&
        (incomingId == null || incomingId.toString() == current.id.toString());
    _instance = (sameUser ? current : const MyDataModel())._update(map);
    for (final hook in updateHooks) {
      hook(map, sameUser: sameUser);
    }
    return _instance!;
  }

  /// The value the server sent (even an empty one) replaces the held one; a key
  /// the response did not send keeps [current], or the plain default when
  /// nothing is held yet (what every missing key always read as).
  ///
  /// The /profile/update reply carries fewer keys than /my-data, so the keys
  /// it leaves out are kept instead of being wiped to '' / false / 0.
  T? _keep<T>(Map<String, dynamic> map, String key, T fallback, T? current) =>
      map.containsKey(key)
          ? parseValue<T>(map[key], fallback)
          : (current ?? fallback);
  /// The root keys `_update` reads into typed fields. Every other key the
  /// server sends is kept raw in `extras` for the feature that owns it.
  static const Set<String> modeledKeys = {
    'auth_token',
    'bio',
    'email',
    'id',
    'is_first',
    'missing_info',
    'name',
    'needs_info',
    'notification_id',
    'online_time',
    'phone',
    'profile',
  };

  MyDataModel _update(Map<String, dynamic> map) {
    return MyDataModel(
      id: _keep<int>(map, 'id', 0, this.id),
      notificationId: _keep<String>(map, 'notification_id', '', notificationId),
      name: _keep<String>(map, 'name', '', name),
      email: _keep<String>(map, 'email', '', email),
      phone: _keep<String>(map, 'phone', '', phone),
      isFirst: _keep<bool>(map, 'is_first', false, isFirst),
      needsInfo: _keep<bool>(map, 'needs_info', false, needsInfo) ?? false,
      missingInfo: map.containsKey('missing_info')
          ? [for (final f in (map['missing_info'] is List ? map['missing_info'] as List : const [])) if (f is String && f.isNotEmpty) f]
          : missingInfo,
      bio: _keep<String>(map, 'bio', '', bio),
      onlineTime: _keep<String>(map, 'online_time', '', onlineTime),
      authToken: _keep<String>(map, 'auth_token', '', authToken),
      profile: map['profile'] is Map<String, dynamic>
          ? UserProfileModel.fromJson(map['profile'])
          : profile,
      extras: extras.merge(map, modeledKeys),
    );
  }

  static void updateInstance({
    int? id,
    String? notificationId,
    String? name,
    String? email,
    String? phone,
    bool? isFirst,
    bool? needsInfo,
    List<String>? missingInfo,
    String? bio,
    UserProfileModel? profile,
    String? onlineTime,
    String? authToken,
    UserExtras? extras,
  }) {
    if (_instance != null) {
      _instance = _instance!.copyWith(
        id: id ?? _instance!.id,
        extras: extras ?? _instance!.extras,
        notificationId: notificationId ?? _instance!.notificationId,
        name: name ?? _instance!.name,
        email: email ?? _instance!.email,
        phone: phone ?? _instance!.phone,
        isFirst: isFirst ?? _instance!.isFirst,
        needsInfo: needsInfo ?? _instance!.needsInfo,
        missingInfo: missingInfo ?? _instance!.missingInfo,
        bio: bio ?? _instance!.bio,
        profile: profile ?? _instance!.profile,
        onlineTime: onlineTime ?? _instance!.onlineTime,
        authToken: authToken ?? _instance!.authToken,
      );
    }
  }

  MyDataModel copyWith({
    int? id,
    String? name,
    String? email,
    String? phone,
    String? bio,
    String? onlineTime,
    UserProfileEntity? profile,
    bool? isFirst,
    bool? needsInfo,
    List<String>? missingInfo,
    String? notificationId,
    String? authToken,
    UserExtras? extras,
  }) {
    return MyDataModel(
      id: id ?? this.id,
      name: name ?? this.name,
      email: email ?? this.email,
      phone: phone ?? this.phone,
      bio: bio ?? this.bio,
      onlineTime: onlineTime ?? this.onlineTime,
      profile: profile ?? this.profile,
      isFirst: isFirst ?? this.isFirst,
      needsInfo: needsInfo ?? this.needsInfo,
      missingInfo: missingInfo ?? this.missingInfo,
      notificationId: notificationId ?? this.notificationId,
      authToken: authToken ?? this.authToken,
      extras: extras ?? this.extras,
    );
  }

  UserEntity convertMyDataEntityToUserEntity(MyDataEntity myDataModel) {
    return UserEntity(
        id: myDataModel.id,
        notificationId: myDataModel.notificationId,
        name: myDataModel.name,
        isFirst: myDataModel.isFirst,
        bio: myDataModel.bio,
        profile: myDataModel.profile,
        onlineTime: myDataModel.onlineTime,
        extras: myDataModel.extras);
  }
}
