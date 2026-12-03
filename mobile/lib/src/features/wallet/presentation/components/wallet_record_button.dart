import 'package:general/src/core/index.dart';
import 'package:general/src/features/wallet/wallet_strings.dart';

/// The "Record" button of the coins card: it opens the coin record. A tonal button (the accent's soft fill under the accent's ink), 36 dp
/// tall in a 48 dp tap area, a history mark and the word, so it reads as a button in every identity and look (Khaled 2026-11-21).
class WalletRecordButton extends StatelessWidget {
  const WalletRecordButton({super.key, required this.onTap});

  final VoidCallback onTap;

  static const double _height = 36;
  static const double _iconSize = 18;
  static const double _iconGap = 6;

  /// The fill as it is painted on the card (the soft accent is translucent).
  static Color fill() => Color.alphaBlend(AppRole.accentSoft, ColorManager.surfaceCardColor);

  /// The accent's text ink where it reads 4.5:1 on [fill], the text ink otherwise.
  static Color ink() => inkOn(fill(), accent: AppRole.accentText, text: AppRole.textPrimary);

  /// [accent] where it reads 4.5:1 on [fill], else [text].
  static Color inkOn(Color fill, {required Color accent, required Color text}) => ColorManager.contrastRatio(accent, fill) >= 4.5 ? accent : text;

  @override
  Widget build(BuildContext context) {
    final label = WalletStrings.record.tr();
    final color = ink();
    return Tooltip(
      message: label,
      excludeFromSemantics: true,
      child: Semantics(
        container: true,
        button: true,
        label: label,
        child: InkWell(
          onTap: onTap,
          customBorder: const StadiumBorder(),
          child: ExcludeSemantics(
            child: ConstrainedBox(
              constraints: const BoxConstraints(minHeight: kMinInteractiveDimension),
              child: Center(
                widthFactor: 1,
                child: Container(
                  height: _height,
                  padding: EdgeInsetsDirectional.symmetric(horizontal: AppSpace.md.w),
                  decoration: ShapeDecoration(color: AppRole.accentSoft, shape: StadiumBorder(side: BorderSide(color: AppRole.accent.withValues(alpha: 0.35)))),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Icon(Icons.history, size: _iconSize, color: color),
                      SizedBox(width: _iconGap.w),
                      TextWidget(label, isTranslate: false, maxLines: 1, style: context.bodyMedium.size(14).w600.colorExt(color)),
                    ],
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
