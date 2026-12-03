import 'package:general/src/core/index.dart';
import 'package:general/src/features/mall/mall_strings.dart';

/// The text of the badge on a product that needs a VIP level, or null when it needs none. [vipLevel] is the server's `vip_level`
/// (the level a purchase needs; 0 = open to everyone). The wording is the store's own text, in the language of the app.
String? storeVipBadgeText(int vipLevel) =>
    vipLevel > 0 ? MallStrings.vipBadge.tr(namedArgs: {'level': '$vipLevel'}) : null;

/// The «VIP n» badge of a store card: a gold pill with a crown, so the buyer knows before buying that the product asks for a VIP level.
/// Draws nothing for a product that asks for none.
class StoreVipBadge extends StatelessWidget {
  const StoreVipBadge({required this.vipLevel, super.key});

  final int vipLevel;

  @override
  Widget build(BuildContext context) {
    final text = storeVipBadgeText(vipLevel);
    if (text == null) return const SizedBox.shrink();

    final ink = ColorManager.inkOn(AppRole.gold);
    return Container(
      padding: EdgeInsetsDirectional.symmetric(horizontal: AppSpace.sm.w, vertical: AppSpace.xs.h),
      decoration: BoxDecoration(
        gradient: LinearGradient(colors: [AppRole.gold, AppRole.goldDeep]),
        borderRadius: BorderRadius.circular(AppRadius.full),
        boxShadow: [BoxShadow(color: AppRole.shadow(0.18), blurRadius: 4, offset: const Offset(0, 1))],
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(Icons.workspace_premium_rounded, size: 14.w, color: ink),
          AppSpace.xs.wBox,
          Text(
            text,
            maxLines: 1,
            style: AppText.micro(context, color: ink).copyWith(fontWeight: FontWeight.w700, height: 1.1),
          ),
        ],
      ),
    );
  }
}
