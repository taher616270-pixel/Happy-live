import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/presentation/email/bloc/email_auth_bloc.dart';
import 'package:general/src/features/auth/presentation/email/view/email_auth_widgets.dart';

/// Forgot password, step one: the email that should get the code.
class EmailForgotPage extends StatefulWidget {
  const EmailForgotPage({super.key});

  @override
  State<EmailForgotPage> createState() => _EmailForgotPageState();
}

class _EmailForgotPageState extends State<EmailForgotPage> {
  final _formKey = GlobalKey<FormState>();
  final _email = TextEditingController();

  @override
  void dispose() {
    _email.dispose();
    super.dispose();
  }

  void _submit() {
    if (_formKey.currentState?.validate() != true) return;
    context.read<EmailAuthBloc>().add(EmailForgotSubmitted(email: _email.text));
  }

  @override
  Widget build(BuildContext context) {
    return BlocConsumer<EmailAuthBloc, EmailAuthState>(
      listener: (context, state) {
        if (state.step != EmailAuthStep.forgot) return;
        if (state.requestState == RequestState.error) {
          AppToast.error(context, state.message.tr());
        } else if (state.succeeded(EmailAuthStep.forgot)) {
          context.pushNamedRoute(Routes.emailReset,
              arguments: _email.text.trim());
        }
      },
      builder: (context, state) => EmailAuthScaffold(
        title: StringManager.resetYourPassword.tr(),
        subtitle: StringManager.forgotEmailSubtitle.tr(),
        children: [
          Form(
            key: _formKey,
            child: EmailAuthField(
              label: StringManager.email.tr(),
              controller: _email,
              keyboardType: TextInputType.emailAddress,
              textInputAction: TextInputAction.done,
              onSubmitted: (_) => _submit(),
              validator: validateEmailField,
            ),
          ),
          EmailAuthButton(
            title: StringManager.sendCodeButton.tr(),
            isLoading: state.isLoading,
            onPressed: _submit,
          ),
          AppSpace.xl.hBox,
        ],
      ),
    );
  }
}
