import 'package:flutter/widgets.dart';
import 'penalty_nations_launcher_stub.dart' if (dart.library.html) 'penalty_nations_launcher_web.dart' as platform;

Future<void> showPenaltyNationsGame(BuildContext context, {required Future<String> sessionToken}) =>
    platform.showPenaltyNationsGame(context, sessionToken: sessionToken);
