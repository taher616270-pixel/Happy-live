import 'dart:ui' show Brightness;

import 'package:flutter/widgets.dart';

import 'package:general/src/core/base/theme_palette.dart';
import 'package:general/src/core/index.dart' show AppRole;
import 'package:general/src/features/gift/gift_mico_palette.dart';

/// The colours a one-surface gift sheet (the `mico` and `nuo` looks) paints with: the surface, the ink on it, the accent (the chosen gift's frame, the chosen recipient, the recharge line), the capsules, the idle
/// tab, the idle size and the send gradient. Both looks draw the SAME sheet; only these values differ, so the sheet reads them from [GiftSheetPaletteScope] and never names a theme.
@immutable
class GiftSheetColors {
  const GiftSheetColors({required this.surface, required this.ink, required this.pink, required this.capsule, required this.tabInactive, required this.presetInk, required this.send, required this.sendInk});

  final Color surface;
  final Color ink;

  /// The accent (named `pink` for the mico sheet it was first written for).
  final Color pink;
  final Color capsule;
  final Color tabInactive;
  final Color presetInk;
  final List<Color> send;

  /// The ink on the send button (white on mico's pink, the dark ink on a gold).
  final Color sendInk;

  /// The mico sheet's own fixed colours.
  static const GiftSheetColors mico = GiftSheetColors(
    surface: GiftMicoPalette.surface,
    ink: GiftMicoPalette.ink,
    pink: GiftMicoPalette.pink,
    capsule: GiftMicoPalette.capsule,
    tabInactive: GiftMicoPalette.tabInactive,
    presetInk: GiftMicoPalette.presetInk,
    send: GiftMicoPalette.send,
    sendInk: GiftMicoPalette.ink,
  );

  /// The Nuo (Naddy Star) sheet: the dark look of the Nuo palette whatever the app's look, the gold of the palette for the gold capsules, the frame of
  /// the chosen gift and the send button, and the palette's own ink on the gold. Read where the widget builds; with no palette registered it reads the roles.
  static GiftSheetColors nuo() {
    final c = themeColors(Brightness.dark);
    final accent = c?.accent ?? AppRole.accent;
    return GiftSheetColors(
      surface: c?.page ?? AppRole.surface,
      ink: c?.ink ?? AppRole.textPrimary,
      pink: accent,
      capsule: c?.row ?? AppRole.surfaceSunken,
      tabInactive: c?.inkMuted ?? AppRole.textSecondary,
      presetInk: c?.inkMuted ?? AppRole.textSecondary,
      send: [accent, accent],
      sendInk: c?.onAccent ?? AppRole.onAccent,
    );
  }

  /// The Zujaji sheet: the same one-surface sheet in the dark look of the Zujaji palette (its page for the surface, its blue for the capsules' frame, the chosen gift and the send button).
  static GiftSheetColors zujaji() => _fromDark(themeColors(Brightness.dark));

  /// The Snapy sheet: the same one-surface sheet in the dark look of the Snapy palette (the palette in force decides, as for the Zujaji one).
  static GiftSheetColors snapy() => _fromDark(themeColors(Brightness.dark));

  static GiftSheetColors _fromDark(ThemeColors? c) {
    final accent = c?.accent ?? AppRole.accent;
    return GiftSheetColors(
      surface: c?.page ?? AppRole.surface,
      ink: c?.ink ?? AppRole.textPrimary,
      pink: accent,
      capsule: c?.row ?? AppRole.surfaceSunken,
      tabInactive: c?.inkMuted ?? AppRole.textSecondary,
      presetInk: c?.inkMuted ?? AppRole.textSecondary,
      send: [accent, accent],
      sendInk: c?.onAccent ?? AppRole.onAccent,
    );
  }
}

/// Hands the colours of the look in force to the pieces of the sheet that draw with them. Without a scope above, the mico sheet's own.
class GiftSheetPaletteScope extends InheritedWidget {
  const GiftSheetPaletteScope({super.key, required this.colors, required super.child});

  final GiftSheetColors colors;

  static GiftSheetColors of(BuildContext context) => context.dependOnInheritedWidgetOfExactType<GiftSheetPaletteScope>()?.colors ?? GiftSheetColors.mico;

  @override
  bool updateShouldNotify(GiftSheetPaletteScope old) => old.colors != colors;
}
