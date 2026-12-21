import 'package:flutter/material.dart';

/// Color tokens for the package's built-in default UI (seats, controls bar,
/// action sheets, dialogs, chat bubbles…).
///
/// Every field has a sensible dark-room default, so `const UTDRoomTheme()` is a
/// complete, usable theme out of the box. The default [background] is a dark
/// tone on purpose: the default seat/chat/header content is rendered in white,
/// so a light scaffold would make it invisible. Override individual tokens via
/// [copyWith] to rebrand without replacing whole widgets.
@immutable
class UTDRoomTheme {
  /// Full-screen room background (used when no custom `backgroundWidget` and
  /// `UTDAudioRoomConfig.useDefaultBackground` is true).
  final Color background;

  /// Surface behind grouped content (sheets header strip, badges background…).
  final Color surface;

  /// Primary foreground color for text/icons drawn over [background]/[surface].
  final Color onSurface;

  /// Accent / call-to-action color (primary buttons, links, sender name).
  final Color primary;

  /// Destructive color (leave, kick, ban, mute-on indicator).
  final Color danger;

  /// Ring drawn around a seat whose occupant is actively speaking.
  final Color seatRingSpeaking;

  /// Fill of an empty (open) seat slot.
  final Color seatEmptyFill;

  /// Fill of a locked seat slot.
  final Color seatLockedFill;

  /// Badge color for the host role.
  final Color badgeHost;

  /// Badge color for the admin role.
  final Color badgeAdmin;

  /// Badge color for the guest role.
  final Color badgeGuest;

  /// Background of the pending-requests count badge.
  final Color pendingBadge;

  /// Background of modal bottom sheets.
  final Color sheetBackground;

  /// Drag-handle color at the top of bottom sheets.
  final Color sheetHandle;

  /// Background of a chat message bubble.
  final Color bubbleBackground;

  /// Color of the sender name in a chat bubble.
  final Color bubbleSenderColor;

  /// Background of the circular icon buttons in the controls bar.
  final Color iconButtonBackground;

  /// Whether the theme is dark or light: drives the status bar and navigation bar icons (dark theme = light icons).
  final Brightness brightness;

  /// Optional top-to-bottom gradient painted over [background] (the first color at the top). Null = [background] only.
  final List<Color>? backgroundGradient;

  /// Secondary text and icons over [background]/[surface] (counts, hints, seat numbers).
  final Color onSurfaceMuted;

  /// Hairline around seats and cards; 3:1 against the background so an empty seat is a visible shape.
  final Color outline;

  /// Text and icons over [primary].
  final Color onPrimary;

  /// Text and icons over [danger].
  final Color onDanger;

  /// Red used as an icon or text over [surface]/[background] (a muted speaker, "leave"): lighter than [danger] on a dark theme.
  final Color dangerOnSurface;

  /// The chair / lock glyph inside an empty or locked seat.
  final Color seatIcon;

  /// Fill of the capsules over the page (room name, member count, header buttons).
  final Color scrim;

  /// Text of a chat bubble.
  final Color bubbleText;

  /// Ink on [badgeHost] (the host badge).
  final Color badgeHostInk;

  /// Ink on [badgeAdmin] (the admin badge).
  final Color badgeAdminInk;

  const UTDRoomTheme({
    this.brightness = Brightness.dark,
    this.backgroundGradient = const [Color(0xFF1D1547), Color(0xFF080817)],
    this.background = const Color(0xFF120D2E),
    this.surface = const Color(0xFF1C1830),
    this.onSurface = Colors.white,
    this.onSurfaceMuted = const Color(0xB8FFFFFF),
    this.outline = const Color(0x5CFFFFFF),
    this.primary = const Color(0xFF6C5CE7),
    this.onPrimary = Colors.white,
    this.danger = const Color(0xFFD93025),
    this.onDanger = Colors.white,
    this.dangerOnSurface = const Color(0xFFFF7A6E),
    this.seatRingSpeaking = const Color(0xFF2ECC71),
    this.seatEmptyFill = const Color(0x1FFFFFFF),
    this.seatLockedFill = const Color(0x59000000),
    this.seatIcon = const Color(0xCCFFFFFF),
    this.scrim = const Color(0x47000000),
    this.badgeHost = const Color(0xFFFFB300),
    this.badgeHostInk = const Color(0xFF2B1A00),
    this.badgeAdmin = const Color(0xFF2962FF),
    this.badgeAdminInk = Colors.white,
    this.badgeGuest = const Color(0xFF2ECC71),
    this.pendingBadge = const Color(0xFFD93025),
    this.sheetBackground = const Color(0xFF1C1830),
    this.sheetHandle = const Color(0x4DFFFFFF),
    this.bubbleBackground = const Color(0x52000000),
    this.bubbleText = Colors.white,
    this.bubbleSenderColor = const Color(0xFFB8ADFF),
    this.iconButtonBackground = const Color(0x1FFFFFFF),
  });

