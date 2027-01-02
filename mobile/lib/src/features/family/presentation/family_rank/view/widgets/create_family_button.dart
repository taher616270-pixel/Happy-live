import 'package:general/src/features/family/family_user_fields.dart';
import 'package:general/src/features/family/family_strings.dart';
import '../../../../../../core/index.dart';

class CreateFamilyButton extends StatelessWidget {
  final String title;
  final VoidCallback onTap;
  const CreateFamilyButton({super.key, required this.title, required this.onTap});

  @override
  Widget build(BuildContext context) {
    return AppButton.styled(
      onPressed: onTap,
      title: MyDataModel.getInstance().hasFamily
          ? FamilyStrings.myFamily.tr()
          : title,
      height: 50.h,
      radius: 25.r,
      width: 280.w,
      backgroundColor: ColorManager.primary,
      
      titleColor: AppRole.onAccent,
    );
  }
}
