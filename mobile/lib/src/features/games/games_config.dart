import 'package:general/src/components/payload_flag/payload_flag.dart';

/// The panel switch of the games (app-check `is_games_active`), on until the server says off. While it is off the
/// games API answers 403 and every entry is hidden.
final PayloadFlag gamesSwitch = PayloadFlag('is_games_active', 'is_games_active', defaultValue: true);
