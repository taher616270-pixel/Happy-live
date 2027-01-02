part of '../manger_family_page.dart';

class _FormWidget extends StatelessWidget {
  const _FormWidget({this.showFamilyEntity});

  final ShowFamilyEntity? showFamilyEntity;

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<ManagerFamilyBloc, ManagerFamilyStates>(
      bloc: di<ManagerFamilyBloc>(),
      buildWhen: (prev, curr) => prev.formKey != curr.formKey || prev.name != curr.name || prev.bio != curr.bio,
      builder: (context, state) {
        return Form(
          key: state.formKey,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              AppTextField.styled(

                enabledBorder: UnderlineInputBorder(
                  borderSide: BorderSide(color: AppRole.border),
                ),
                border: UnderlineInputBorder(
                  borderSide: BorderSide(color: AppRole.danger),
                ),
                focusedBorder: UnderlineInputBorder(
                  borderSide: BorderSide(color: ColorManager.primary),
                ),
                errorBorder: UnderlineInputBorder(
                  borderSide: BorderSide(color: AppRole.danger),
                ),
                FamilyStrings.enterFamilyName.tr(),
                controller: state.name,
                validator: (value) {
                  if (value == null || value.isEmpty) {
                    return FamilyStrings.fieldIsRequired.tr();
                  }  else if (value.length > 30) {
                    return FamilyStrings.familyNameTooLong.tr();
                  }
                  return null;
                },
                maxLines: 6,
                label: TextWidget(
                  FamilyStrings.familyName.tr(),
                  style: context.bodyLarge.colorExt(
                    ColorManager.secondaryText,
                  ),
                ),
                contentPadding: context.paddingOnly(
                  start: AppSpace.sm,
                  end: AppSpace.sm,
                  bottom: AppSpace.lg,
                  top: AppSpace.sm,
                ),
              ),
              AppSpace.sm.hBox,
              AppTextField.styled(
                FamilyStrings.familyDescription.tr(),
                enabledBorder: UnderlineInputBorder(
                  borderSide: BorderSide(color: AppRole.border),
                ),
                border: UnderlineInputBorder(
                  borderSide: BorderSide(color: AppRole.danger),
                ),
                focusedBorder: UnderlineInputBorder(
                  borderSide: BorderSide(color: ColorManager.primary),
                ),
                errorBorder: UnderlineInputBorder(
                  borderSide: BorderSide(color: AppRole.danger),
                ),
                
                 label: TextWidget(
                  FamilyStrings.pleaseEnterFamilyDescription.tr(),
                  style: context.bodyLarge.colorExt(
                    ColorManager.secondaryText,
                  ),
                ),
                controller: state.bio,
                maxLines: 6,
                validator: (value) {
                  if (value == null || value.isEmpty) {
                    return FamilyStrings.fieldIsRequired.tr();
                  } else if (value.length > 120) {
                    return FamilyStrings.familyDescriptionTooLong.tr();
                  }
                  return null;
                },
                hintStyle: context.bodyLarge.colorExt(
                  ColorManager.secondaryText,
                ),
                 contentPadding: context.paddingOnly(
                  start: AppSpace.sm,
                  end: AppSpace.sm,
                  bottom: AppSpace.lg,
                  top: AppSpace.sm,
                ),
              )
            ],
          ),
        );
      },
    );
  }
}
