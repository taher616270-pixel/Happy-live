import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/presentation/email/bloc/email_auth_bloc.dart';
import 'package:general/src/features/auth/presentation/email/view/email_auth_widgets.dart';

/// Forgot password, step two: the code from the mailbox and the new password.
class EmailResetPage extends StatefulWidget {
  const EmailResetPage({super.key, required this.email});

  final String email;

  @override
  State<EmailResetPage> createState() => _EmailResetPageState();
}

class _EmailResetPageState extends State<EmailResetPage> {
  final _formKey = GlobalKey<FormState>();
  final _code = TextEditingController();
  final _password = TextEditingController();

  @override
  void dispose() {
    _code.dispose();
    _password.dispose();
    super.dispose();
  }

  void _submit() {
    if (_formKey.currentState?.validate() != true) return;
    context.read<EmailAuthBloc>().add(EmailResetSubmitted(
        email: widget.email, code: _code.text, password: _password.text));
  }

  @override
  Widget build(BuildContext context) {
    return BlocConsumer<EmailAuthBloc, EmailAuthState>(
      listener: (context, state) {
        if (state.step != EmailAuthStep.reset) return;
        if (state.requestState == RequestState.error) {
          AppToast.error(context, state.message.tr());
        } else if (state.succeeded(EmailAuthStep.reset)) {
          AppToast.success(context, StringManager.passwordChangedSignIn.tr());
          Navigator.of(context).pushNamedAndRemoveUntil(
              Routes.emailLogin, (route) => route.isFirst);
        }
      },
      builder: (context, state) => EmailAuthScaffold(
        title: StringManager.chooseNewPassword.tr(),
        subtitle: StringManager.emailCodeSentTo
            .tr(namedArgs: {'email': widget.email}),
        children: [
          Form(
            key: _formKey,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                EmailAuthField(
                  label: StringManager.enterSixDigitCode.tr(),
                  controller: _code,
                  keyboardType: TextInputType.number,
                  maxLength: 6,
                  inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                  textInputAction: TextInputAction.next,
                  validator: validateCodeField,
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
          EmailAuthButton(
            title: StringManager.next.tr(),
            isLoading: state.isLoading,
            onPressed: _submit,
          ),
          AppSpace.xl.hBox,
        ],
      ),
    );
  }
}
