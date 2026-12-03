import 'package:general/src/core/base/places.dart';

/// What the screen that hosts a gift session answers to the gifts, through the `gift.host` place. The
/// host fills the place with plain closures under these keys; a gift opened where nobody fills it (a
/// moment, a reel) gets the defaults below.
///
///   ending              bool Function()   the host is being left: late frames are dropped
///   onHostScreen        bool Function()   the host's own screen is the one under the gift sheet
///   showGiftEffects     bool Function()   the viewer wants gift animations (default true)
///   showAnnouncements   bool Function()   the viewer wants the expensive-gift banner (default true)
///
/// and an entry with `call` in the `gift.open_banner` place takes the viewer where a banner came from
/// (`{banner: Map}`).
abstract final class GiftHost {
  const GiftHost._();

  static const String place = 'gift.host';
  static const String openBannerPlace = 'gift.open_banner';

  static bool get ending => Places.flag(place, 'ending');

  static bool get onHostScreen => Places.flag(place, 'onHostScreen');

  static bool get showGiftEffects => Places.read<bool Function()>(place, 'showGiftEffects')?.call() ?? true;

  static bool get showAnnouncements => Places.read<bool Function()>(place, 'showAnnouncements')?.call() ?? true;

  /// Takes the viewer to where [banner] came from; nothing happens where nobody fills the place.
  static void openBanner(Map<String, dynamic> banner) {
    Places.call(openBannerPlace, {'banner': banner});
  }
}
