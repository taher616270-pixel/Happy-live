import 'package:flutter/widgets.dart';

import 'package:general/src/core/base/look.dart';
import 'package:general/src/features/auth/auth_looks.dart';

import 'package:general/src/core/base/session_end_notice.dart';
import 'package:general/src/features/auth/presentation/welcome/view/welcome_page.dart';
import 'package:general/src/features/layout/view/layout_page.dart';
import 'package:general/src/core/base/menu_places.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/features/layout/presentation/menu/menu_page.dart';

/// The one place that turns "the active theme" into "the widget to route to": each screen asks the looks of its own points, and with no
/// look chosen the base screen is drawn. The looks are read when the route builds, not at import time: the theme can change mid-session.

/// The app shell for [Routes.layout]: one shell, dressed by the looks of `layout.*`.
Widget buildLayoutScreen() => const LayoutPage();

/// The welcome screen for [Routes.welcome]: the chosen look of `auth.welcome`, or the base screen.
Widget buildWelcomeScreen(SessionEndNotice? notice) => LookBuilder<WelcomeLook>(
      point: authWelcomePoint,
      builder: (context, look) => look?.call(notice) ?? WelcomePage(notice: notice),
    );

/// The "me" tab of the base shell. How it looks is the business of the feature that fills the [menuPagePlace] (the look `profile.me`).
Widget buildProfileScreen() => const _MenuScreen();

/// The feature that fills the [menuPagePlace] draws the page; with none, the app's own.
class _MenuScreen extends StatelessWidget {
  const _MenuScreen();

  @override
  Widget build(BuildContext context) =>
      menuPageReplaced() ? const PlaceView(menuPagePlace) : const MenuPage();
}

