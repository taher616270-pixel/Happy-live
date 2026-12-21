part of '../account_setting_page.dart';

/// How many sign-in icons the "link" row carries at its end; the rest are in its sheet.
const int _linkRowIcons = 4;

/// What the screen shows of one [AccountBindEntry] given what the server said about the account (null while it has not answered):
/// an entry whose [AccountBindEntry.type] the server does not list as open is closed and is not shown.
bool accountBindShows(AccountBindEntry entry, AccountLinks? links) {
  final type = entry.type;
  if (links != null && type != null && !links.isOpen(type)) return false;
  return entry.availableWhen?.call(links) ?? true;
}

bool accountBindIsBound(AccountBindEntry entry, AccountLinks? links) {
  final type = entry.type;
  return links != null && type != null ? links.isBound(type) : entry.isBound();
}

/// The one icon of an entry: its Material icon, else its own logo file, else a generic link; never a row without one.
class AccountBindIcon extends StatelessWidget {
  const AccountBindIcon(this.entry, {super.key, this.size = AppSize.icon});

  final AccountBindEntry entry;
  final double size;

  @override
  Widget build(BuildContext context) {
    final side = size.w;
    final icon = entry.icon;
    if (icon != null) return Icon(icon, size: side, color: ColorManager.iconColor);
    if (entry.iconAsset.isEmpty) return Icon(Icons.link_rounded, size: side, color: ColorManager.iconColor);
    if (!entry.plateOnDark || !AppThemeMode.isDark) return _logo(side);
    return Container(
      width: side,
      height: side,
      alignment: Alignment.center,
      decoration: BoxDecoration(color: PanelColors.of(Brightness.light).card, shape: BoxShape.circle),
      child: _logo(side * _plateLogoShare),
    );
  }

  Widget _logo(double side) => ImageWidget(
        image: entry.iconAsset,
        width: side,
        height: side,
        color: entry.tintIcon ? ColorManager.iconColor : null,
      );
}

/// The share of the disc a logo takes when it sits on one.
const double _plateLogoShare = 0.72;

/// The rows of the sign-in card: the actions on the sign-ins the account has (change the password, change the number), then
/// ONE "link" row that carries the icons of the sign-ins still free to link and opens all of them in a sheet.
List<Widget> accountBindRows(
  BuildContext context, {
  required List<AccountBindEntry> entries,
  required AccountLinks? links,
  required String? linkTitleKey,
  required Future<void> Function(AccountBindEntry entry) onRun,
}) {
  final shown = entries.where((e) => accountBindShows(e, links)).toList();
  final actions = shown.where((e) => e.isAction);
  final free = shown.where((e) => !e.isAction && !accountBindIsBound(e, links)).toList();
  return [
    for (final entry in actions)
      AppListRow(
        key: ValueKey('account_bind_${entry.id}'),
        leading: AccountBindIcon(entry),
        title: entry.titleKey.tr(),
        subtitle: entry.subtitleFor?.call(links),
        onTap: () => onRun(entry),
      ),
    if (free.isNotEmpty && linkTitleKey != null)
      AppListRow(
        key: const ValueKey('account_link_row'),
        icon: Icons.add_link_rounded,
        title: linkTitleKey.tr(),
        trailing: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            for (final entry in free.take(_linkRowIcons))
              Padding(
                padding: EdgeInsetsDirectional.only(end: AppSpace.sm.w),
                child: AccountBindIcon(entry, size: AppSize.iconSm),
              ),
          ],
        ),
        onTap: () => _showLinkSheet(context, linkTitleKey, free, links, onRun),
      ),
  ];
}

void _showLinkSheet(
  BuildContext context,
  String titleKey,
  List<AccountBindEntry> free,
  AccountLinks? links,
  Future<void> Function(AccountBindEntry entry) onRun,
) {
  showAppBottomSheet<void>(
    context,
    title: titleKey.tr(),
    child: Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        for (final entry in free)
          Builder(
            builder: (sheetContext) => AppListRow(
              key: ValueKey('account_link_${entry.id}'),
              leading: AccountBindIcon(entry),
              title: entry.titleKey.tr(),
              subtitle: entry.subtitleFor?.call(links),
              onTap: () {
                Navigator.of(sheetContext).pop();
                onRun(entry);
              },
            ),
          ),
        AppSpace.md.hBox,
      ],
    ),
  );
}

/// A row of the "your account is linked to" card while the server has not answered: the same padding and height as a real
/// row, so the card does not jump when the lines arrive.
class AccountSkeletonRow extends StatelessWidget {
  const AccountSkeletonRow({super.key});

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsetsDirectional.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.md.h),
      child: ConstrainedBox(
        constraints: BoxConstraints(minHeight: AppSize.rowMin.h),
        child: Row(
          children: [
            SizedBox(
              width: AppSize.icon.w,
              child: const AppSkeleton.circle(size: AppSize.icon),
            ),
            SizedBox(width: AppSpace.md.w),
            const Expanded(child: AppSkeleton(height: AppSpace.lg)),
          ],
        ),
      ),
    );
  }
}
