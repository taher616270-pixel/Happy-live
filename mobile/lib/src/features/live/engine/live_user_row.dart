import 'package:general/src/components/id_look/decorated_id_view.dart';
import 'package:general/src/components/id_look/id_look_entity.dart';
import 'package:flutter/cupertino.dart';
import 'package:general/src/components/person_look/plate_image.dart';
import 'package:general/src/components/utd_stream/male_female_icon.dart';
import 'package:general/src/components/person_look/name_plate.dart';

import 'package:general/src/core/index.dart';

/// One person as a row of the broadcast's lists (the mention sheet).
class LiveUserRow extends StatelessWidget {
  final String image;
  final String id;
  final String frame;
  final String frameType;
  final String name;
  final String vip;
  final String senderImage;
  final String receiverImage;
  final int gender;
  final int age;
  final String uid;
  final String idImage;
  final num? specialId;
  final Color coloredName;
  final ImageColorEntity? imageColorEntity;
  final Widget? actionButton;
  final bool? canClick;
  final TextStyle? textStyle;
  final EdgeInsetsGeometry? padding;

  const LiveUserRow({
    super.key,
    required this.image,
    required this.id,
    required this.frame,
    required this.frameType,
    required this.name,
    required this.vip,
    required this.senderImage,
    required this.receiverImage,
    required this.gender,
    required this.age,
    required this.uid,
    required this.coloredName,
    this.actionButton,
    this.canClick,
    this.padding,
    this.textStyle,
    required this.imageColorEntity,
    required this.idImage,
    required this.specialId,
  });

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: padding ?? context.paddingSymmetric(vertical: AppSpace.md, horizontal: AppSpace.xs),
      decoration: BoxDecoration(
        color: ColorManager.transparent,
        borderRadius: BorderRadius.circular(AppRadius.sm.r),
      ),
      child: Row(
        children: [
          GestureDetector(
            onTap: () {
              if (id != '-1' && (canClick ?? true)) {
                Methods().userProfileNavigator(
                  context: context,
                  userId: id,
                  extras: const {'from_room': true},
                );
              }
            },
            child: UserImage(
              image: image,
              displayName: name,
              imageSize: 50.sp,
              overlay: frame,
              overlayType: frameType,
              overlaySize: 70.sp,
            ),
          ),
          AppSpace.md.wBox,
          Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  GestureDetector(
                    onTap: () {
                      if (id != '-1' && (canClick ?? true)) {
                        Methods().userProfileNavigator(
                          context: context,
                          userId: id,
                        );
                      }
                    },
                    child: GradientNameText(
                      width: 150.w,
                      shimmer: coloredName != AppRole.textPrimary,
                      text: name.sanitizedForDisplay,
                      color: coloredName,
                      mainAxisAlignment: MainAxisAlignment.start,
                      textAlign: TextAlign.center,
                      textStyle: textStyle ??
                          AppText.preview(context, color: coloredName),
                    ),
                  ),
                  AppSpace.xs.wBox,
                  if (age != 0)
                    MaleFemaleIcon(
                      maleOrFeamle: gender,
                      age: age,
                    ),
                ],
              ),
              AppSpace.xs.hBox,
              Row(
                children: [
                  DecoratedIdView(value: uid, color: imageColorEntity?.color, animation: imageColorEntity?.animation, copyable: false != false, textStyle: AppText.micro(context, color: AppRole.textPrimary.withValues(alpha: 0.5)), plainColor: AppRole.textPrimary.withValues(alpha: 0.5), mainAxisAlignment: MainAxisAlignment.start),
                  AppSpace.xs.wBox,
                  if (vip != "")
                    NamePlate(
                      image: vip,
                      width: 30.w,
                      height: 18.h,
                    ),
                  AppSpace.xs.wBox,
                  PlateImage(
                    width: 35.w,
                    height: 15.h,
                    image: senderImage,
                  ),
                  AppSpace.xs.wBox,
                  PlateImage(
                    width: 35.w,
                    height: 15.h,
                    image: receiverImage,
                  ),
                ],
              ),
            ],
          ),
          if (actionButton != null) const Spacer(),
          actionButton ?? const SizedBox(),
        ],
      ),
    );
  }
}
