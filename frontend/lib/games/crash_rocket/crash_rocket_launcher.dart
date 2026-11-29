import 'package:flutter/widgets.dart';
import 'crash_rocket_launcher_stub.dart' if (dart.library.html) 'crash_rocket_launcher_web.dart' as platform;
Future<void> showCrashRocketGame(BuildContext context, {required Future<String> sessionToken}) =>
    platform.showCrashRocketGame(context, sessionToken: sessionToken);
