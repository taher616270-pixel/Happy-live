import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/core/entities/my_data_entity.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/components/utd_stream/close_effect_entity.dart';
import 'package:general/src/components/utd_stream/close_effect_model.dart';
import 'package:general/src/components/utd_stream/my_room_entity.dart';
import 'package:general/src/components/utd_stream/my_room_model.dart';
import 'package:general/src/components/utd_stream/now_room_entity.dart';
import 'package:general/src/components/utd_stream/now_room_model.dart';
import 'package:general/src/core/utils/methods.dart';

const introField = UserField<String>('intro', UserParsers.text);
const introIdField = UserField<int>('intro_id', UserParsers.integer);
const introTypeField = UserField<String>('intro_type', UserParsers.text);
final myStoreField =
    UserField<({int coins, String coinsNew})>.map('my_store', _coinFigures);

/// The two coin figures of the `my_store` object in the user's answer.
({int coins, String coinsNew}) _coinFigures(Map<String, dynamic> object) => (
      coins: parseValue<int>(object['coins'], 0),
      coinsNew: parseValue<String>(object['coins_new'], '0'),
    );

/// `now_room`: the room the user is in right now.
/// `room`: the viewer's own room.
final myRoomField = UserField<MyRoomEntity>.map('room', MyRoomModel.fromJson);

/// `change_room_effect`: which room effects the viewer switched off. The held object is changed in place by the effects dialog, so one
/// parsed object is kept per answer.
final Expando<CloseEffectModel> _effects = Expando<CloseEffectModel>();
final roomEffectsField = UserField<CloseEffectEntity>(
  'change_room_effect',
  (raw) => raw is Map<String, dynamic> ? (_effects[raw] ??= CloseEffectModel.fromJson(raw)) : null,
);

/// `anonymous`: the user entered with the hidden entry (nobody sees the join message).
final anonymousField = UserField<bool>('anonymous', UserParsers.truthy);

/// `achievement_images`: the medal pictures drawn beside the user in the room.
final achievementImagesField = UserField<List<String>>('achievement_images', (raw) => raw is List ? [for (final e in raw) if (e is String) e] : null);

/// `user_types`: the user's roles as the room's user card keeps them.
final userTypesField = UserField<List<int>>('user_types', (raw) => raw is List ? [for (final e in raw) if (e is int) e] : null);

/// `now_room`: the room the user is in right now.
final nowRoomField = UserField<NowRoomEntity>.map('now_room', NowRoomModel.fromJson);

extension RoomUserFields on UserEntity {
  NowRoomEntity? get nowRoom => nowRoomField.of(extras);
}

extension RoomOwnedMyDataFields on MyDataEntity {
  MyRoomEntity? get myRoomData => myRoomField.of(extras);
  CloseEffectEntity? get roomEffects => roomEffectsField.of(extras);
  bool get isAnonymous => anonymousField.of(extras) ?? false;
  NowRoomEntity? get nowRoom => nowRoomField.of(extras);
}

extension RoomMyDataFields on MyDataEntity {
  String get intro => introField.of(extras) ?? '';
  int get introId => introIdField.of(extras) ?? 0;
  String get introType => introTypeField.of(extras) ?? '';
  ({int coins, String coinsNew})? get myStore => myStoreField.of(extras);
}
