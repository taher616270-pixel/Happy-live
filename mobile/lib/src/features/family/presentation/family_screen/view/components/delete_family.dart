import 'package:general/src/features/family/family_strings.dart';
import 'package:general/src/features/family/family_assets.dart';
import '../../../../../../core/index.dart';
import '../../../../family.dart';

class DeleteScreen extends StatelessWidget {
  final String familyId ;
  const DeleteScreen({
    required this.familyId,

    super.key});

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<DeleteFamilyBloc, DeleteFamilyState>(
      bloc: di<DeleteFamilyBloc>(),
      buildWhen: (prev, curr) => false,
      builder: (context, state) {
        return AppScaffold(
          title: FamilyStrings.deleteFamily.tr(),
          body: Column(
            mainAxisAlignment: MainAxisAlignment.spaceEvenly,
            children: [
              Image.asset(
                FamilyAssets.emptyFamily,
                width: MediaQuery.of(context).size.width,
                height: 400.h,
                color: AppRole.danger,
              ),
              SizedBox(
                width: 269.w,
                child: Text(
                  FamilyStrings.areYouSureDeleteFamily.tr(),
                  maxLines: 3,
                  textAlign: TextAlign.center,
                  style: AppText.heading(context, color: AppRole.dangerText),
                ),
              ),
              AppSpace.section.hBox,
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceAround,
                children: [
                  AppButton.styled(
                    onPressed: () {
                      di<DeleteFamilyBloc>()
                          .add( DeleteFamilyEvent(id: familyId.toString()));
                    },
                    title: StringManager.yes.tr(),
                    backgroundColor: AppRole.danger,
                    width: 150.w,
                    height: 50.h,
                    radius: 4,
                    borderColor: AppRole.textPrimary,
                  ),
                  AppButton.styled(
                    onPressed: () {
                      Navigator.pop(context);
                    },
                    title: StringManager.no.tr(),
                    backgroundColor: ColorManager.transparent,
                    width: 150.w,
                    height: 50.h,
                    radius: 4,
                    borderColor: AppRole.textPrimary,
                    titleColor: AppRole.textPrimary,
                  ),
                ],
              ),
            ],
          ),
        );
      },
    );
  }
}
