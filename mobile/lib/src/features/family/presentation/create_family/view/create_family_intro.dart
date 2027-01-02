import 'package:general/src/features/family/family_strings.dart';
import 'package:general/src/core/index.dart';

import '../../family_rank/view/widgets/create_family_button.dart';

import 'package:general/src/features/family/family_routes.dart';
part 'components/create_family_body.dart';

class CreateFamilyIntro extends StatelessWidget {
  const CreateFamilyIntro({super.key});

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      appBar: AppBarWidget(
        backgroundColor: ColorManager.transparent,
        title: FamilyStrings.family.tr(),
        titleStyle: context.bodyLarge.w600.colorExt(AppRole.textPrimary),
        iconColor: AppRole.textPrimary,
      ),
      body: const CreateFamilyBody(),
    );
  }
}
