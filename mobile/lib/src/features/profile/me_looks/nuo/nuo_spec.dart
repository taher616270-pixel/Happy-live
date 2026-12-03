import 'package:general/src/core/base/slots.dart';
import 'package:general/src/features/profile/me_looks/me_page.dart';
import 'package:general/src/features/profile/me_looks/nuo/nuo_body.dart';
import 'package:general/src/features/profile/me_looks/nuo/nuo_header.dart';
import 'package:general/src/features/profile/me_looks/palette/palette_me_spec.dart';

/// The "me" page of the nuo look (`profile.me` = `nuo`), the shape of Naddy Star's: the theme's header with the daily check-in icon, the identity row (picture, name and flag,
/// UID and the level), three counters, the wallet as a wide card, VIP and the wealth level side by side, and the rows in white cards. The page is the profile's: every row is a
/// profile menu entry another feature registered, and a number or a badge another feature owns is read through its place; a thing nobody fills is not drawn.
MePageSpec get nuoMeSpec => MePageSpec(
      buildSlices: (context, data) => [
        NuoMeHeader(data: data),
        NuoMeStats(data: data),
        const NuoMeWallet(),
        NuoMePair(data: data),
        const NuoMeRows(),
      ],
      scaffoldBackgroundColor: paletteMeColors().page,
      headerBleeds: true,
      paintsOwnPage: true,
    );

abstract final class NuoSizes {
  static const double side = 16;
  static const double gap = 12;
  static const double radius = 14;
  static const double avatar = 92;
  static const double walletHeight = 96;
  static const double pairHeight = 92;
  static const double rowHeight = 64;
  static const double icon = 36;
  static const double statNumber = 18;
  static const double statLabel = 14;
  static const double name = 22;
  static const double small = 14;
  static const double rowText = 17;
  static const double touch = 44;
  static const double bubble = 32;

  /// The widest the first-charge bubble gets, as a share of the screen width.
  static const double bubbleMaxShare = 0.55;

  /// The width the lion or the shield takes at the end of a card: the text of the card never goes under it.
  static const double art = 83;
}

ProfileMenuEntry? nuoEntry(String id) => profileMenuEntries.visible().where((e) => e.id == id).firstOrNull;
