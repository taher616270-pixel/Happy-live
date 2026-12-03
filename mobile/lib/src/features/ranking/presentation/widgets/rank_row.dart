import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/ranking/domain/entities/user_top_entity.dart';

import 'rank_standing_widget.dart';

/// One row of the sheet, from the fourth place down: the position, the person (the kit's avatar, with the name and badges beside it) and the standing at the end of the row.
/// The standing is laid out first at its own size and the person takes what is left, so the label never wraps and the name is what gives way.
class RankRow extends StatelessWidget {
  final UserTopEntity user;
  final int position;
  final Widget? unitIcon;

  const RankRow({
    super.key,
    required this.user,
    required this.position,
    this.unitIcon,
  });

  static const double height = 68;

  @override
  Widget build(BuildContext context) {
    final hasBadges = (user.receiverImage ?? '').isNotEmpty || (user.senderImage ?? '').isNotEmpty;
    return SizedBox(
      height: height,
      child: LayoutBuilder(
        builder:
            (context, box) => Row(
              children: [
                AppSpace.lg.wBox,
                SizedBox(
                  width: 28,
                  child: Center(
                    child: TextWidget(
                      '${user.standing.rank ?? position}',
                      isTranslate: false,
                      style: context.bodyMedium.bold
                          .size(15)
                          .colorExt(AppRole.textSecondary),
                    ),
                  ),
                ),
                AppSpace.sm.wBox,
                Expanded(
                  child: InkWell(
                    onTap:
                        () => Methods().userProfileNavigator(
                          context: context,
                          userId: '${user.userId}',
                        ),
                    child: Row(
                      children: [
                        UserImage(
                          image: user.avatar ?? '',
                          displayName: user.name ?? '',
                          imageSize: 48,
                          boxFit: BoxFit.cover,
                          borderRadius: AppRadius.full.radius,
                        ),
                        AppSpace.md.wBox,
                        Expanded(
                          child: Column(
                            mainAxisSize: MainAxisSize.min,
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              TextWidget(
                                user.name ?? '',
                                isTranslate: false,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: context.bodyMedium
                                    .size(15)
                                    .bold
                                    .colorExt(AppRole.textPrimary),
                              ),
                              if (hasBadges) ...[
                                AppSpace.xs.hBox,
                                SizedBox(
                                  height: 18,
                                  child: SingleChildScrollView(
                                    scrollDirection: Axis.horizontal,
                                    physics: const NeverScrollableScrollPhysics(),
                                    child: Row(
                                      children: [
                                        PlaceView(
                                          'levels.badge',
                                          args: {
                                            'image': user.receiverImage,
                                            'width': 27.0,
                                            'height': 18.0,
                                          },
                                        ),
                                        AppSpace.xs.wBox,
                                        PlaceView(
                                          'levels.badge',
                                          args: {
                                            'image': user.senderImage,
                                            'width': 27.0,
                                            'height': 18.0,
                                          },
                                        ),
                                      ],
                                    ),
                                  ),
                                ),
                              ],
                            ],
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
                AppSpace.sm.wBox,
                // The label takes its own size first, up to 62% of the row: the name is what gives way, and the label never wraps while the screen can hold it.
                ConstrainedBox(
                  constraints: BoxConstraints(maxWidth: box.maxWidth * 0.62),
                  child: RankStandingWidget(
                    standing: user.standing,
                    color: AppRole.textSecondary,
                    gapColor: AppRole.textPrimary,
                    textStyle: context.bodySmall.size(13),
                    unitIcon: unitIcon,
                    iconSize: 18,
                  ),
                ),
                AppSpace.lg.wBox,
              ],
            ),
      ),
    );
  }
}
