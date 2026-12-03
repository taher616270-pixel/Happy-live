import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/user_fields.dart';

/// The places the profile reads (keys and values in lib/src/features/profile/FEATURE.md); the bag fills them from what the user wears.
const String wornFrameOverlayPlace = 'profile.avatar_overlay';
const String wornNameLookPlace = 'profile.name_look';

/// The frame worn over the avatar: `url` and `type` ('' = still image, else the animation kind). Nothing worn: null.
final PlaceEntry wornFrameEntry = PlaceEntry(id: 'worn_frame', feature: 'mall', data: {
  'read': (UserExtras extras) {
    final url = extras.text('frame');
    if (url.trim().isEmpty) return null;
    return <String, Object?>{'url': url, 'type': extras.text('frame_type')};
  },
});

/// The coloured name worn: `nameColor` (`#RRGGBB`). The emblem and the grade belong to whoever sells grades, so they stay empty. Nothing worn: null.
final PlaceEntry wornNameLookEntry = PlaceEntry(id: 'worn_name', feature: 'mall', data: {
  'read': (UserExtras extras) {
    final color = extras.text('color_name');
    if (!extras.flag('has_color_name') || !color.startsWith('#')) return null;
    return <String, Object?>{'emblem': '', 'nameColor': color, 'grade': 0};
  },
});
