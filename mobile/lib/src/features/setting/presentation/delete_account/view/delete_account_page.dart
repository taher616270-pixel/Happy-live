import 'package:general/src/core/services/auth_service.dart';
import 'package:general/src/features/setting/presentation/delete_account/bloc/delete_account_bloc.dart';
import '../../../../../core/index.dart';

class DeleteAccountPage extends StatefulWidget {
  const DeleteAccountPage({super.key});

  @override
  State<DeleteAccountPage> createState() => _DeleteAccountPageState();
}

class _DeleteAccountPageState extends State<DeleteAccountPage> {
  @override
  void initState() {
    super.initState();
    di<DeleteAccountBloc>().add(const LoadDeleteReasonsEvent());
  }

  @override
  Widget build(BuildContext context) {
    return BlocListener<DeleteAccountBloc, DeleteAccountState>(
      bloc: di<DeleteAccountBloc>(),
      listener: (context, state) {
        if (state.requestState.isLoaded) {
          AppToast.success(context, state.message);
          AuthService().clearToken();
          navKey.currentContext?.pushNamedAndRemoveUntil(Routes.welcome);
        } else if (state.requestState.isError) {
          AppToast.error(context, state.message);
        }
      },
      child: AppScaffold(
        title: StringManager.deleteAccount.tr(),
        body: SingleChildScrollView(
          physics: const AlwaysScrollableScrollPhysics(),
          child: Padding(
            padding: EdgeInsets.symmetric(horizontal: AppSpace.xl.w),
            child: Column(
              children: [
                AppSpace.section.hBox,
                Icon(Icons.error_outline, color: AppRole.danger, size: 80.w),
                AppSpace.md.hBox,
                TextWidget(
                  StringManager.deleteAccountWarning.tr(),
                  style: context.bodyMedium
                      .size(18)
                      .bold
                      .colorExt(AppRole.dangerText),
                  textAlign: TextAlign.center,
                ),
                AppSpace.md.hBox,
                TextWidget(
                  StringManager.deleteAccountConfirmation.tr(),
                  textAlign: TextAlign.center,
                  style: context.bodyMedium
                      .size(14)
                      .colorExt(ColorManager.textPrimary),
                ),
                AppSpace.xl.hBox,
                Container(
                  padding:  EdgeInsets.all(AppSpace.lg.w),
                  decoration: BoxDecoration(
                    color: AppRole.surfaceSunken,
                    borderRadius: BorderRadius.circular(AppRadius.md.r),
                  ),
                  child: TextWidget(
                    textAlign: TextAlign.center,
                    StringManager.deleteAccountDetails.tr(),
                    style: context.bodyMedium
                        .size(15)
                        .copyWith(height: 1.5)
                        .colorExt(ColorManager.textPrimary),
                  ),
                ),
                AppSpace.xl.hBox,
                // Reasons come from the panel, so a deployment that has not
                // configured any simply shows nothing here and can still delete.
                BlocBuilder<DeleteAccountBloc, DeleteAccountState>(
                  bloc: di<DeleteAccountBloc>(),
                  buildWhen: (prev, curr) =>
                      prev.reasons != curr.reasons ||
                      prev.selectedReasonId != curr.selectedReasonId,
                  builder: (context, state) {
                    if (state.reasons.isEmpty) return const SizedBox.shrink();
                    return Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        TextWidget(
                          StringManager.chooseDeletionReason.tr(),
                          style: context.bodyMedium.w500
                              .size(15)
                              .colorExt(ColorManager.textPrimary),
                        ),
                        AppSpace.sm.hBox,
                        ...state.reasons.map(
                          (reason) => AppRadioRow(
                            label: reason.title,
                            selected: state.selectedReasonId == reason.id,
                            onTap: () => di<DeleteAccountBloc>().add(
                                SelectDeleteReasonEvent(reasonId: reason.id)),
                          ),
                        ),
                      ],
                    );
                  },
                ),
                AppSpace.xl.hBox,
                BlocBuilder<DeleteAccountBloc, DeleteAccountState>(
                  bloc: di<DeleteAccountBloc>(),
                  buildWhen: (prev, curr) =>
                      prev.isActive != curr.isActive ||
                      prev.requestState != curr.requestState ||
                      prev.reasons != curr.reasons ||
                      prev.selectedReasonId != curr.selectedReasonId,
                  builder: (context, state) {
                    return Column(
                      children: [
                        AppCheckbox(
                          value: state.isActive,
                          onChanged: (value) => di<DeleteAccountBloc>()
                              .add(SelectToReadEvent(isActive: value)),
                          label: StringManager.readAndAcceptToDeleteAccount.tr(),
                        ),
                        AppSpace.hero.hBox,
                        AppButton(
                          label: StringManager.delete.tr(),
                          onPressed: () {
                            if (!state.isActive) {
                              AppToast.error(context, StringManager.pleaseAcceptYoDeletion.tr());
                            } else if (state.reasons.isNotEmpty &&
                                state.selectedReasonId == null) {
                              AppToast.error(context, StringManager
                                      .pleaseChooseDeletionReason
                                      .tr());
                            } else {
                              AppConfirmDialog.show(
                                context,
                                title: StringManager.deleteAccount.tr(),
                                body: StringManager.deleteDescribe.tr(),
                                danger: true,
                                onConfirm: () async {
                                  di<DeleteAccountBloc>()
                                      .add(const DeleteAccountEvent());
                                },
                              );
                            }
                          },
                          isLoading: state.requestState.isLoading,
                          variant: AppButtonVariant.danger,
                          expand: false,
                        ),
                      ],
                    );
                  },
                ),
                AppSpace.xl.hBox,
              ],
            ),
          ),
        ),
      ),
    );
  }
}