  /// A ready-made dark theme (identical to the default constructor).
  static const UTDRoomTheme dark = UTDRoomTheme();

  /// A light theme with measured contrast (text 15:1, secondary text 6.4:1, seat outline 3.4:1, speaking ring 4.5:1). Pass it as
  /// `UTDAudioRoomConfig(theme: UTDRoomTheme.light)`; the default is the dark theme.
  static const UTDRoomTheme light = UTDRoomTheme(
    brightness: Brightness.light,
    backgroundGradient: null,
    background: Color(0xFFF4F1FC),
    surface: Colors.white,
    onSurface: Color(0xFF1B1730),
    onSurfaceMuted: Color(0xFF5A5470),
    outline: Color(0xFF857DAB),
    primary: Color(0xFF5B4BD6),
    onPrimary: Colors.white,
    danger: Color(0xFFC62828),
    onDanger: Colors.white,
    dangerOnSurface: Color(0xFFC62828),
    seatRingSpeaking: Color(0xFF157F3C),
    seatEmptyFill: Color(0xFFE4DEF7),
    seatLockedFill: Color(0xFFCFC8E6),
    seatIcon: Color(0xFF5A5470),
    scrim: Colors.white,
    badgeHost: Color(0xFFFFB300),
    badgeHostInk: Color(0xFF2B1A00),
    badgeAdmin: Color(0xFF2962FF),
    badgeAdminInk: Colors.white,
    pendingBadge: Color(0xFFC62828),
    sheetBackground: Colors.white,
    sheetHandle: Color(0x4D1B1730),
    bubbleBackground: Colors.white,
    bubbleText: Color(0xFF1B1730),
    bubbleSenderColor: Color(0xFF5B4BD6),
    iconButtonBackground: Color(0xFFE4DEF7),
  );

  UTDRoomTheme copyWith({
    Brightness? brightness,
    List<Color>? backgroundGradient,
    bool clearBackgroundGradient = false,
    Color? background,
    Color? surface,
    Color? onSurface,
    Color? onSurfaceMuted,
    Color? outline,
    Color? primary,
    Color? onPrimary,
    Color? danger,
    Color? onDanger,
    Color? dangerOnSurface,
    Color? seatRingSpeaking,
    Color? seatEmptyFill,
    Color? seatLockedFill,
    Color? seatIcon,
    Color? scrim,
    Color? badgeHost,
    Color? badgeHostInk,
    Color? badgeAdmin,
    Color? badgeAdminInk,
    Color? badgeGuest,
    Color? pendingBadge,
    Color? sheetBackground,
    Color? sheetHandle,
    Color? bubbleBackground,
    Color? bubbleText,
    Color? bubbleSenderColor,
    Color? iconButtonBackground,
  }) {
    return UTDRoomTheme(
      brightness: brightness ?? this.brightness,
      backgroundGradient: clearBackgroundGradient ? null : (backgroundGradient ?? this.backgroundGradient),
      background: background ?? this.background,
      surface: surface ?? this.surface,
      onSurface: onSurface ?? this.onSurface,
      onSurfaceMuted: onSurfaceMuted ?? this.onSurfaceMuted,
      outline: outline ?? this.outline,
      primary: primary ?? this.primary,
      onPrimary: onPrimary ?? this.onPrimary,
      danger: danger ?? this.danger,
      onDanger: onDanger ?? this.onDanger,
      dangerOnSurface: dangerOnSurface ?? this.dangerOnSurface,
      seatRingSpeaking: seatRingSpeaking ?? this.seatRingSpeaking,
      seatEmptyFill: seatEmptyFill ?? this.seatEmptyFill,
      seatLockedFill: seatLockedFill ?? this.seatLockedFill,
      seatIcon: seatIcon ?? this.seatIcon,
      scrim: scrim ?? this.scrim,
      badgeHost: badgeHost ?? this.badgeHost,
      badgeHostInk: badgeHostInk ?? this.badgeHostInk,
      badgeAdmin: badgeAdmin ?? this.badgeAdmin,
      badgeAdminInk: badgeAdminInk ?? this.badgeAdminInk,
      badgeGuest: badgeGuest ?? this.badgeGuest,
      pendingBadge: pendingBadge ?? this.pendingBadge,
      sheetBackground: sheetBackground ?? this.sheetBackground,
      sheetHandle: sheetHandle ?? this.sheetHandle,
      bubbleBackground: bubbleBackground ?? this.bubbleBackground,
      bubbleText: bubbleText ?? this.bubbleText,
      bubbleSenderColor: bubbleSenderColor ?? this.bubbleSenderColor,
      iconButtonBackground: iconButtonBackground ?? this.iconButtonBackground,
    );
  }
}
