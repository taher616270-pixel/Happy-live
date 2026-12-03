import 'package:general/src/core/index.dart';

/// Colors owned by the gift feature (moved out of the base constants).
abstract final class GiftColors {
  /// Place copy of [senderBallanceBannerColors].
  static List<Color> get senderBalanceTintBannerColors => [
        AppRole.gold,
        AppRole.gold,
        AppRole.gold.withValues(alpha: 0.8),
        AppRole.gold.withValues(alpha: 0.6),
        AppRole.gold.withValues(alpha: 0.4),
      ];
}
