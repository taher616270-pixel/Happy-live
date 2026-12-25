import 'package:general/src/core/index.dart';
import 'package:general/src/core/services/firebase_config_store.dart';
import 'package:general/src/features/auth/data/model/login_result_model.dart';
import 'package:general/src/features/auth/presentation/email/bloc/email_auth_bloc.dart';
import 'package:general/src/features/auth/presentation/email/email_session.dart';
import 'package:general/src/features/auth/presentation/email/view/email_auth_widgets.dart';
import 'package:general/src/features/auth/presentation/email/view/email_verify_page.dart';

/// Sign-up: email and a password of 8 or more, then the code that was mailed.
class EmailRegisterPage extends StatefulWidget {
  const EmailRegisterPage({super.key});

  @override
  State<EmailRegisterPage> createState() => _EmailRegisterPageState();
}

class _EmailRegisterPageState extends State<EmailRegisterPage> {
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
    context.read<EmailAuthBloc>().add(EmailRegisterSubmitted(
        email: _email.text, password: _password.text));
  }

  /// The password goes to the next screen in the route, in memory only.
  void _openVerify(BuildContext context) {
    context.pushNamedRoute(
      Routes.emailVerify,
      arguments:
          EmailVerifyArgs(email: _email.text.trim(), password: _password.text),
    );
  }

  @override
  Widget build(BuildContext context) {
    return BlocConsumer<EmailAuthBloc, EmailAuthState>(
      listener: (context, state) {
        if (state.requestState == RequestState.error &&
            (state.step == EmailAuthStep.register ||
                state.step == EmailAuthStep.login)) {
          AppToast.error(context, state.message.tr());
        } else if (state.requestState == RequestState.error &&
            state.step == EmailAuthStep.probe) {
          // The sign-in was refused: the account waits for its code.
          _openVerify(context);
        } else if (state.succeeded(EmailAuthStep.register)) {
          final config = FirebaseConfigStore.instance;
          if (!config.emailRegisterVerificationKnown) {
            // An older server that does not say whether a code is coming: if it
            // let the account in, do not leave the user on a code screen that
            // will never get a mail.
            context.read<EmailAuthBloc>().add(EmailLoginProbeSubmitted(
                email: _email.text, password: _password.text));
          } else if (config.emailRegisterVerification) {
            _openVerify(context);
          } else {
            // No code to confirm: the account exists, sign in with it.
            context.read<EmailAuthBloc>().add(EmailLoginSubmitted(
                email: _email.text, password: _password.text));
          }
        } else if (state.succeeded(EmailAuthStep.login) ||
            state.succeeded(EmailAuthStep.probe)) {
          final session = state.session;
          if (session == null) {
            AppToast.error(context, StringManager.wrongEmailOrPassword.tr());
            return;
          }
          // A sign-up: the account was created a moment ago, so it always fills its profile in first
          // (the server's sign-in after the sign-up reports it as no longer first).
          emailSessionOpener(
            context,
            LoginResultModel(
                id: session.id, isFirst: true, authToken: session.authToken),
          ).catchError((Object _) {
            if (context.mounted) {
              AppToast.error(
                  context, StringManager.wrongEmailOrPassword.tr());
            }
          });
        }
      },
      builder: (context, state) => EmailAuthScaffold(
        title: StringManager.createAccount.tr(),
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
                  validator: validateNewPasswordField,
                ),
              ],
            ),
          ),
          AppSpace.xl.hBox,
          EmailAuthButton(
            title: StringManager.signUp.tr(),
            isLoading: state.isLoading,
            onPressed: _submit,
          ),
          AppSpace.xl.hBox,
          Center(
            child: EmailAuthLink(
              text: StringManager.loginPrompt.tr(),
              onTap: () => context.pushReplacementNamedRoute(Routes.emailLogin),
            ),
          ),
          AppSpace.xl.hBox,
        ],
      ),
    );
  }
}
