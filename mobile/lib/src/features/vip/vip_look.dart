import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/features/vip/data/models/vip_center_model.dart';

/// `color_name` / `has_color_name`: the colour the user's name is drawn in, and whether it is drawn coloured at all.
final colorNameField = UserField<String>('color_name', UserParsers.text);
final hasColorNameField = UserField<bool>('has_color_name', UserParsers.truthy);

/// Where the user's vip object lives in the extras of the user answer.
const String vipExtrasKey = 'vip';

/// The place whoever dresses names reads: data `nameColorOf` (`String Function(UserExtras)`) and `hasColoredName`
/// (`bool Function(UserExtras)`), plain values only.
const String _userLookPlace = 'user.look';

/// Fills `user.look` with the name colour the server sent and whether the name is drawn coloured.
void registerVipLook() {
  Places.register(
    _userLookPlace,
    PlaceEntry(id: 'vip', feature: 'vip', data: {
      'nameColorOf': (UserExtras extras) => colorNameField.of(extras) ?? '',
      'hasColoredName': (UserExtras extras) => hasColorNameField.of(extras) ?? false,
    }),
  );
}

/// The place the profile reads how a name is dressed (the profile owns it; the VIP only fills it with plain values).
const String profileNameLookPlaceName = 'profile.name_look';

/// Fills `profile.name_look` with `emblem` (the plate URL), `grade` (the level) and `exists`; the name colour is the bag's part of the
/// same place (the profile merges both); null when the user holds no VIP, so the profile draws nothing.
void registerVipNameLook() {
  Places.register(
    profileNameLookPlaceName,
    PlaceEntry(id: 'vip', feature: 'vip', data: {
      'read': (UserExtras extras) {
        final object = extras.object(vipExtrasKey);
        if (object == null) return null;
        final vip = VipCenterModel.fromJson(object);
        return <String, Object?>{
          'emblem': vip.img1 ?? '',
          'grade': vip.level ?? 0,
          'exists': true,
        };
      },
    }),
  );
}

/// The place that answers "may this user do X" (the profile owns it): data `key` (the capability) and
/// `allows` (`bool Function(UserExtras)`).
const String userCapabilityPlaceName = 'user.capability';

/// Capability: the user may set an animated picture (gif) as their avatar.
const String animatedImageUploadCapability = 'image.upload_animated';

/// Fills `user.capability`: vip members whose plan allows it may set an animated avatar.
void registerVipCapabilities() {
  Places.register(
    userCapabilityPlaceName,
    PlaceEntry(id: 'vip.$animatedImageUploadCapability', feature: 'vip', data: {
      'key': animatedImageUploadCapability,
      'allows': (UserExtras extras) {
        final object = extras.object(vipExtrasKey);
        return object != null && (VipCenterModel.fromJson(object).isUploadGif ?? false);
      },
    }),
  );
}

/// The user's own vip object as the vip screens read it.
VipCenterModel? vipOf(Map<String, dynamic>? object) =>
    object == null ? null : VipCenterModel.fromJson(object);

/// The vip plate and level of [extras]: '' and 0 when the user holds no VIP.
({String emblem, int grade}) vipPlateOf(UserExtras? extras) {
  final vip = vipOf(extras?.object(vipExtrasKey));
  return (emblem: vip?.img1 ?? '', grade: vip?.level ?? 0);
}

/// `profile.tiers` (filled by whoever owns the ranks), data `read` (`Map<String, Object?>? Function(UserExtras)`):
/// the picture URL under [key] (`senderPlate` / `receiverPlate`), '' when nobody fills the place.
String tierPlateOf(UserExtras? extras, String key) {
  if (extras == null) return '';
  for (final entry in Places.entries('profile.tiers')) {
    final map = entry.get<Map<String, Object?>? Function(UserExtras)>('read')?.call(extras);
    final value = map?[key];
    if (value is String && value.isNotEmpty) return value;
  }
  return '';
}
