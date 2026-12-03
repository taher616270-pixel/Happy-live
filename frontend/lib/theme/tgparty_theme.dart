import 'package:flutter/material.dart';

/// TGParty Dark & Gold Theme tokens ported into Happy Live.
/// Keeps visual identity completely unified across tabs without changing backend or hosting.
abstract final class TGPartyTheme {
  const TGPartyTheme._();

  // Core Brand Colors
  static const Color gold = Color(0xFFF0A62B);
  static const Color goldLight = Color(0xFFFFDF7D);
  static const Color goldDark = Color(0xFFD48B1B);
  static const Color goldAccent = Color(0xFFE5B842);
  static const Color goldGlow = Color(0x3DF0A62B);

  // Backgrounds & Surfaces (Obsidian & Luxury Dark Slate)
  static const Color bgRoot = Color(0xFF0B0A12);
  static const Color bgSurface = Color(0xFF13121D);
  static const Color bgCard = Color(0xFF181724);
  static const Color bgCardAlt = Color(0xFF1F1D2E);
  static const Color bgNavBar = Color(0xFF0F0E17);

  // Borders & Dividers
  static const Color borderSubtle = Color(0xFF232133);
  static const Color borderStrong = Color(0xFF2F2C44);
  static const Color borderGold = Color(0x44F0A62B);

  // Typography Inks
  static const Color textPrimary = Color(0xFFF5F4FA);
  static const Color textSecondary = Color(0xFFA6A2B8);
  static const Color textMuted = Color(0xFF757288);
  static const Color textGold = Color(0xFFF0A62B);

  // Gradients
  static const LinearGradient bgGradient = LinearGradient(
    begin: Alignment.topCenter,
    end: Alignment.bottomCenter,
    colors: [
      Color(0xFF0B0A12),
      Color(0xFF14131F),
      Color(0xFF0E0D16),
    ],
    stops: [0.0, 0.45, 1.0],
  );

  static const LinearGradient goldGradient = LinearGradient(
    begin: Alignment.topLeft,
    end: Alignment.bottomRight,
    colors: [
      Color(0xFFFFDF7D),
      Color(0xFFF0A62B),
      Color(0xFFD98A18),
    ],
  );

  static const LinearGradient bannerOverlay = LinearGradient(
    begin: Alignment.topCenter,
    end: Alignment.bottomCenter,
    colors: [Colors.transparent, Color(0xDD0B0A12)],
  );
}
