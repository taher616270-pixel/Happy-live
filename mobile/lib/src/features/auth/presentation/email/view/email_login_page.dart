import 'package:general/src/core/base/account_deleted.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/services/firebase_config_store.dart';
import 'package:general/src/features/auth/presentation/email/bloc/email_auth_bloc.dart';
import 'package:general/src/features/auth/presentation/email/email_session.dart';
import 'package:general/src/features/auth/presentation/email/view/email_auth_widgets.dart';

/// Sign in with email and password: the base's way in.
class EmailLoginPage extends StatefulWidget {
  const EmailLoginPage({super.key});

  @override
  State<EmailLoginPage> createState() => _EmailLoginPageState();
}

class _EmailLoginPageState extends State<EmailLoginPage> {
  final _formKey = GlobalKey<FormState>();
  final _email = TextEditingController();
  final _password = TextEditingController();

  @override
  void dispose() {
    _email.dispose();
    _password.dispose();
    super.dispose();
  }

  void _submit() {
    if (_formKey.currentState?.validate() != true) return;
    context.read<EmailAuthBloc>().add(EmailLoginSubmitted(
        email: _email.text, password: _password.text));
  }

  /// The account is deleted but can come back: ask, and on yes restore it and sign in with the same credentials.
  Future<void> _offerRestore(AccountDeletedNotice notice) async {
    final restore = await showAccountDeletedDialog(context, notice);
    if (!restore || !mounted) return;
    context.read<EmailAuthBloc>().add(EmailRestoreSubmitted(
        email: _email.text, password: _password.text));
  }

  @override
  Widget build(BuildContext context) {
    final config = FirebaseConfigStore.instance;
    return BlocConsumer<EmailAuthBloc, EmailAuthState>(
      listener: (context, state) {
        if (state.step != EmailAuthStep.login) return;
        if (state.requestState == RequestState.error) {
          final deleted = state.deletedAccount;
          if (deleted != null) {
            _offerRestore(deleted);
            return;
          }
          AppToast.error(context, state.message.tr());
        } else if (state.succeeded(EmailAuthStep.login)) {
          final session = state.session;
          if (session == null) {
            AppToast.error(context, StringManager.wrongEmailOrPassword.tr());
          } else {
            emailSessionOpener(context, session).catchError((Object _) {
              if (context.mounted) {
                AppToast.error(
                    context, StringManager.wrongEmailOrPassword.tr());
              }
            });
          }
        }
      },
      builder: (context, state) => EmailAuthScaffold(
        title: StringManager.signInWithEmail.tr(),
        children: [
          Form(
            key: _formKey,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                EmailAuthField(
                  label: StringManager.email.tr(),
                  controller: _email,
                  keyboardType: TextInputType.emailAddress,
                  textInputAction: TextInputAction.next,
                  validator: validateEmailField,
                ),
                EmailAuthField(
                  label: StringManager.password.tr(),
                  controller: _password,
                  isPassword: true,
                  textInputAction: TextInputAction.done,
                  onSubmitted: (_) => _submit(),
                  validator: (v) => (v == null || v.isEmpty)
                      ? StringManager.requiredField.tr()
                      : null,
                ),
              ],
            ),
          ),
          if (config.emailRecoveryEnabled)
            EmailAuthLink(
              text: StringManager.recoverPassword_.tr(),
              onTap: () => context.pushNamedRoute(Routes.emailForgot),
            ),
          AppSpace.xxxl.hBox,
          EmailAuthButton(
            title: StringManager.login.tr(),
            isLoading: state.isLoading,
            onPressed: _submit,
          ),
          if (config.emailRegisterEnabled) ...[
            AppSpace.xl.hBox,
            Center(
              child: EmailAuthLink(
                text: StringManager.signUpPrompt.tr(),
                onTap: () => context.pushReplacementNamedRoute(Routes.emailRegister),
              ),
            ),
          ],
          AppSpace.xl.hBox,
        ],
      ),
    );
  }
}
