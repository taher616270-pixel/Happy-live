import 'package:general/src/features/family/family_user_fields.dart';
import 'package:general/src/features/family/family_strings.dart';
import 'package:general/src/features/family/family_assets.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/family/presentation/family_member/view/widgets/family_member_action_picker.dart';
import 'package:general/src/core/base/place_view.dart';
import '../../../../domain/entities/family_member_entity.dart';

/// The `vip.badge` place args of a member's VIP plate: the icon the user wears and its height, never a width, so the plate is fitted in the
/// shape the server sent (`vip_aspect`, width / height) and not stretched; without a shape the badge draws its own. Null for a member who
/// wears no icon (or a server without the store).
Map<String, Object?>? familyVipBadgeArgs(MemberFamilyEntity member, {double height = 15}) {
  if (member.vipImage.isEmpty) return null;
  return {
    'image': member.vipImage,
    'height': height,
    if (member.vipAspect != null) 'aspect': member.vipAspect,
  };
}

class FamilyMember extends StatelessWidget {
  final MemberFamilyEntity memebr;
  final int index;

  const FamilyMember({
    super.key,
    required this.memebr,
    required this.index,
  });

  @override
  Widget build(BuildContext context) {
    final String type = index == 0
        ? FamilyStrings.owner.tr()
        : memebr.isFamilyAdmin
            ? FamilyStrings.admin.tr()
            : FamilyStrings.member.tr();
    final bool isMyFamily =
        MyDataModel.getInstance().familyId.toString() == memebr.familyId;
    return InkWell(
      highlightColor: ColorManager.transparent,
      overlayColor: WidgetStateColor.transparent,
      onLongPress: () {
        if (isMyFamily && !(index == 0)) {
          showFamilyMemberActionPicker(
              familyId: (memebr.familyId).toString(),
              userId: (memebr.id).toString(),
              context: context,
              familyStatus: memebr.familyStatus,
              amIAnAdmin: memebr.isFamilyAdmin,
              amITheOwner: index == 0);
        }
      },
      child: Container(
        padding: context.paddingOnly(start: AppSpace.sm, end: AppSpace.sm, top: AppSpace.xs, bottom: AppSpace.lg),
        margin: context.paddingOnly(bottom: AppSpace.lg),
        decoration: BoxDecoration(
          color: ColorManager.transparent,
          borderRadius: BorderRadius.circular(AppRadius.sm.r),
          border: Border.all(width: 1, color: ColorManager.cardBorderColor),
        ),
        child: Row(
          children: [
            (index == 0)
                ? Image.asset(
                    FamilyAssets.coin1,
                    scale: 10,
                  )
                : (index == 1)
                    ? Image.asset(
                        FamilyAssets.coin2,
                        scale: 10,
                      )
                    : (index == 1)
                        ? Image.asset(
                            FamilyAssets.coin3,
                            scale: 10,
                          )
                        : TextWidget('$index'),
            AppSpace.xs.wBox,
            SizedBox(
              child: InkWell(
                onTap: () {
                  Methods().userProfileNavigator(
                    context: context,
                    userId: '${memebr.id}',
                  );
                },
                child: Stack(
                  clipBehavior: Clip.none,
                  alignment: Alignment.bottomCenter,
                  children: [
                    SizedBox(
                      child: UserImage(
                        image: memebr.image,
                        displayName: memebr.name,
                        imageSize: 50.w,
                        overlaySize: 55.w,
                        border: Border.all(
                          color: ColorManager.primary,
                          width: 2,
                        ),
                        isAsset: true,
                        borderRadius: BorderRadius.circular(AppRadius.full),
                      ),
                    ),
                    Positioned(
                      bottom: -10,
                      child: Container(
                        padding: context.paddingAll(AppSpace.xs),
                        decoration: BoxDecoration(
                          color: ColorManager.primary,
                          borderRadius: BorderRadius.circular(AppRadius.sm.r),
                        ),
                        child: Center(
                          child: TextWidget(
                            type,
                            style: AppText.micro(context, color: ColorManager.textPrimary),
                          ),
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
            AppSpace.sm.wBox,
            Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  memebr.name,
                  style: context.bodyLarge.w500,
                ),
                AppSpace.sm.hBox,
                Row(
                  children: [
                    if (familyVipBadgeArgs(memebr) case final args?) PlaceView('vip.badge', args: args),
                  ],
                )
              ],
            ),
            const Spacer(),
          ],
        ),
      ),
    );
  }
}
