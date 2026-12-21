import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/domain/entities/email_auth_params.dart';

/// The frame every email screen shares: back bar, title, subtitle, then the form.
class EmailAuthScaffold extends StatelessWidget {
  const EmailAuthScaffold({
    super.key,
    required this.title,
    this.subtitle,
    required this.children,
  });

  final String title;
  final String? subtitle;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      body: SafeArea(
        child: SingleChildScrollView(
          padding: context.paddingSymmetric(horizontal: 20),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              AppSpace.md.hBox,
              Image.asset(
                AssetsManager.logo,
                fit: BoxFit.contain,
                width: MediaQuery.of(context).size.width * 0.230,
              ),
              AppSpace.md.hBox,
              TextWidget(title, style: context.bodyLarge.size(25).w600),
              if (subtitle != null) ...[
                AppSpace.xs.hBox,
                TextWidget(
                  subtitle!,
                  style: context.bodyLarge
                      .size(16)
                      .colorExt(ColorManager.textPrimary),
                ),
              ],
              AppSpace.xxxl.hBox,
              ...children,
            ],
          ),
        ),
      ),
    );
  }
}

/// A labelled underline field, in the look of the phone sign-in fields.
class EmailAuthField extends StatefulWidget {
  const EmailAuthField({
    super.key,
    required this.label,
    required this.controller,
    this.isPassword = false,
    this.keyboardType = TextInputType.text,
    this.validator,
    this.maxLength,
    this.inputFormatters,
    this.textInputAction,
    this.onSubmitted,
  });

  final String label;
  final TextEditingController controller;
  final bool isPassword;
  final TextInputType keyboardType;
  final String? Function(String?)? validator;
  final int? maxLength;
  final List<TextInputFormatter>? inputFormatters;
  final TextInputAction? textInputAction;
  final void Function(String?)? onSubmitted;

  @override
  State<EmailAuthField> createState() => _EmailAuthFieldState();
}

class _EmailAuthFieldState extends State<EmailAuthField> {
  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        AppTextField(
          label: widget.label,
          controller: widget.controller,
          keyboardType: widget.keyboardType,
          isPassword: widget.isPassword,
          maxLength: widget.maxLength,
          inputFormatters: widget.inputFormatters,
          textInputAction: widget.textInputAction,
          onSubmitted: widget.onSubmitted == null
              ? null
              : (v) => widget.onSubmitted!(v),
          validator: widget.validator,
        ),
        AppSpace.xl.hBox,
      ],
    );
  }
}

class EmailAuthButton extends StatelessWidget {
  const EmailAuthButton({
    super.key,
    required this.title,
    required this.onPressed,
    this.isLoading = false,
  });

  final String title;
  final VoidCallback onPressed;
  final bool isLoading;

  @override
  Widget build(BuildContext context) {
    return Align(
      child: AppButton(
        label: title,
        onPressed: isLoading ? null : onPressed,
        isLoading: isLoading,
        expand: false,
      ),
    );
  }
}

/// A quiet link under the form.
class EmailAuthLink extends StatelessWidget {
  const EmailAuthLink({super.key, required this.text, required this.onTap});

  final String text;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return AppButton(
      label: text,
      variant: AppButtonVariant.ghost,
      size: AppButtonSize.sm,
      expand: false,
      onPressed: onTap,
    );
  }
}

String? validateEmailField(String? value) {
  if (value == null || value.trim().isEmpty) {
    return StringManager.requiredField.tr();
  }
  if (!isPlainEmail(value)) return StringManager.invalidEmail.tr();
  return null;
}

String? validateNewPasswordField(String? value) {
  if (value == null || value.isEmpty) return StringManager.requiredField.tr();
  if (value.length < minEmailPasswordLength) {
    return StringManager.passwordMin8.tr();
  }
  return null;
}

String? validateCodeField(String? value) {
  if (value == null || value.trim().isEmpty) {
    return StringManager.requiredField.tr();
  }
  if (!RegExp(r'^\d{6}$').hasMatch(value.trim())) {
    return StringManager.enterSixDigitCode.tr();
  }
  return null;
}
