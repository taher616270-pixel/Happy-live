import 'package:general/src/core/index.dart';

import 'package:general/src/features/gift/data/model/gift_supporter.dart';

class SupporterRow extends StatelessWidget {
  final GiftSupporter? userTopEntity;
  final void Function()? onTap;
  final int index;
  final bool? isSender;
  const SupporterRow({
    this.onTap,
    required this.userTopEntity,
    super.key,
    required this.index,
    required this.isSender,
  });

  @override
  Widget build(BuildContext context) {
    return InkWell(
      borderRadius: AppRadius.sm.radius,
      onTap: onTap ??
          () {
            Methods().userProfileNavigator(
              context: context,
              userId: '${userTopEntity?.id}',
            );
          },
      child: Container(
        padding: context.paddingSymmetric(horizontal: AppSpace.md, vertical: AppSpace.md),
        margin: context.paddingOnly(
          bottom: 6.0,
        ),
        decoration: BoxDecoration(
            borderRadius: AppRadius.sm.radius),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.center,
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            TextWidget(
              '$index',
              style:
                  context.bodyLarge.size(12).w700.colorExt(ColorManager.secondaryText),
            ),
            AppSpace.md.wBox,
            UserImage(
              boxFit: BoxFit.cover,
              image: userTopEntity?.image ?? "",
              displayName: userTopEntity?.name ?? '',
              imageSize: 50,
              borderRadius: AppRadius.full.radius,
            ),
            AppSpace.lg.wBox,
            Expanded(
              child: IntrinsicHeight(
                child: Row(
                  children: [
                    SizedBox(
                      width: 150.w,
                      child: TextWidget(
                        userTopEntity?.name ?? "",
                        style: context.bodyMedium.size(14),
                        overflow: TextOverflow.ellipsis,
                        maxLines: 1,
                      ),
                    ),
                  ],
                ),
              ),
            ),
            AppSpace.xs.wBox,
            TextWidget(
              '${userTopEntity?.total ?? 0}',
              style: context.bodyMedium.colorExt(AppRole.orange),
              maxLines: 1,
              textAlign: TextAlign.center,
              overflow: TextOverflow.ellipsis,
            ),
            AppSpace.xs.wBox,
            PlaceWidget('wallet.coin_icon', args: {'size': 19.h, 'fallbackKind': 'coinsVip'}),
          ],
        ),
      ),
    );
  }
}
