
part of 'package:general/src/features/family/presentation/create_family/view/create_family_intro.dart';

class CreateFamilyBody extends StatelessWidget {
  const CreateFamilyBody({super.key});

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        SizedBox(
          width: ScreenUtil().screenWidth,
          height: 120.h,
          child: Padding(
            padding: context.paddingAll(AppSpace.sm),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                TextWidget(
                  FamilyStrings.createFamily.tr(),
                  style: context.bodyLarge.bold.colorExt(AppRole.textPrimary),
                ),
                TextWidget(
                  FamilyStrings.createFamilyBody.tr(),
                  style: context.bodyLarge.w400.colorExt(AppRole.textSecondary),
                ),
              ],
            ),
          ),
        ),
        Expanded(
          child: Container(
            width: ScreenUtil().screenWidth,
            padding: context.paddingAll(AppSpace.sm),
            decoration: BoxDecoration(
              color: ColorManager.surfaceCardColor,
              borderRadius: BorderRadius.only(
                topLeft: Radius.circular(AppRadius.sheet.r),
                topRight: Radius.circular(AppRadius.sheet.r),
              ),
            ),
            child: Column(
              children: [
                Container(
                  width: 125.w,
                  height: 125.w,
                  decoration: BoxDecoration(shape: BoxShape.circle, color: AppRole.accentSoft),
                  child: Icon(Icons.groups_rounded, size: 64.w, color: AppRole.accentText),
                ),
                AppSpace.sm.hBox,
                AppSpace.xl.hBox,
                CreateFamilyButton(
                  title: FamilyStrings.nextSteps.tr(),
                  onTap: () {
                    Navigator.pushNamed(
                      context,
                      FamilyRoutes.createFamilyScreen,
                    );
                  },
                ),
              ],
            ),
          ),
        )
      ],
    );
  }
}
