import 'package:general/src/features/gift/gift_types.dart';
import 'package:general/src/features/gift/gift_strings.dart';
import 'package:general/src/features/gift/gift_assets.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';

class GiftsSectionDescriptionHeader extends StatelessWidget {
  final TypeGift type;
  final Color backgroundColor;
  final double horizontalPadding;

  const GiftsSectionDescriptionHeader({
    super.key,
    required this.type,
    required this.backgroundColor,
    required this.horizontalPadding,
  });

  @override
  Widget build(BuildContext context) {
    Methods.printLog('GiftsSectionDescriptionHeader type = "$type"');

    // 1️⃣ the base's own banners, then the ones features registered (the couples' gifts)
    final data = _config[type] ?? _fromSlot(giftCategoryHeaderFor(type.value));
    if (data == null) {
      Methods.printLog('❌ GiftHeader: unsupported type -> $type');
      return const SizedBox.shrink();
    }

    return Container(
      decoration: BoxDecoration(
        color: backgroundColor,
      ),
      padding: context.paddingSymmetric(horizontal: horizontalPadding),
      child: Row(
        children: [
          AppSpace.sm.wBox,
          Image.asset(
            data.image,
            scale: 7,
          ),
          AppSpace.sm.wBox,
          Expanded(
            child: type == TypeGift.lucky
                ? HighlightNumberText(
                    text: data.text.tr(),
                    highlight: '1000',
                    normalStyle: context.bodySmall.colorExt(AppRole.textSecondary),
                    highlightStyle: context.bodySmall.bold
                        .colorExt(AppRole.amber),
                  )
                : TextWidget(
                    data.text.tr(),
                    style: context.bodySmall.colorExt(AppRole.textSecondary),
                  ),
          ),
        ],
      ),
    );
  }
}

Map<TypeGift, _GiftHeaderConfig> get _config => {
  TypeGift.lucky: _GiftHeaderConfig(
    image: GiftAssets.luckyImage,
    text: GiftStrings.luckyHeaderText,
  ),
};

_GiftHeaderConfig? _fromSlot(PlaceEntry? h) => h == null
    ? null
    : _GiftHeaderConfig(
        image: h.get<String>('image') ?? '',
        text: h.get<String>('text') ?? '');

/// The banner a feature filled for the gift category [type] in the `gift.category_header` place, or null.
PlaceEntry? giftCategoryHeaderFor(String type) => Places.entry('gift.category_header', type);

class _GiftHeaderConfig {
  final String image;
  final String text;

  const _GiftHeaderConfig({
    required this.image,
    required this.text,
  });
}

class HighlightNumberText extends StatelessWidget {
  final String text;
  final String highlight;
  final TextStyle normalStyle;
  final TextStyle highlightStyle;

  const HighlightNumberText({
    super.key,
    required this.text,
    required this.highlight,
    required this.normalStyle,
    required this.highlightStyle,
  });

  @override
  Widget build(BuildContext context) {
    if (!text.contains(highlight)) {
      return TextWidget(text, style: normalStyle);
    }

    final parts = text.split(highlight);

    return RichText(
      text: TextSpan(
        children: [
          TextSpan(text: parts[0], style: normalStyle),
          TextSpan(text: highlight, style: highlightStyle),
          TextSpan(text: parts[1], style: normalStyle),
        ],
      ),
    );
  }
}
