import 'package:flutter/widgets.dart';

import 'package:general/src/core/base/session_end_notice.dart';

/// The signed-out welcome screen: one point, the ways the app can draw it. The ids are the ones `auth.welcome` declares on the server.
/// `classic` is the default and registers nothing.
const String authWelcomePoint = 'auth.welcome';
const String welcomeGradient = 'gradient';

/// What a welcome look is: the screen it draws, given the notice a session end may carry. Built on every read: the screen's colours
/// are the panel's and change after startup.
typedef WelcomeLook = Widget Function(SessionEndNotice? notice);
