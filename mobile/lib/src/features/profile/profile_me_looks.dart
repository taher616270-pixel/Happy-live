import 'package:flutter/widgets.dart';

import 'package:general/src/core/base/look.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/features/profile/me_looks/chips/chips_spec.dart';
import 'package:general/src/features/profile/me_looks/grid/grid_spec.dart';
import 'package:general/src/features/profile/me_looks/header_art/header_art_page.dart';
import 'package:general/src/features/profile/me_looks/me_page.dart';
import 'package:general/src/features/profile/me_looks/mico/mico_spec.dart';
import 'package:general/src/features/profile/me_looks/nuo/nuo_spec.dart';
import 'package:general/src/features/profile/me_looks/palette/snapy_me_spec.dart';

/// The page the "me" tab draws. The profile owns the point and every way of drawing it; `Modules/Themes/Resources/base_looks.json`
/// declares the same text with the ways it can look, and the themes feature only picks one of them by name. `classic` is the
/// default (the profile's own page) and is never registered: a feature that offers another way registers a [LookRegistration] of this
/// point and look id with a [ProfileMeLook].
const String profileMePoint = 'profile.me';

/// How a look draws the page: a builder, called where the page is built.
typedef ProfileMeLook = Widget Function();

/// The ids the server declares for [profileMePoint] besides `classic`.
const String profileMeHeaderArt = 'header_art';
const String profileMeGrid = 'grid';
const String profileMeChips = 'chips';
const String profileMeMico = 'mico';
const String profileMeNuo = 'nuo';
const String profileMeSnapy = 'snapy';

/// The look ids as menu skins: the id a row names in [ProfileMenuEntry.spots] to say where it sits in that look.
abstract final class ProfileMeSkins {
  static const ProfileMenuSkin classic = ProfileMenuSkin('classic');
  static const ProfileMenuSkin headerArt = ProfileMenuSkin(profileMeHeaderArt);
  static const ProfileMenuSkin grid = ProfileMenuSkin(profileMeGrid);
  static const ProfileMenuSkin chips = ProfileMenuSkin(profileMeChips);
  static const ProfileMenuSkin mico = ProfileMenuSkin(profileMeMico);
  static const ProfileMenuSkin nuo = ProfileMenuSkin(profileMeNuo);
}

/// Puts the profile's own looks of the "me" page into the base's look registry. Idempotent: a logout re-registers the modules.
void registerProfileMeLooks() {
  lookRegistry
    ..register(const LookRegistration<ProfileMeLook>(point: profileMePoint, look: profileMeHeaderArt, value: _headerArt))
    ..register(const LookRegistration<ProfileMeLook>(point: profileMePoint, look: profileMeGrid, value: _grid))
    ..register(const LookRegistration<ProfileMeLook>(point: profileMePoint, look: profileMeChips, value: _chips))
    ..register(const LookRegistration<ProfileMeLook>(point: profileMePoint, look: profileMeMico, value: _mico))
    // the gift themes: Nuo's page in its fixed colours (DESIGN.md 1.4), and Snapy's own page in the shape of the reference app (DESIGN.md 2.4)
    ..register(const LookRegistration<ProfileMeLook>(point: profileMePoint, look: profileMeNuo, value: _nuo))
    ..register(const LookRegistration<ProfileMeLook>(point: profileMePoint, look: profileMeSnapy, value: _snapy));
}

Widget _headerArt() => const HeaderArtMePage();

Widget _grid() => MePage(spec: gridMeSpec);

Widget _chips() => MePage(spec: chipsMeSpec);

Widget _mico() => MePage(spec: micoMeSpec);

Widget _nuo() => MePage(spec: nuoMeSpec);

Widget _snapy() => MePage(spec: snapyMeSpec);

/// The "me" page in the look chosen now: the registered builder, or [classic] when none is chosen (or nobody registered the chosen
/// one). Draws again when the active theme changes.
class ProfileMeLooked extends StatelessWidget {
  const ProfileMeLooked({super.key, required this.classic});

  final Widget classic;

  @override
  Widget build(BuildContext context) => LookBuilder<ProfileMeLook>(
        point: profileMePoint,
        builder: (context, look) => look?.call() ?? classic,
      );
}
