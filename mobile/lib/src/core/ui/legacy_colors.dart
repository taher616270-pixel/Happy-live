import 'package:general/src/core/index.dart';

/// Colours that feature code still names. They are DEBT of the features, not of the base: no file of lib/src/core reads
/// them, and each feature deletes the ones it uses when it moves to the panel roles ([PanelPalette]) at its certification.
/// `test/architecture/core_no_fixed_colors_test.dart` lets this file only shrink.
abstract final class LegacyColors {
  const LegacyColors._();

  static const Color scaffoldBackgroundColor = Color(0xFFF2F0EF);
  static const Color green = Color(0xFF50BB29);
  static const Color lightBlack = Color(0xFF1F1F1F);
  static const Color yellow = Color(0xFFFFAD38);
  static const Color lightYellow = Color(0xFFFAE280);
  static const Color gray = Color(0xffD9D9D9);
  static const Color whiteGrey = Color(0xFFF8F8F9);
  static const Color white = Color(0xFFFFFFFF);
  static const Color black = Color(0xFF000000);
  static const Color plumTop = Color(0xFF2A1B4D);
  static const Color grey = Color(0xFF707070);
  static const Color redAccount = Color(0xFFB71C1C);
  static const Color warningInkLight = Color(0xFFB45309);
  static const Color blue = Color(0xFF0091FE);
  static const Color lightGray = Color(0xFFD2E2FC);
  static const Color appBarTitlegrey = Color(0xFF4D4D4D);
  static const Color grey2 = Color(0xFFC9C9C9);
  static const Color pink = Color(0xFFEC008C);
  static const Color sandYellow = Color(0xFFE3AE6E);
  static const Color redIndicator = Color(0xFFFF0000);
  static const Color redIcons = Color(0xFFFE2B54);
  static const Color gold = Color(0xFFA8632A);
  static const Color orange = Color(0xFFFF9428);
  static const Color lightGray1 = Color(0xFFf3f3f3);
  static const Color hanPurple = Color(0xFF5519FF);
  static const Color blue2 = Color(0xFF0091FE);
  static const Color grayMouce4 = Color(0xFFA4A4A5);
  static const Color greyColor = Color(0xFFa5a7a4);
  static const Color amberAccent = Color(0xffffa431);
  static const Color inactiveColor = Color(0xFF333333);
  static const Color whiteColor = Color(0xFFFFFFFF);
  static const Color blackColor = Color(0xFF000000);
  static const Color greyTextColor = Color(0xFF707070);
  static const Color red = Color(0xFFA00539);
  static const Color onDark = Color(0xFFFFFFFF);
}

/// The golden identity that did not follow the theme. Features still name it; the base does not.
abstract final class PinnedColors {
  const PinnedColors._();

  static const Color gold = Color(0xFFF0D060);
  static const Color pageBg = Color(0xFFF2F2F5);
  static const Color surface = Color(0xFF05060A);
  static const Color header = Color(0xFF05060A);
  static const Color icon = Color(0xFF05060A);
  static const Color buttonText = Color(0xFF14110A);
  static const Color card = Color(0xFFFFFFFF);
  static const Color secondaryText = Color(0xFF707070);
  static const Color sheet = Color(0xD90A0A0F);
  static const Color sheetIcon = LegacyColors.white;
  static const Color sheetIconBg = Color(0x14FFFFFF);
  static const Color sheetTextSecondary = Color(0xB3FFFFFF);

  static Color get textPrimary => ColorManager.isDarkModeFlag && ColorManager.isEnabled
      ? LegacyColors.white
      : LegacyColors.black;
}
