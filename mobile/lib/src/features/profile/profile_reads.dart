import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/core/utils/methods.dart';
import 'package:general/src/core/widgets/public_id/public_id_view.dart';

/// What the profile reads from other features, through places, as plain values (maps and strings).
/// A feature fills a place from its own module; nobody filling it means the line, the picture or the
/// button is simply not drawn. The contracts (each place and its keys) are listed in FEATURE.md.
const String profileTiersPlace = 'profile.tiers';
const String profileCharismaPlace = 'profile.charisma';
const String profileNameLookPlace = 'profile.name_look';
const String profileAvatarOverlayPlace = 'profile.avatar_overlay';
const String profileIdLookPlace = 'profile.id_look';
const String profileAvatarMarkPlace = 'profile.avatar_mark';
const String profileCapabilityPlace = 'user.capability';

/// Capability: the user may set an animated picture (gif) as their avatar.
const String animatedImageUploadCapability = 'image.upload_animated';

String _text(Map<String, Object?>? map, String key) {
  final value = map?[key];
  return value is String ? value : '';
}

Map<String, Object?>? _firstRead(String place, String key, UserExtras? extras) {
  if (extras == null) return null;
  for (final entry in Places.entries(place)) {
    final read = entry.get<Map<String, Object?>? Function(UserExtras)>(key);
    final found = read?.call(extras);
    if (found != null) return found;
  }
  return null;
}

/// The two ranks next to a name: `profile.tiers`, data `read` (`Map<String, Object?>? Function(UserExtras)`)
/// with `senderPlate` and `receiverPlate` (picture URLs).
class ProfileTiers {
  const ProfileTiers({this.senderPlate = '', this.receiverPlate = ''});

  final String senderPlate;
  final String receiverPlate;

  static ProfileTiers of(UserExtras? extras) {
    final map = _firstRead(profileTiersPlace, 'read', extras);
    return ProfileTiers(senderPlate: _text(map, 'senderPlate'), receiverPlate: _text(map, 'receiverPlate'));
  }
}

/// The charisma number of a user: `profile.charisma`, data `read` (`int? Function(UserExtras)`). Nobody filling it: null, and the counter is not drawn.
class ProfileCharisma {
  static int? of(UserExtras? extras) {
    if (extras == null) return null;
    for (final entry in Places.entries(profileCharismaPlace)) {
      final value = entry.get<int? Function(UserExtras)>('read')?.call(extras);
      if (value != null) return value;
    }
    return null;
  }
}

/// How a name is dressed: `profile.name_look` (several fillers merge, each value from the first that has it), data `read` -> `emblem` (picture URL), `nameColor` (`#RRGGBB` or ''), `grade` (int).
class ProfileNameLook {
  const ProfileNameLook({this.emblem = '', this.nameColor = '', this.grade = 0, this.exists = false});

  final String emblem;
  final String nameColor;
  final int grade;
  final bool exists;

  bool get shimmers => nameColor.startsWith('#');

  Color? get nameTint => Methods.safeHexColor(nameColor);

  static ProfileNameLook of(UserExtras? extras) {
    if (extras == null) return const ProfileNameLook();
    var found = false;
    var emblem = '';
    var nameColor = '';
    var grade = 0;
    for (final entry in Places.entries(profileNameLookPlace)) {
      final map = entry.get<Map<String, Object?>? Function(UserExtras)>('read')?.call(extras);
      if (map == null) continue;
      found = true;
      if (emblem.isEmpty) emblem = _text(map, 'emblem');
      if (nameColor.isEmpty) nameColor = _text(map, 'nameColor');
      final g = map['grade'];
      if (grade == 0 && g is int) grade = g;
    }
    return found ? ProfileNameLook(emblem: emblem, nameColor: nameColor, grade: grade, exists: true) : const ProfileNameLook();
  }
}

/// The picture worn over an avatar: `profile.avatar_overlay`, data `read` -> `url`, `type` ('' = still image).
class ProfileAvatarOverlay {
  const ProfileAvatarOverlay(this.url, this.type);

