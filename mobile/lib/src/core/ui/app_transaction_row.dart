import 'package:general/src/core/index.dart';

/// A movement in a history: a 44 picture (a payment method or an agency is a square, a person a circle), a title and a second line, the amount with its
/// sign and a state chip. A refused one is struck through. [AppListRow] cannot be this: its leading part is a 24 icon and it has no amount.
/// [amount] is the value as the server sent it (never a double); [sign] is "+", "-" or empty.
///
/// The amount comes first: the title and the second line are cut with an ellipsis before the figure is made smaller, and the figure never goes under 12.
/// When even 12 does not fit beside a readable title (72 wide), the amount drops to its own line under the title.
class AppTransactionRow extends StatelessWidget {
  const AppTransactionRow({
    super.key,
    required this.title,
    required this.amount,
    this.subtitle,
    this.image = '',
    this.person = false,
    this.leading,
    this.sign = '',
    this.gain = false,
    this.struck = false,
    this.unit,
    this.chip,
    this.onTap,
  });

  final String title;
  final String? subtitle;
  final Object? amount;

  /// A picture URL; empty draws the initials of [title].
  final String image;

  /// True for a person (circle); false for a method or an agency (square).
  final bool person;

  /// Replaces the picture; it is clipped to the same shape as the picture.
  final Widget? leading;
  final String sign;

  /// The amount is a credit: drawn in the accent text colour.
  final bool gain;

  /// Refused: the amount is struck through and quiet.
  final bool struck;

  /// The currency mark before the sign and the figure in reading order (right of them in Arabic, left in English), as in the balance card.
  final Widget? unit;
  final Widget? chip;
  final VoidCallback? onTap;

  static const double _picture = 44;
  static const double _minTitle = 72;
  static const double _amountSize = 15;
  static const double _amountMin = 12;
  static const double _unit = 16;

  /// The gap between the figure and the currency mark, in both reading directions.
  static const double _unitGap = 4;

  double _width(BuildContext context, String text, double size) {
    final painter = TextPainter(
      text: TextSpan(text: text, style: context.bodyMedium.size(size).w800),
      textDirection: TextDirection.ltr,
      textScaler: MediaQuery.textScalerOf(context),
      maxLines: 1,
    )..layout();
    final w = painter.width;
    painter.dispose();
    return w + (unit == null ? 0 : _unitGap + _unit.w);
  }

  Widget _figure(BuildContext context, String text) {
    final Color ink = struck ? AppRole.textSecondary : (gain ? AppRole.accentText : AppRole.textPrimary);
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        if (unit != null) ...[SizedBox(width: _unit.w, height: _unit.w, child: unit), const SizedBox(width: _unitGap)],
        Flexible(
          child: FittedBox(
            fit: BoxFit.scaleDown,
            alignment: AlignmentDirectional.centerStart,
            child: Text(
              text,
              key: const ValueKey('app_tx_amount'),
              maxLines: 1,
              softWrap: false,
              textDirection: TextDirection.ltr,
              style: context.bodyMedium.size(_amountSize).w800.colorExt(ink).copyWith(decoration: struck ? TextDecoration.lineThrough : null, decorationColor: ink),
            ),
          ),
        ),
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    final String text = '$sign${AppNum.adaptive(amount)}';
    final double pic = _picture.w;
    final Widget image = leading != null
        ? SizedBox(width: pic, height: pic, child: ClipRRect(borderRadius: BorderRadius.circular(pic * AppRadius.entityRatio), child: leading))
        : person
            ? UserImage(imageSize: pic, image: this.image, displayName: title, boxFit: BoxFit.cover)
            : EntityImage(image: this.image, size: pic, name: title, boxFit: BoxFit.cover);
    return InkWell(
      onTap: onTap,
      child: Container(
        constraints: BoxConstraints(minHeight: 72.h),
        padding: EdgeInsetsDirectional.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.md.h),
        child: LayoutBuilder(
          builder: (context, box) {
            final double gap = AppSpace.md.w;
            final double space = box.maxWidth - pic - gap;
            final bool stacked = _width(context, text, _amountMin) > space - _minTitle.w - gap;
            final Widget titles = Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(title, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.bodyMedium.size(15).w700.colorExt(AppRole.textPrimary)),
                if (subtitle != null) Text(subtitle!, maxLines: 1, overflow: TextOverflow.ellipsis, style: AppText.preview(context)),
                if (stacked) ...[
                  AppSpace.xs.hBox,
                  _figure(context, text),
                  if (chip != null) ...[AppSpace.xs.hBox, chip!],
                ],
              ],
            );
            return Row(
              children: [
                image,
                SizedBox(width: gap),
                Expanded(child: titles),
                if (!stacked) ...[
                  SizedBox(width: gap),
                  ConstrainedBox(
                    constraints: BoxConstraints(maxWidth: space - _minTitle.w - gap),
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      crossAxisAlignment: CrossAxisAlignment.end,
                      children: [
                        _figure(context, text),
                        if (chip != null) ...[AppSpace.xs.hBox, chip!],
                      ],
                    ),
                  ),
                ],
              ],
            );
          },
        ),
      ),
    );
  }
}
