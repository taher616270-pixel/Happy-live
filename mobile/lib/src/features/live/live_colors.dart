import 'package:general/src/core/ui/app_tokens.dart';
import 'package:flutter/material.dart';

/// Roles of the live broadcast's own palette (the composer, the person card).
abstract final class LiveColors {
  static Color get composerBarrier => AppRole.shadow(0.12);
  static Color get composerBackground => AppRole.shadow(0.87);
  static Color get composerCursor => AppRole.accent;
  static Color get composerHint => AppRole.textSecondary;
  static Color get composerCounter => AppRole.textSecondary;
  static Color get profileIdText => AppRole.accentText;
}
