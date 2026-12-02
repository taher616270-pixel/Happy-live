import 'package:flutter/material.dart';
import 'package:happy_live/widgets/tgparty_skin.dart';

/// Shared TGParty-inspired palette for every room administration surface.
/// Controller/API behavior remains owned by Happy Live.
class RS {
  static const primary = TgPartyPalette.accent;
  static const primaryDark = TgPartyPalette.accentPurple;
  static const chipFill = Color(0x332E1D45);
  static const bg = TgPartyPalette.background;
  static const hintBar = TgPartyPalette.backgroundRaised;
  static const divider = TgPartyPalette.border;
  static const groupGap = TgPartyPalette.background;
  static const text = TgPartyPalette.text;
  static const gray = TgPartyPalette.muted;
  static const lightGray = Color(0xFF777087);
  static const switchGreen = TgPartyPalette.success;
  static const penBg = TgPartyPalette.surfaceElevated;
  static const penIcon = TgPartyPalette.accent;
  static const shade = TgPartyPalette.surface;

  static ThemeData theme() => ThemeData(
        brightness: Brightness.dark,
        useMaterial3: true,
        scaffoldBackgroundColor: bg,
        canvasColor: bg,
        cardColor: TgPartyPalette.surface,
        dialogBackgroundColor: TgPartyPalette.backgroundRaised,
        colorScheme: const ColorScheme.dark(
          primary: primary,
          secondary: primaryDark,
          surface: TgPartyPalette.surface,
        ),
        bottomSheetTheme: const BottomSheetThemeData(
          backgroundColor: bg,
          surfaceTintColor: Colors.transparent,
        ),
        appBarTheme: const AppBarTheme(
          backgroundColor: bg,
          foregroundColor: text,
          elevation: 0,
          titleTextStyle: TextStyle(
            color: text,
            fontSize: 17,
            fontWeight: FontWeight.w800,
            fontFamily: 'Tajawal',
          ),
          iconTheme: IconThemeData(color: text),
        ),
        textTheme: const TextTheme(
          bodyLarge: TextStyle(color: text),
          bodyMedium: TextStyle(color: text),
          bodySmall: TextStyle(color: gray),
          titleLarge: TextStyle(color: text),
          titleMedium: TextStyle(color: text),
          titleSmall: TextStyle(color: text),
        ),
        iconTheme: const IconThemeData(color: text),
        switchTheme: SwitchThemeData(
          thumbColor: WidgetStateProperty.resolveWith((states) =>
              states.contains(WidgetState.selected) ? primary : lightGray),
          trackColor: WidgetStateProperty.resolveWith((states) =>
              states.contains(WidgetState.selected)
                  ? primary.withValues(alpha: .28)
                  : TgPartyPalette.surfaceElevated),
        ),
        splashColor: Colors.transparent,
        highlightColor: Colors.transparent,
      );
}
