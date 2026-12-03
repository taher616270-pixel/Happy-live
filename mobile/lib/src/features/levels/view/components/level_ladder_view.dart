part of 'package:general/src/features/levels/view/level_page.dart';

/// One row of the table of level icons: the first column's text and the icon.
typedef LevelIconRow = ({String label, String badge});

/// The rows of the table for the answer of `levels/badges`: "1-10" and the icon of that range, or just "3" for a range of one level.
List<LevelIconRow> levelRangeRows(List<LevelBadgesEntity> ranges) => [
      for (final r in ranges) (label: r.minlevel == r.maxlevel ? '${r.minlevel}' : '${r.minlevel}-${r.maxlevel}', badge: r.badge ?? ''),
    ];

/// The page of one ladder: its card, what the ladder is, and the table of its level icons. The wealth, charm and charge tabs are
/// all this one widget, so they cannot drift apart in colour or layout. Every colour is a role of the theme (the card
/// is the accent, see [LevelCard]), so the page follows the light and the dark look like the rest of the app.
class LevelLadderView extends StatelessWidget {
  const LevelLadderView({
    super.key,
    required this.type,
    required this.titleKey,
    required this.descriptionKey,
    required this.body,
    required this.rows,
  });

  /// Which ladder the card reads, see [LevelCard.type].
  final String type;
  final String titleKey;

  /// The key of the heading, and the text under it (already translated).
  final String descriptionKey;
  final String body;
  final List<LevelIconRow> rows;

  @override
  Widget build(BuildContext context) {
    return SingleChildScrollView(
      child: Column(
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          LevelCard(type: type, titleKey: titleKey),
          Padding(
            padding: context.paddingAll(10),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                TextWidget(
                  descriptionKey.tr(),
                  isTranslate: false,
                  style: context.bodyMedium.colorExt(AppRole.textPrimary).size(15).w600,
                ),
                10.hBox,
                TextWidget(
                  body,
                  isTranslate: false,
                  style: context.bodyMedium.size(15).colorExt(AppRole.textSecondary),
                ),
              ],
            ),
          ),
          20.hBox,
          LevelIconsTable(rows: rows),
          20.hBox,
        ],
      ),
    );
  }
}

/// The table of level icons: a header row, then a row per range (or level) with its icon, striped in the theme's two surfaces.
class LevelIconsTable extends StatelessWidget {
  const LevelIconsTable({super.key, required this.rows});

  final List<LevelIconRow> rows;

  @override
  Widget build(BuildContext context) {
    final ink = AppRole.textPrimary;
    return AppCard(
      margin: context.paddingSymmetric(horizontal: 16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Container(
            padding: context.paddingSymmetric(vertical: 16),
            color: AppRole.surfaceSunken,
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceAround,
              children: [
                Text(LevelsStrings.theLevel.tr(), style: context.bodyMedium.w600.colorExt(ink)),
                Text(LevelsStrings.icLevel.tr(), style: context.bodyMedium.w600.colorExt(ink)),
              ],
            ),
          ),
          for (final (index, row) in rows.indexed)
            Container(
              padding: context.paddingSymmetric(vertical: 12, horizontal: 20),
              color: index.isEven ? AppRole.surface : AppRole.surfaceSunken,
              child: Row(
                mainAxisAlignment: MainAxisAlignment.spaceAround,
                children: [
                  Text(row.label, style: context.bodyMedium.copyWith(color: ink, fontSize: 16)),
                  ImageViewWidget(
                    url: row.badge,
                    width: 70.w,
                    height: 25.h,
                    boxFit: BoxFit.contain,
                  ),
                ],
              ),
            ),
        ],
      ),
    );
  }
}
