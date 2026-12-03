import 'package:general/src/core/index.dart';

/// The two fills of the mico "me" page that are the panel's: the first big button (the accent toward its ink) and a tile (the card, a hair toward its ink: #FAFBFD on the real one, not a grey step).
/// The header is not here: it wears the band of the home (the `mico.band` place) and the page's own inks.
abstract final class MicoRamps {
  static Color get _accent => AppRole.accent;

  /// The first big button: the accent toward its own ink.
  static List<Color> get accentButton => [_accent, Color.lerp(_accent, AppRole.onAccent, 0.25)!];

  /// A tile: the card, a hair toward its ink (about #FAFBFD on white, a quiet step and not a grey one).
  static Color get tile => Color.lerp(AppRole.surface, AppRole.textPrimary, 0.02)!;
}
