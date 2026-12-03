import 'package:general/src/core/index.dart';

/// The age and sex badge of a profile: the number is dark on a light chip (it reads over a cover photo), the sex is a small mark
/// beside it. Colours are the kit's tokens, no saturated fill.
class ProfileGenderWidget extends StatelessWidget {
  final int age;
  final int gender;
  final int? widthSize;
  const ProfileGenderWidget(
      {super.key, required this.age, required this.gender, this.widthSize});

  @override
  Widget build(BuildContext context) {
    final chip = AppRole.onDark;
    return Container(
      padding: EdgeInsets.symmetric(horizontal: AppSpace.sm.w, vertical: AppSpace.xs.h),
      width: widthSize?.w,
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(AppRadius.full.r),
        color: chip.withValues(alpha: 0.94),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          Icon(
            gender == 1 ? Icons.male : Icons.female,
            color: ColorManager.tintedInk(ColorManager.inkOn(chip), gender == 1 ? AppRole.info : AppRole.accent, share: 1, over: [chip]),
            size: 14.r,
          ),
          // no date of birth known (no age) draws the mark alone
          if (age > 0) ...[
            AppSpace.xs.wBox,
            TextWidget(
              age.toString(),
              style: context.bodyMedium.size(12).w700.colorExt(ColorManager.inkOn(chip)),
            ),
          ],
        ],
      ),
    );
  }
}
