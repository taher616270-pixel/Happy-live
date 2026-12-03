import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/account_switch/account_switch_strings.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/services/firebase_config_store.dart';
import 'package:general/src/features/account_switch/presentation/bloc/switch_accounts_bloc.dart';
import 'package:general/src/features/auth/domain/entities/email_auth_params.dart';
import 'package:general/src/features/auth/domain/use_cases/email_auth_use_cases.dart';

/// The place the login methods that can add an account fill: an entry's id is the login method's id and its `call` signs in with
/// `is_multi: true` (args: `context`), opening no session, and answers `{id, authToken, isFirst}` (empty: cancelled or failed).
const String addAccountSignInPlace = 'account.add_sign_in';

/// Opens the "add another account" sheet over the accounts page.
Future<void> showAddAccountSheet(BuildContext context) {
  return showModalBottomSheet<void>(
    context: context,
    isScrollControlled: true,
    backgroundColor: ColorManager.sheetBg,
    builder: (sheetContext) => Padding(
      padding: EdgeInsets.only(
        bottom: MediaQuery.of(sheetContext).viewInsets.bottom,
      ),
      child: const AddAccountSheet(),
    ),
  );
}

/// How to sign in to the account being added: the base's email form, then one
/// button for every login method that can add an account without opening a
/// session (`addAccountSignInPlace`). A method that is installed
/// later shows up here by itself. Whatever the way, the sheet ends with the
/// account's id and token handed to [SwitchAccountsBloc], and closes itself once
/// the account is linked.
class AddAccountSheet extends StatefulWidget {
  const AddAccountSheet({super.key});

  @override
  State<AddAccountSheet> createState() => _AddAccountSheetState();
}

class _AddAccountSheetState extends State<AddAccountSheet> {
  final _email = TextEditingController();
  final _password = TextEditingController();
  bool _signingIn = false;

  @override
  void dispose() {
    _email.dispose();
    _password.dispose();
    super.dispose();
  }

  void _link({required int id, required String authToken}) {
    di<SwitchAccountsBloc>().add(
      AddAccountEvent(accountId: id, authToken: authToken),
    );
  }

  Future<void> _signInWithEmail() async {
    final email = normalizeEmail(_email.text);
    final password = _password.text;
    if (_signingIn || !isPlainEmail(email) || password.isEmpty) return;
    setState(() => _signingIn = true);
    final result = await di<EmailLoginUC>()(
      EmailCredentials(email: email, password: password, isMulti: true),
    );
    if (!mounted) return;
    setState(() => _signingIn = false);
    result.fold(
      (failure) => AppToast.error(context, addAccountErrorMessage(failure)),
      (response) {
        final account = response.data;
        if (account == null || account.authToken.isEmpty) {
          AppToast.error(context, StringManager.someWrong.tr());
          return;
        }
        _link(id: account.id, authToken: account.authToken);
      },
    );
  }

  Future<void> _signInWithMethod(LoginMethodEntry method) async {
    final account = await Places.call(
      addAccountSignInPlace,
      {'context': context},
      id: method.id,
    );
    final id = account?['id'];
    final token = account?['authToken'];
    if (!mounted || id is! int || token is! String) return;
    _link(id: id, authToken: token);
  }

  @override
  Widget build(BuildContext context) {
    final methods = visibleLoginMethods()
        .where((m) => Places.entry(addAccountSignInPlace, m.id) != null)
        .toList(growable: false);
    // the email form follows the server's switch for email sign-in
    final emailOpen = FirebaseConfigStore.instance.emailAuthEnabled;
    return BlocListener<SwitchAccountsBloc, SwitchAccountsState>(
      bloc: di<SwitchAccountsBloc>(),
      listenWhen: (prev, curr) =>
          prev.addState != curr.addState &&
          curr.addState == RequestState.loaded,
      listener: (context, _) => Navigator.of(context).maybePop(),
      child: SingleChildScrollView(
        child: Padding(
          padding: context.paddingAll(20),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              TextWidget(
                AccountSwitchStrings.addAnotherAccount.tr(),
                style: context.bodyLarge.bold.colorExt(ColorManager.textPrimary),
              ),
              8.hBox,
              TextWidget(
                AccountSwitchStrings.addAccountSingleDeviceNote.tr(),
                style: context.bodySmall.colorExt(ColorManager.secondaryText),
              ),
              16.hBox,
              if (emailOpen) ...[
              TextField(
                key: const Key('add_account.email'),
                controller: _email,
                keyboardType: TextInputType.emailAddress,
                autocorrect: false,
                decoration: InputDecoration(labelText: StringManager.email.tr()),
              ),
              12.hBox,
              TextField(
                key: const Key('add_account.password'),
                controller: _password,
                obscureText: true,
                decoration:
                    InputDecoration(labelText: StringManager.password.tr()),
              ),
              16.hBox,
              BlocBuilder<SwitchAccountsBloc, SwitchAccountsState>(
                bloc: di<SwitchAccountsBloc>(),
                buildWhen: (prev, curr) => prev.addState != curr.addState,
                builder: (context, state) => AppButton.styled(
                  key: const Key('add_account.sign_in'),
                  title: AccountSwitchStrings.signIn.tr(),
                  isLoading:
                      _signingIn || state.addState == RequestState.loading,
                  onPressed: _signInWithEmail,
                ),
              ),
              ],
              if (methods.isNotEmpty) ...[
                16.hBox,
                if (emailOpen)
                TextWidget(
                  AccountSwitchStrings.orSignInWith.tr(),
                  textAlign: TextAlign.center,
                  style: context.bodySmall.colorExt(ColorManager.secondaryText),
                ),
                8.hBox,
                for (final method in methods)
                  Padding(
                    padding: context.paddingOnly(bottom: 8),
                    child: InkWell(
                      key: Key('add_account.method.${method.id}'),
                      borderRadius: 10.radius,
                      onTap: () => _signInWithMethod(method),
                      child: Container(
                        padding: context.paddingAll(12),
                        decoration: BoxDecoration(
                          color: ColorManager.surfaceCardColor,
                          borderRadius: 10.radius,
                          border: Border.all(color: ColorManager.cardBorderColor),
                        ),
                        child: Row(
                          children: [
                            ImageWidget(
                              image: method.iconAsset,
                              height: 24.h,
                              width: 24.w,
                              boxFit: BoxFit.contain,
                            ),
                            12.wBox,
                            Expanded(
                              child: TextWidget(
                                method.titleKey,
                                style: context.bodyMedium.w600
                                    .colorExt(ColorManager.textPrimary),
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                  ),
              ],
            ],
          ),
        ),
      ),
    );
  }
}

/// The toast text for a refused sign-in while adding an account. The server
/// answers 422 both for a wrong password and for the account already signed in
/// here, so the text covers both.
String addAccountErrorMessage(NetworkExceptions failure) {
  if (failure is ServiceUnavailable) {
    return StringManager.emailNotAvailableNow.tr();
  }
  if (failure is TooManyRequests) return StringManager.tooManyEmailAttempts.tr();
  if (failure is UnprocessableEntity) {
    return AccountSwitchStrings.addAccountWrongOrSame.tr();
  }
  return NetworkExceptions.getErrorMessage(failure);
}
