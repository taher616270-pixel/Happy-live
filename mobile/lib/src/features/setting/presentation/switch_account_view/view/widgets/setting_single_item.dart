part of 'package:general/src/features/setting/presentation/settings_screen.dart';

class SettingSingleItem extends StatelessWidget {
  const SettingSingleItem({
    super.key,
    required this.title,
    required this.onTap,
    required this.icon,
    this.subtitle,
    this.isLogOut,
    this.trailing,
  });

  final String title;

  /// A line under the title, already translated.
  final String? subtitle;
  final VoidCallback onTap;
  final IconData icon;
  final bool? isLogOut;

  /// Shown before the chevron.
  final Widget? trailing;

  @override
  Widget build(BuildContext context) {
    return AppListRow(
      title: title.tr(),
      subtitle: subtitle,
      icon: icon,
      onTap: onTap,
      trailing: trailing,
      danger: isLogOut ?? false,
    );
  }
}
