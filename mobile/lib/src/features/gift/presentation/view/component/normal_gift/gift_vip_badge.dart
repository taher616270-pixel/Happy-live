import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/domain/entities/gift_badge.dart';
import 'package:general/src/features/gift/presentation/view/component/normal_gift/gift_badge_label.dart';

/// The text of the badge on a gift that asks for a vip level, or null when it asks for none. The number is the level the server sends in
/// `vip_level`: the lowest vip level that may send the gift (the server opens it for that level and above).
String? giftVipBadgeText(int? vipLevel) =>
    vipLevel != null && vipLevel > 0 ? 'VIP $vipLevel' : null;

/// The small «VIP X» badge in the corner of a gift of the gifts box that needs a vip level; draws nothing for a gift that needs none.
class GiftVipBadge extends StatelessWidget {
  const GiftVipBadge({required this.vipLevel, super.key});

  final int? vipLevel;

  @override
  Widget build(BuildContext context) {
    final text = giftVipBadgeText(vipLevel);
    if (text == null) return const SizedBox.shrink();

    return Container(
      padding: EdgeInsets.symmetric(horizontal: AppSpace.xs.w),
      decoration: BoxDecoration(
        color: AppRole.gold,
        borderRadius: BorderRadius.circular(AppSpace.xs.r),
      ),
      child: Text(
        text,
        maxLines: 1,
        style: AppText.micro(context, color: AppRole.shadow(0.87)).copyWith(height: 1.1),
      ),
    );
  }
}

/// Two badges at most on a gift card: «VIP n» first (when the gift asks for a level and is not a bag item), then ONE event badge; when the
/// gift has more events than fit, a small «+n» chip says how many are left out. Without a VIP badge two events fit.
const int giftBadgeSlots = 2;

/// The badges in the top corner of a gift card: «VIP n» first, then the badges features put on it (an event's name), at most
/// [giftBadgeSlots] and a «+n» chip for the rest. They stack down the corner, away from the price at the bottom, and the whole strip is
/// no wider than the card.
class GiftBadgeStrip extends StatelessWidget {
  const GiftBadgeStrip({required this.vipLevel, required this.badges, super.key});

  final int? vipLevel;
  final List<GiftBadge> badges;

  @override
  Widget build(BuildContext context) {
    final vip = giftVipBadgeText(vipLevel);
    if (vip == null && badges.isEmpty) return const SizedBox.shrink();

    final freeSlots = giftBadgeSlots - (vip != null ? 1 : 0);
    final shown = badges.take(freeSlots).toList();
    final hidden = badges.length - shown.length;

    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (vip != null) GiftVipBadge(vipLevel: vipLevel),
        for (final badge in shown)
          Padding(
            padding: EdgeInsets.only(top: AppSpace.xs.h),
            child: GiftEventBadge(badge: badge),
          ),
        if (hidden > 0)
          Padding(
            padding: EdgeInsets.only(top: AppSpace.xs.h),
            child: GiftEventBadge(badge: GiftBadge(text: '+$hidden'), key: const ValueKey('gift_badge_more')),
          ),
      ],
    );
  }
}

/// The place a feature fills to style the badges of its event: an entry whose id is the event key and whose data `color` is a `#RRGGBB`
/// text. The gifts know no event by name; with no entry the badge keeps the colour the server sent, else the accent.
const String giftBadgeStylePlace = 'gift.badge_style';

/// The colour a badge is drawn on: the style its event registered, else the colour the badge came with, else the accent.
Color giftBadgeFill(GiftBadge badge) {
  final event = badge.event;
  final styled = event == null ? null : Methods.safeHexColor(Places.entry(giftBadgeStylePlace, event)?.get<String>('color'));

  return styled ?? Methods.safeHexColor(badge.color) ?? AppRole.accent;
}

/// The ink of a badge text on [fill]: the light or the dark ink of the kit, whichever reads better on it (a mid colour such as a pink
/// reads better with the dark one although it is "dark" by brightness).
Color giftBadgeInk(Color fill) {
  double contrast(Color ink) {
    final a = fill.computeLuminance() + 0.05;
    final b = ink.computeLuminance() + 0.05;
    return a > b ? a / b : b / a;
  }

  final light = AppRole.onDark;
  final dark = AppRole.shadow(0.87);

  return contrast(light) >= contrast(dark) ? light : dark;
}

/// One badge a feature put on a gift: its text on its colour (its event's registered style, else its own colour, else the accent), with its icon before the text.
class GiftEventBadge extends StatelessWidget {
  const GiftEventBadge({required this.badge, super.key});

  final GiftBadge badge;

  @override
  Widget build(BuildContext context) {
    final fill = giftBadgeFill(badge);
    final ink = giftBadgeInk(fill);

    return Container(
      constraints: BoxConstraints(maxWidth: 62.w),
      padding: EdgeInsets.symmetric(horizontal: AppSpace.xs.w),
      decoration: BoxDecoration(
        color: fill,
        // a thin edge from the kit so the badge shows on a dark card as well as on a light one
        border: Border.all(color: AppRole.borderStrong),
        borderRadius: BorderRadius.circular(AppSpace.xs.r),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          if (badge.icon != null) ...[
            Image.network(badge.icon!, width: 10.w, height: 10.w, errorBuilder: (_, __, ___) => const SizedBox.shrink()),
            SizedBox(width: AppSpace.xs.w),
          ],
          Flexible(
            child: GiftBadgeLabel(text: badge.text, style: AppText.micro(context, color: ink).copyWith(height: 1.1)),
          ),
        ],
      ),
    );
  }
}
