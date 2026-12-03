import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/data/model/gift_supporter.dart';

class SupporterPodiumCard extends StatelessWidget {
  final GiftSupporter? userTopEntity;
  final String frameImage;

  final bool? isUpper;

  const SupporterPodiumCard({
    this.userTopEntity,
    required this.frameImage,
    this.isUpper,
    super.key,
  });

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        GestureDetector(
          onTap: () {
            if (userTopEntity != null && userTopEntity!.id != 0) {
              Methods().userProfileNavigator(
                context: context,
                userId: '${userTopEntity?.id}',
              );
            }
          },
          child: UserImage(
            image: '${userTopEntity?.image}',
            displayName: userTopEntity?.name ?? '',
            overlay: frameImage,
            imageSize: 75.w,
            overlaySize: 125.w,
            isAsset: true,
            boxFit: BoxFit.cover,
          ),
        ),
        SizedBox(
          width: 104.w,

          child: IntrinsicHeight(
            child: SizedBox(
              width: 120.w,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.center,
                children: [
                  AppSpace.md.hBox,
                  Flexible(
                    child: TextWidget(
                      userTopEntity?.name ?? '',
                      style: context.bodyMedium.colorExt(ColorManager.textPrimary).size(14),
                      maxLines: 1,
                      textAlign: TextAlign.center,
                      overflow: TextOverflow.ellipsis,
                    ),
                  ),
                  AppSpace.xs.hBox,
                  if ((userTopEntity?.total ?? '') != '')
                    Row(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        TextWidget(
                          userTopEntity?.total ?? '0',
                          style: context.bodyMedium
                              .colorExt(AppRole.orange),
                          maxLines: 1,
                          textAlign: TextAlign.center,
                          overflow: TextOverflow.ellipsis,
                        ),
                        AppSpace.xs.wBox,
                        PlaceWidget('wallet.coin_icon', args: {'height': 20.h, 'width': 20.w, 'fallbackKind': 'coinsVip'})
                      ],
                    ),
                ],
              ),
            ),
          ),
        ),
      ],
    );
  }
}
