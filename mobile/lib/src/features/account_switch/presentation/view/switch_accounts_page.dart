import 'package:general/src/features/account_switch/account_switch_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/account_switch/presentation/bloc/switch_accounts_bloc.dart';
import 'package:general/src/features/account_switch/presentation/view/add_account_sheet.dart';

/// The accounts the user linked, with a switch on tap and a clear "Add another
/// account" button on top. An account is linked only by adding it: signing in to
/// it from here (any login method the app offers), never by sharing a device.
class SwitchAccountsPage extends StatelessWidget {
  const SwitchAccountsPage({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBarWidget(title: AccountSwitchStrings.switchAccountsTitle.tr()),
      body: BlocConsumer<SwitchAccountsBloc, SwitchAccountsState>(
        bloc: di<SwitchAccountsBloc>(),
        listenWhen: (prev, curr) =>
            prev.addState != curr.addState || prev.switchState != curr.switchState,
        listener: (context, state) {
          if (state.addState == RequestState.error ||
              state.switchState == RequestState.error) {
            AppToast.error(context, state.message);
          }
          if (state.addState == RequestState.loaded) {
            AppToast.success(context, AccountSwitchStrings.accountAdded.tr());
          }
        },
        builder: (context, state) {
          return AppAsyncView(
            reqState: state.listState,
            title: '',
            subTitle: '',
            onTap: () =>
                di<SwitchAccountsBloc>().add(const FetchMyAccountsEvent()),
            child: ListView(
              padding: context.paddingAll(16),
              children: [
                TextWidget(
                  AccountSwitchStrings.addAccountIntro.tr(),
                  style: context.bodySmall.colorExt(ColorManager.secondaryText),
                ),
                12.hBox,
                AppButton.styled(
                  key: const Key('switch_accounts.add'),
                  title: AccountSwitchStrings.addAnotherAccount.tr(),
                  isLoading: state.addState == RequestState.loading,
                  onPressed: () => showAddAccountSheet(context),
                ),
                if (state.accounts != null) ...[
                  24.hBox,
                  TextWidget(
                    AccountSwitchStrings.currentAccountLabel.tr(),
                    style: context.bodySmall.colorExt(ColorManager.secondaryText),
                  ),
                  8.hBox,
                  AccountTile(
                    image: state.accounts!.current.image,
                    name: state.accounts!.current.name,
                  ),
                  20.hBox,
                  TextWidget(
                    AccountSwitchStrings.linkedAccounts.tr(),
                    style: context.bodySmall.colorExt(ColorManager.secondaryText),
                  ),
                  8.hBox,
                  if (state.accounts!.other.isEmpty)
                    Padding(
                      padding: context.paddingSymmetric(vertical: 16),
                      child: TextWidget(
                        AccountSwitchStrings.noLinkedAccountsYet.tr(),
                        textAlign: TextAlign.center,
                        style:
                            context.bodyMedium.colorExt(ColorManager.secondaryText),
                      ),
                    )
                  else
                    ...state.accounts!.other.map(
                      (account) => Padding(
                        padding: context.paddingOnly(bottom: 8),
                        child: AccountTile(
                          image: account.image,
                          name: account.name,
                          trailing: AppButton.styled(
                            title: AccountSwitchStrings.switchAccountAction.tr(),
                            isLoading: state.switchState == RequestState.loading,
                            width: 90.w,
                            height: 34.h,
                            onPressed: account.canSwitch && account.key.isNotEmpty
                                ? () => di<SwitchAccountsBloc>().add(
                                      SwitchToAccountEvent(
                                        context: context,
                                        account: account,
                                      ),
                                    )
                                : null,
                          ),
                        ),
                      ),
                    ),
                  16.hBox,
                  TextWidget(
                    AccountSwitchStrings.addAccountSingleDeviceNote.tr(),
                    style: context.bodySmall.colorExt(ColorManager.secondaryText),
                  ),
                ],
              ],
            ),
          );
        },
      ),
    );
  }
}

class AccountTile extends StatelessWidget {
  const AccountTile({super.key, required this.image, required this.name, this.trailing});

  final String image;
  final String name;
  final Widget? trailing;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: context.paddingAll(10),
      decoration: BoxDecoration(
        color: ColorManager.surfaceCardColor,
        borderRadius: 10.radius,
        border: Border.all(color: ColorManager.cardBorderColor),
      ),
      child: Row(
        children: [
          ImageViewWidget(
            url: image,
            width: 44.w,
            height: 44.h,
            radius: 22.r,
            boxFit: BoxFit.cover,
          ),
          10.wBox,
          Expanded(
            child: TextWidget(
              name,
              isTranslate: false,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: context.bodyMedium.w600.colorExt(ColorManager.textPrimary),
            ),
          ),
          if (trailing != null) trailing!,
        ],
      ),
    );
  }
}
