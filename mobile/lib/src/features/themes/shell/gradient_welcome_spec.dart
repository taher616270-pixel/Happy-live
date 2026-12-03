import 'package:general/src/features/themes/themes_colors.dart';
import 'package:general/src/core/base/look.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/auth_looks.dart';
import 'package:general/src/features/auth/presentation/welcome/view/welcome_backdrop.dart';
import 'package:general/src/features/themes/shell/themed_intro_page.dart';
import 'package:general/src/features/themes/themes_metrics.dart';

/// The `gradient` look of `auth.welcome`: the shared dark gradient with pink blurred circles, light text, a pink gradient
/// Google pill and white circular buttons.
///
/// The screen itself lives once in [ThemedIntroPage]; this file is the whole of
/// what makes the intro gradient. A getter: its colours are palette-backed and the
/// admin panel changes them after startup.
ThemeIntroSpec get gradientWelcomeSpec => ThemeIntroSpec(
      scaffoldBackgroundColor: themedWelcomeInk,
      termsColor: ColorManager.onDark.withValues(alpha: 0.7),
      termsUnderlineColor: ColorManager.onDark,
      wrap: _wrap,
      buildCta: _buildCta,
      buildCircleButton: _buildCircleButton,
    );

Widget _wrap(Widget content) => WelcomeBackdrop(
      glowColors: [
        ColorManager.primary,
        ColorManager.role.secondary,
        ColorManager.role.tertiary,
      ],
      child: content,
    );

Widget _buildCta({
  required BuildContext context,
  required String icon,
  required String label,
  required bool isLoading,
  required VoidCallback onTap,
  bool tintIcon = false,
}) {
  return GestureDetector(
    onTap: isLoading ? null : onTap,
    child: Container(
      height: 56.h,
      decoration: BoxDecoration(
        gradient: LinearGradient(
          colors: ThemesColors.ctaRamp(),
          begin: AlignmentDirectional.centerStart,
          end: AlignmentDirectional.centerEnd,
        ),
        borderRadius: BorderRadius.circular(ThemesRadius.thirty.r),
        boxShadow: [
          BoxShadow(
            color: ColorManager.primary.withValues(alpha: 0.35),
            blurRadius: 16,
            offset: const Offset(0, 6),
          ),
        ],
      ),
      child: isLoading
          ? Center(
              child: AppLoading(size: 22, color: ColorManager.inkOn(ColorManager.primary)),
            )
          : Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                ColoredBox(
                  color: ColorManager.transparent,
                  child: Container(
                    height: 26.h,
                    width: 26.w,
                    decoration: const BoxDecoration(
                      color: ColorManager.white,
                      shape: BoxShape.circle,
                    ),
                    child: Center(
                      child: Image.asset(icon, height: 16.h, width: 16.w, color: tintIcon ? ColorManager.black : null),
                    ),
                  ),
                ),
                10.wBox,
                TextWidget(
                  label,
                  style: context.bodyMedium.w600
                      .size(15)
                      .colorExt(ColorManager.inkOn(ColorManager.primary)),
                ),
              ],
            ),
    ),
  );
}

Widget _buildCircleButton({
  required String icon,
  required bool isLoading,
  required VoidCallback onTap,
}) {
  return GestureDetector(
    onTap: isLoading ? null : onTap,
    child: Container(
      height: 56.h,
      width: 56.w,
      decoration: BoxDecoration(
        shape: BoxShape.circle,
        color: ColorManager.surfaceCardColor,
        border: Border.all(
          color: ColorManager.secondaryText.withValues(alpha: 0.15),
        ),
        boxShadow: [
          BoxShadow(
            color: ColorManager.black.withValues(alpha: 0.06),
            blurRadius: 10,
            offset: const Offset(0, 4),
          ),
        ],
      ),
      child: isLoading
          ? Center(
              child: AppLoading(size: 20, color: ColorManager.primary),
            )
          : Center(
              child: Image.asset(icon, height: 28.h, width: 28.w),
            ),
    ),
  );
}

/// The gradient welcome is drawn by this feature's page; the point is the base's (auth). Idempotent.
void registerWelcomeLooks() {
  lookRegistry.register(LookRegistration<WelcomeLook>(
    point: authWelcomePoint,
    look: welcomeGradient,
    value: (notice) => ThemedIntroPage(spec: gradientWelcomeSpec, notice: notice),
  ));
}