  final String url;
  final String type;

  static ProfileAvatarOverlay? of(UserExtras? extras) {
    final map = _firstRead(profileAvatarOverlayPlace, 'read', extras);
    final url = _text(map, 'url');
    return url.trim().isEmpty ? null : ProfileAvatarOverlay(url, _text(map, 'type'));
  }
}

/// True when some entry of `user.capability` for [key] allows the user (data `key`, data `allows`: `bool Function(UserExtras)`).
bool profileUserCan(UserExtras? extras, String key) {
  if (extras == null) return false;
  for (final entry in Places.entries(profileCapabilityPlace)) {
    if (entry.get<String>('key') != key) continue;
    final allows = entry.get<bool Function(UserExtras)>('allows');
    if (allows != null && allows(extras)) return true;
  }
  return false;
}

/// The look of a worn ID: `profile.id_look`, data `read` (`Map<String, Object?>? Function(UserExtras)`) -> `color` (`#RRGGBB`),
/// `animation` (effect name or ''); data `line` (`Widget? Function(Map<String, Object?>)`, args `value`, `color`, `animation`,
/// `animate`, `lineStyle`, `plainColor`, `surface`) draws the decorated line. Nobody fills it: the ordinary ID line.
class ProfileIdLook {
  const ProfileIdLook({this.color = '', this.animation = ''});

  final String color;
  final String animation;

  static ProfileIdLook of(UserExtras? extras) {
    final map = _firstRead(profileIdLookPlace, 'read', extras);
    return ProfileIdLook(color: _text(map, 'color'), animation: _text(map, 'animation'));
  }
}

/// A user's ID line, decorated when a feature fills `profile.id_look` with `line`.
class ProfileIdView extends StatelessWidget {
  const ProfileIdView({
    super.key,
    required this.value,
    this.look = const ProfileIdLook(),
    this.extras,
    this.animate = true,
    this.textStyle,
    this.plainColor,
    this.mainAxisAlignment,
    this.surface,
  });

  final String value;
  final ProfileIdLook look;
  final UserExtras? extras;
  final bool animate;
  final TextStyle? textStyle;
  final Color? plainColor;
  final MainAxisAlignment? mainAxisAlignment;
  final Color? surface;

  @override
  Widget build(BuildContext context) {
    final hex = look.color;
    return PublicIdView(
      value: value,
      extras: extras,
      animate: animate,
      textStyle: textStyle,
      plainColor: plainColor,
      mainAxisAlignment: mainAxisAlignment,
      surface: surface,
      lineBuilder: hex.isEmpty || Methods.safeHexColor(hex) == null
          ? null
          : (lineStyle) {
              for (final entry in Places.entries(profileIdLookPlace)) {
                final draw = entry.get<Widget? Function(Map<String, Object?>)>('line');
                final line = draw?.call(<String, Object?>{
                  'value': value,
                  'color': hex,
                  'animation': look.animation,
                  'animate': animate,
                  'lineStyle': lineStyle,
                  'plainColor': plainColor,
                  'surface': surface,
                });
                if (line != null) return line;
              }
              return null;
            },
    );
  }
}

/// A small decoration over the header avatar: `profile.avatar_mark` entries, data `builder`
/// (`Widget? Function(BuildContext, Map<String, Object?>)`, the map has `id`, `name`, `image`; null draws nothing) and `extraWidth`
/// (double, how much wider than the avatar the mark makes the header).
class ProfileAvatarMarks {
  const ProfileAvatarMarks._();

  static List<PlaceEntry> entries() => [
        for (final e in Places.entries(profileAvatarMarkPlace))
          if (e.get<Widget? Function(BuildContext, Map<String, Object?>)>('builder') != null) e
      ];

  static double extraWidth(List<PlaceEntry> marks) => marks.fold<double>(0, (w, e) {
        final extra = e.get<num>('extraWidth')?.toDouble() ?? 0;
        return extra > w ? extra : w;
      });
}
