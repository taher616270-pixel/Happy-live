import 'package:general/src/core/index.dart';

class RefreshScreen extends StatelessWidget {
  const RefreshScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: ColorManager.scaffoldBg,
      body: SafeArea(
        child: AppErrorView(
          message: StringManager.connectionProblemHint.tr(),
          onRetry: () => Navigator.pushNamedAndRemoveUntil(
            context,
            Routes.splash,
            (route) => false,
          ),
        ),
      ),
    );
  }
}
