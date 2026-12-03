part of '../edit_profile_screen.dart';

class EditInfoScreen extends StatelessWidget {
  const EditInfoScreen({super.key, required this.params});

  final EditProfileParameter params;

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<EditInformationBloc, EditInformationState>(
      bloc: di<EditInformationBloc>(),
      buildWhen:
          (prev, curr) =>
              prev.formKey != curr.formKey ||
              prev.name != curr.name ||
              prev.bio != curr.bio ||
              prev.isSaveButtonActive != curr.isSaveButtonActive,
      builder: (context, state) {
        return Container(
          padding: EdgeInsets.only(left: AppSpace.lg.w, right: AppSpace.lg.w, top: AppSpace.lg.h),
          decoration: BoxDecoration(
            color: ColorManager.surfaceCardColor,
            borderRadius: BorderRadius.vertical(
              top: Radius.circular(AppRadius.lg.sp),
            ),
          ),
          child: Form(
            key: state.formKey,
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Expanded(
                      child: TextWidget(
                        params.isUsername
                            ? ProfileStrings.changeTheUsername.tr()
                            : ProfileStrings.editPersonalizedSignature.tr(),
                        style: context.bodyMedium.bold.size(18),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                      ),
                    ),
                    GestureDetector(
                      onTap: () => Navigator.pop(context),
                      child: Container(
                        decoration: BoxDecoration(
                          color: AppRole.surfaceSunken,
                          borderRadius: 5.radius,
                        ),
                        height: 25,
                        width: 25,
                        child: Icon(
                          Icons.close,
                          color: AppRole.textSecondary,
                        ),
                      ),
                    ),
                  ],
                ),
                10.hBox,
                TextWidget(
                  params.isUsername
                      ? ProfileStrings.editName.tr()
                      : ProfileStrings.editBio.tr(),
                  style: context.bodyMedium.bold
                      .size(14)
                      .colorExt(AppRole.textSecondary),
                ),
                Form(
                  key: key,
                  child: AppTextField.styled(
                    '', // params.isUsername
                    onChanged: (text) {
                      di<EditInformationBloc>().add(
                        ActiveSaveButtonEvent(isUserName: params.isUsername),
                      );
                    },
                    maxLines: params.isUsername ? 1 : 2,
                    maxLength: params.isUsername ? 30 : 200,
                    showMaxLength: true,
                    minLines: 1,
                    contentPadding: EdgeInsets.zero,
                    border: const UnderlineInputBorder(),
                    enabledBorder: UnderlineInputBorder(
                      borderSide: BorderSide(
                        color: AppRole.actionInk,
                        width: 1,
                      ),
                    ),
                    errorBorder: UnderlineInputBorder(
                      borderSide: BorderSide(
                        color: AppRole.actionInk,
                        width: 1,
                      ),
                    ),
                    focusedErrorBorder: UnderlineInputBorder(
                      borderSide: BorderSide(
                        color: AppRole.actionInk,
                        width: 1,
                      ),
                    ),
                    focusedBorder: UnderlineInputBorder(
                      borderSide: BorderSide(
                        color: AppRole.actionInk,
                        width: 1,
                      ),
                    ),
                    controller: params.isUsername ? state.name : state.bio,
                    validator: (value) {
                      if (value == null || value.isEmpty == true) {
                        return StringManager.requiredField.tr();
                      } else {
                        return null;
                      }
                    },
                    hintStyle: context.bodyMedium.w400.colorExt(
                      ColorManager.secondaryText,
                    ),
                    textColor: ColorManager.textPrimary,
                    fillColor: ColorManager.surfaceCardColor,
                  ),
                ),
                20.hBox,
                Align(
                  alignment: Alignment.bottomRight,
                  child: AbsorbPointer(
                    absorbing: state.isSaveButtonActive == true ? false : true,
                    child: GestureDetector(
                      onTap: () {
                        if (state.formKey.currentState?.validate() == false) {
                          return;
                        } else {
                          di<EditInformationBloc>().add(
                            const EditInformationEvent(),
                          );
                          Navigator.pop(context);
                        }
                      },
                      child: Container(
                        decoration: BoxDecoration(
                          shape: BoxShape.circle,
                          color:
                              state.isSaveButtonActive
                                  ? ColorManager.primary
                                  : AppRole.surfaceSunken,
                        ),
                        padding: context.paddingAll(12),
                        child: Icon(
                          Icons.check,
                          color: AppRole.onAccent,
                          size: 28.0,
                        ),
                      ),
                    ),
                  ),
                ),
                16.hBox,
              ],
            ),
          ),
        );
      },
    );
  }
}
