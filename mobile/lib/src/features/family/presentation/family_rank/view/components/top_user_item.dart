import 'package:general/src/core/base/animated_asset_renderers.dart';
import 'package:general/src/features/family/domain/entities/family_rank_entity.dart';

import '../../../../../../core/index.dart';
import 'package:general/src/features/family/family_routes.dart';

/// The podium draws every place twice with the same geometry: the [art] layer (avatar, frame, rank badge) first and the [plate] layer
/// (name and score) over it, so a frame never covers the plate of the place next to it.
enum TopLayer { art, plate }

class TopUserItem extends StatelessWidget {
  final FamilyRankEntity? familyRankEntity;
  final String frameImage;
  final bool isUpper;
  final int rank;
  final TopLayer layer;

  const TopUserItem({
    this.familyRankEntity,
    required this.frameImage,
    required this.rank,
    required this.layer,
    this.isUpper = false,
    super.key,
  });

  String get _name => familyRankEntity?.name ?? '';

  @override
  Widget build(BuildContext context) {
    final frameHeight = isUpper ? 220.h : 180.0;
    final avatarSize = isUpper ? 75.h : 65.h;
    final hasData = familyRankEntity != null;
    return GestureDetector(
      onTap: () {
        if (hasData && familyRankEntity!.id != 0) {
          Navigator.pushNamed(
            context,
            FamilyRoutes.familyScreen,
            arguments: familyRankEntity!.id.toString(),
          );
        }
      },
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          layer == TopLayer.art
              ? _art(avatarSize, frameHeight, hasData)
              : SizedBox(width: avatarSize, height: avatarSize),
          SizedBox(height: AppSpace.md.h),
          Visibility(
            visible: layer == TopLayer.plate && hasData,
            maintainSize: true,
            maintainAnimation: true,
            maintainState: true,
            child: _plate(context),
          ),
        ],
      ),
    );
  }

  /// A place nobody holds shows its frame and badge faded, with no avatar.
  Widget _art(double avatarSize, double frameHeight, bool hasData) {
    return SizedBox(
      width: avatarSize,
      height: avatarSize,
      child: Stack(
        alignment: AlignmentDirectional.center,
        clipBehavior: Clip.none,
        children: [
          if (hasData)
            UserImage(
              image: '${familyRankEntity?.img}',
              displayName: _name,
              imageSize: avatarSize,
              overlaySize: 110.w,
              isAsset: true,
              boxFit: BoxFit.cover,
            ),
          // the frame of a place nobody holds is faded; its badge is not (white on the danger red must stay readable)
          Opacity(
            opacity: hasData ? 1 : 0.4,
            child: OverflowBox(
              maxWidth: isUpper ? 380.w : 200.w,
              maxHeight: frameHeight,
              child: AnimatedAsset.auto(
                assetPath: frameImage,
                height: frameHeight,
                width: isUpper ? 380.w : 200.w,
                fit: BoxFit.fill,
              ),
            ),
          ),
          // top corner: the frame writes its own "T1".."T3" at the foot of the ring
          PositionedDirectional(
            top: -AppSpace.sm.h,
            end: -AppSpace.md.w,
            child: SizedBox(
              key: const ValueKey('family_podium_badge'),
              width: 24.w,
              height: 24.w,
              child: FittedBox(child: AppCountDot(count: rank)),
            ),
          ),
        ],
      ),
    );
  }

  Widget _plate(BuildContext context) {
    return DecoratedBox(
      decoration: BoxDecoration(
        color: AppRole.fixedDarkSurface,
        borderRadius: BorderRadius.circular(AppRadius.sm.r),
        border: Border.all(color: AppRole.coverScrimBorder),
      ),
      child: Padding(
        padding: context.paddingSymmetric(
          horizontal: AppSpace.xs,
          vertical: AppSpace.xs,
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            SizedBox(
              width: 120.w,
              child: Center(
                child: Text(
                  _name,
                  key: layer == TopLayer.plate && familyRankEntity != null
                      ? const ValueKey('family_podium_name')
                      : null,
                  maxLines: 1,
                  softWrap: false,
                  overflow: TextOverflow.ellipsis,
                  textDirection: Bidi.detectRtlDirectionality(_name)
                      ? TextDirection.rtl
                      : TextDirection.ltr,
                  textAlign: TextAlign.center,
                  style: context.bodyMedium.w600.colorExt(AppRole.onDark),
                ),
              ),
            ),
            if ((familyRankEntity?.standing.scoreText ?? '').isNotEmpty)
              TextWidget(
                familyRankEntity!.standing.scoreText!,
                style: context.bodyMedium.w600.colorExt(AppRole.onDark),
              ),
          ],
        ),
      ),
    );
  }
}
