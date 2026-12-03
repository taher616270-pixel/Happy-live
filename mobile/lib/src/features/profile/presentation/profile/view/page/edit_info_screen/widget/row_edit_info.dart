part of '../edit_profile_screen.dart';

/// One field row of the edit screen: the label, the current value (or a flag) at the end, a chevron.
class _RowEditInfo extends StatelessWidget {
  const _RowEditInfo({
    required this.title,
    required this.subtitle,
    this.onTap,
    this.isFlagIcon = false,
  });

  final VoidCallback? onTap;
  final String subtitle;
  final String title;
  final bool isFlagIcon;

  @override
  Widget build(BuildContext context) {
    return AppListRow(
      title: subtitle,
      value: isFlagIcon ? null : title,
      // title carries the ISO code (preferred) or a flag URL.
      trailing:
          isFlagIcon
              ? userFlag(
                context,
                iso: title.length <= 3 ? title : null,
                photo: title.length > 3 ? title : null,
                height: 24.0,
                width: 24.0,
              )
              : null,
      onTap: onTap,
    );
  }
}
