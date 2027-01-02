import 'package:general/src/core/index.dart';
import 'package:general/src/features/family/family_routes.dart';
import 'package:general/src/features/family/family_slots.dart';
import 'package:general/src/features/family/family_strings.dart';

/// The family's card under the identity row of the small profile sheet: the family's picture (a rounded square: an entity's picture is
/// square, only a person's is round), its name, and under them the background of the level the family is on (a picture the admin sets
/// per level). Nothing at all (not even the gap above it) for a user who is in no family.
///
/// It asks nothing: the sheet's one extra-profile answer carries `family_data` (with the level's `level_bg`), and the sheet hands it over in
/// `subject.extras` under `family_data`. A subject without it has no family to draw.
class FamilyIdentityCard extends StatelessWidget {
  const FamilyIdentityCard({required this.family, required this.size, super.key});

  final FamilyBrief family;
  final IdentityCardSize size;

  @override
  Widget build(BuildContext context) {
    final radius = BorderRadius.circular(AppRadius.md.r);
    final face = AppSize.avatarLg.h;
    return Padding(
      padding: EdgeInsets.only(top: AppSpace.lg.h),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        mainAxisSize: MainAxisSize.min,
        children: [
          if (size.title) ...[
            Padding(
              padding: EdgeInsets.symmetric(horizontal: AppSpace.sm.w),
              child: Text(FamilyStrings.family.tr(), style: AppText.title(context)),
            ),
            AppSpace.xs.hBox,
          ],
          GestureDetector(
            key: const ValueKey('family_identity_card'),
            behavior: HitTestBehavior.opaque,
            onTap: () => Navigator.pushNamed(context, FamilyRoutes.familyScreen, arguments: '${family.id}'),
            child: Padding(
              padding: EdgeInsets.symmetric(horizontal: AppSpace.sm.w),
              child: ClipRRect(
                borderRadius: radius,
                child: SizedBox(
                  height: size.height.h,
                  width: double.infinity,
                  child: Stack(
                    fit: StackFit.expand,
                    children: [
                      if (family.levelBackground.isEmpty)
                        ColoredBox(key: const ValueKey('family_level_bg_empty'), color: AppRole.surfaceSunken)
                      else
                        ImageViewWidget(
                          key: const ValueKey('family_level_bg'),
                          url: EndPoints.getImage(family.levelBackground),
                          displayName: '',
                          height: size.height.h,
                          width: double.infinity,
                          boxFit: BoxFit.cover,
                        ),
                      DecoratedBox(
                        decoration: BoxDecoration(
                          gradient: LinearGradient(
                            begin: Alignment.topCenter,
                            end: Alignment.bottomCenter,
                            colors: [AppRole.shadow(0), AppRole.shadow(0.55)],
                          ),
                        ),
                      ),
                      Padding(
                        padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w),
                        child: Row(
                          children: [
                            EntityImage(
                              key: const ValueKey('family_square_face'),
                              image: family.image,
                              name: family.name,
                              size: face,
                            ),
                            AppSpace.md.wBox,
                            Expanded(
                              child: Column(
                                mainAxisSize: MainAxisSize.min,
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                    family.name,
                                    maxLines: 1,
                                    overflow: TextOverflow.ellipsis,
                                    style: AppText.title(context, color: AppRole.onDark),
                                  ),
                                  AppSpace.xs.hBox,
                                  Row(
                                    children: [
                                      Icon(Icons.people_outline, color: AppRole.onDark, size: AppSize.iconSm.sp),
                                      AppSpace.xs.wBox,
                                      Flexible(
                                        child: Text(
                                          family.memberCount.toString(),
                                          maxLines: 1,
                                          overflow: TextOverflow.ellipsis,
                                          style: AppText.caption(context, color: AppRole.onDark),
                                        ),
                                      ),
                                      if (family.levelName.isNotEmpty) ...[
                                        AppSpace.md.wBox,
                                        Flexible(
                                          child: Text(
                                            family.levelName,
                                            maxLines: 1,
                                            overflow: TextOverflow.ellipsis,
                                            style: AppText.caption(context, color: AppRole.onDark),
                                          ),
                                        ),
                                      ],
                                    ],
                                  ),
                                ],
                              ),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// The families' card of the small profile sheet: under the couple's card; nothing for a user in no family.
final IdentityCardEntry familyIdentityCard = IdentityCardEntry(
  id: 'family',
  order: 20,
  feature: familyFeature,
  builder: (context, subject, size) {
    final family = FamilyBrief.fromPayload(subject.extras.object('family_data'));
    if (family == null || family.id <= 0 || family.name.isEmpty) return null;
    return FamilyIdentityCard(family: family, size: size);
  },
);
