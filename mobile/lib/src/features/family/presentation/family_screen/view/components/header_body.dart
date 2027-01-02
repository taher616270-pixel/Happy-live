part of '../family_screen.dart';

/// The picture, the name and the ID; and, only when the panel has family levels defined, the level row under them.
class _HeaderBody extends StatelessWidget {
  const _HeaderBody({
    required this.familyEntity,
    required this.exitFamilyBloc,
    required this.familyId,
    required this.showFamilyBloc,
  });

  final String familyId;
  final ShowFamilyEntity? familyEntity;
  final ShowFamilyBloc showFamilyBloc;
  final ExitFamilyBloc exitFamilyBloc;

  @override
  Widget build(BuildContext context) {
    final level = familyEntity?.familyLevelEntity;
    final bool hasLevels = _levelsDefined(level);
    return Padding(
      padding: context.paddingOnly(start: AppSpace.sm, end: AppSpace.sm, top: AppSpace.sm),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Padding(
            padding: context.paddingSymmetric(horizontal: AppSpace.sm),
            child: Row(
              children: [
                ImageViewWidget(
                  url: familyEntity?.img ?? '',
                  displayName: familyEntity?.name ?? '',
                  height: 90.w,
                  width: 90.w,
                  radius: 150.r,
                ),
                AppSpace.sm.wBox,
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      FittedBox(
                        child: Text(
                          familyEntity?.name ?? "",
                          style: context.bodyMedium.w600
                              .colorExt(ColorManager.textPrimary),
                          overflow: TextOverflow.ellipsis,
                        ),
                      ),
                      AppSpace.sm.hBox,
                      Row(
                        children: [
                          PublicIdView(value: '${familyEntity?.id ?? 0}', copyable: false, mainAxisAlignment: MainAxisAlignment.start, textStyle: AppText.micro(context, color: ColorManager.textPrimary.withValues(alpha: 0.7))),
                          AppSpace.xs.wBox,
                          ImageWidget(
                            height: 13.h,
                            width: 13.w,
                            image: FamilyAssets.copyFamily1,
                            color: AppRole.textPrimary,
                          ),
                          if (hasLevels) ...[
                            AppSpace.sm.wBox,
                            PlaceView('levels.badge', args: {'image': level?.levelImage ?? ''}),
                          ],
                        ],
                      ),
                      if (hasLevels) ...[
                        AppSpace.sm.hBox,
                        _LevelRow(level: level!),
                      ],
                    ],
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

/// Levels are defined on the panel when the family stands on one or has one to reach; with none defined the server sends a name-less level.
bool _levelsDefined(FamilyLevelEntity? level) => level != null && ((level.levelName ?? '').isNotEmpty || (level.nextName ?? '').isNotEmpty);

/// The flame, the points counter ("0 / 500", Latin digits, left to right), the bar and the one sentence. The top level has no next: the points alone and a full bar.
class _LevelRow extends StatelessWidget {
  const _LevelRow({required this.level});

  final FamilyLevelEntity level;

  @override
  Widget build(BuildContext context) {
    final bool top = level.isLastLevel == true && (level.levelName ?? '').isNotEmpty;
    final int points = level.familyExp ?? 0;
    final String counter = top ? '$points' : '$points / ${level.nextExp ?? 0}';
    final bool hasCurrent = (level.levelName ?? '').isNotEmpty;
    final bool hasNext = (level.nextName ?? '').isNotEmpty;
    // an empty name drops its part of the sentence, so no "Current level: ." is ever drawn
    final String line = top
        ? FamilyStrings.levelTop.tr()
        : !hasCurrent
            ? FamilyStrings.levelFirst.tr(namedArgs: {'next': _isolated(level.nextName)})
            : !hasNext
                ? FamilyStrings.levelCurrentOnly.tr(namedArgs: {'current': _isolated(level.levelName)})
                : FamilyStrings.levelProgress.tr(namedArgs: {'current': _isolated(level.levelName), 'next': _isolated(level.nextName)});
    return Column(
      key: const ValueKey('family_level_row'),
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          children: [
            Icon(Icons.local_fire_department, size: 16.h, color: AppRole.accentText),
            AppSpace.xs.wBox,
            Directionality(
              textDirection: TextDirection.ltr,
              // read once, by the bar below
              child: ExcludeSemantics(child: Text(counter, key: const ValueKey('family_level_counter'), style: AppText.title(context))),
            ),
          ],
        ),
        AppSpace.sm.hBox,
        Semantics(
          label: counter,
          excludeSemantics: true,
          child: AppProgress.linear(
            key: const ValueKey('family_level_bar'),
            value: top ? 1.0 : (level.per ?? 0.0),
            height: 6,
            backgroundColor: AppRole.surfaceSunken,
          ),
        ),
        AppSpace.sm.hBox,
        // at most two lines, cut with an ellipsis, never wider than the card
        Text(line, key: const ValueKey('family_level_line'), maxLines: 2, overflow: TextOverflow.ellipsis, style: AppText.caption(context, color: ColorManager.textPrimary)),
      ],
    );
  }
}

/// A level name is the panel's own text and may run the other way from the sentence it sits in; the isolate keeps the
/// sentence in the reader's order whatever the name is written in.
String _isolated(String? name) => (name ?? '').isEmpty ? '' : '\u2068$name\u2069';
