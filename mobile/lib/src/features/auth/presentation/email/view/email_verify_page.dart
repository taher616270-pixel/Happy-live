import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/presentation/email/bloc/email_auth_bloc.dart';
import 'package:general/src/features/auth/presentation/email/email_session.dart';
import 'package:general/src/features/auth/presentation/email/view/email_auth_widgets.dart';

/// What the sign-up screen hands over. [password] is the one the user typed
/// there: the confirm request sends it back, and it is kept nowhere else (it is
/// never written to the device).
class EmailVerifyArgs {
  const EmailVerifyArgs({required this.email, required this.password});

  final String email;
  final String password;
}

/// Sign-up, step two: the code that arrived in the mailbox.
class EmailVerifyPage extends StatefulWidget {
  const EmailVerifyPage({super.key, required this.args});

  final EmailVerifyArgs args;

  @override
  State<EmailVerifyPage> createState() => _EmailVerifyPageState();
}

class _EmailVerifyPageState extends State<EmailVerifyPage> {
  final _formKey = GlobalKey<FormState>();
  final _code = TextEditingController();

  @override
  void dispose() {
    _code.dispose();
    super.dispose();
  }

  void _submit() {
    if (_formKey.currentState?.validate() != true) return;
    context.read<EmailAuthBloc>().add(EmailVerifySubmitted(
          email: widget.args.email,
          code: _code.text,
          password: widget.args.password,
        ));
  }

  void _resend() {
    context.read<EmailAuthBloc>().add(EmailRegisterSubmitted(
        email: widget.args.email, password: widget.args.password));
  }

  @override
  Widget build(BuildContext context) {
    return BlocConsumer<EmailAuthBloc, EmailAuthState>(
      listener: (context, state) {
        if (state.requestState == RequestState.error &&
            (state.step == EmailAuthStep.verify ||
                state.step == EmailAuthStep.register)) {
          AppToast.error(context, state.message.tr());
        } else if (state.succeeded(EmailAuthStep.register)) {
          AppToast.success(context, StringManager.emailCodeSentTo
                .tr(namedArgs: {'email': widget.args.email}));
        } else if (state.succeeded(EmailAuthStep.verify) &&
            state.session != null) {
          emailSessionOpener(context, state.session!);
        }
      },
      builder: (context, state) => EmailAuthScaffold(
        title: StringManager.verifyYourEmail.tr(),
        subtitle: StringManager.emailCodeSentTo
            .tr(namedArgs: {'email': widget.args.email}),
        children: [
          Form(
            key: _formKey,
            child: EmailAuthField(
              label: StringManager.enterSixDigitCode.tr(),
              controller: _code,
              keyboardType: TextInputType.number,
              maxLength: 6,
              inputFormatters: [FilteringTextInputFormatter.digitsOnly],
              textInputAction: TextInputAction.done,
              onSubmitted: (_) => _submit(),
              validator: validateCodeField,
            ),
          ),
          EmailAuthButton(
            title: StringManager.next.tr(),
            isLoading: state.isLoading &&
                state.step == EmailAuthStep.verify,
            onPressed: _submit,
          ),
          AppSpace.xl.hBox,
          Center(
            child: EmailAuthLink(
              text: StringManager.resendCode.tr(),
              onTap: state.isLoading ? () {} : _resend,
            ),
          ),
          Center(
            child: EmailAuthLink(
              text: StringManager.login.tr(),
              onTap: () => Navigator.of(context).pushNamedAndRemoveUntil(
                  Routes.emailLogin, (route) => route.isFirst),
            ),
          ),
          AppSpace.xl.hBox,
        ],
      ),
    );
  }
}
