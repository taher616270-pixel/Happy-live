import 'package:general/src/core/index.dart';

class ProfileCard extends StatelessWidget {
  final Widget child;

  const ProfileCard({super.key, required this.child});

  @override
  Widget build(BuildContext context) {
    return AppCard(
      padding: context.paddingSymmetric(vertical: 6),
      child: child,
    );
  }
}
