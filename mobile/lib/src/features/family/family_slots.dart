import 'package:general/src/features/family/family_strings.dart';
import 'package:general/src/features/family/family_assets.dart';

import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/family/family_routes.dart';

/// App-switch slug of the families (the server's `app_features.families`).
const String familyFeature = 'families';

/// Id of the families row in the profile menu.
const String familyMenuEntryId = 'family';

/// The little the profile payloads say about the family a user belongs to
/// (`family_data`): enough for a card. Parsed here, so the base carries the
/// payload as it came and never a family class.
class FamilyBrief {
  const FamilyBrief({
    required this.id,
    required this.name,
    required this.image,
    required this.memberCount,
    required this.ownerId,
    this.levelName = '',
    this.levelBackground = '',
  });

  final int id;
  final String name;
  final String image;
  final int memberCount;
  final int ownerId;

  /// The family's level: its name and the background picture the admin set for it (empty: none).
  final String levelName;
  final String levelBackground;

  static FamilyBrief? fromPayload(Object? raw) {
    if (raw is! Map) return null;
    final json = Map<String, dynamic>.from(raw);
    final level = json['level'] is Map ? Map<String, dynamic>.from(json['level'] as Map) : const <String, dynamic>{};
    return FamilyBrief(
      id: parseValue<int>(json['id'], 0),
      name: parseValue<String>(json['family_name'], ''),
      image: parseValue<String>(json['img'], ''),
      memberCount: parseValue<int>(json['num_of_members'], 0),
      ownerId: parseValue<int>(json['owner_id'], 0),
      levelName: parseValue<String>(level['level_name'], ''),
      levelBackground: parseValue<String>(level['level_bg'], ''),
    );
  }
}

/// The families row of the profile menu. Each skin has its own place for it: first in the
/// header-art grid (after the invitation row) and in the asri grid, after the
/// charge agency in the classic card, first in the zujaji list.
final ProfileMenuEntry familyMenuEntry = ProfileMenuEntry(
  id: familyMenuEntryId,
  order: 6,
  feature: familyFeature,
  titleKey: FamilyStrings.family,
  iconKey: 'families.menu.icon',
  hasDot: true,
  spots: const {
    ProfileMenuSkin('header_art'): ProfileMenuSpot.first,
    ProfileMenuSkin('classic'): ProfileMenuSpot.after('charge_agency'),
    ProfileMenuSkin('grid'): ProfileMenuSpot.first,
  },
  iconBuilder: (_) => ImageWidget(
    image: FamilyAssets.familyIcon,
    height: 30,
    width: 30,
    boxFit: BoxFit.contain,
  ),
  onTap: (context) => Navigator.pushNamed(context, FamilyRoutes.familyRankPage),
);

/// The family card on someone else's profile (asri): between the agency card
/// (order 10) and the supporters.
final UserProfileSection familyProfileSection = UserProfileSection(
  id: 'family',
  order: 29,
  feature: familyFeature,
  subjectBuilder: (context, subject) {
    final family = FamilyBrief.fromPayload(subject.data['family_data']);
    if (family == null) return const SizedBox.shrink();
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _SectionTitle(title: FamilyStrings.family.tr(), color: ColorManager.primary),
        AppSpace.sm.hBox,
        _FamilyCard(
          family: family,
          onTap: () {
            if (family.ownerId != 0) {
              Navigator.pushNamed(context, FamilyRoutes.familyScreen,
                  arguments: '${subject.data['family_id']}');
            } else {
              Navigator.pushNamed(context, FamilyRoutes.familyRankPage);
            }
          },
        ),
      ],
    );
  },
);

class _SectionTitle extends StatelessWidget {
  final String title;
  final Color color;

  const _SectionTitle({required this.title, required this.color});

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        Container(
          width: 4.w,
          height: 18.h,
          decoration: BoxDecoration(
            color: color,
            borderRadius: BorderRadius.circular(AppRadius.full),
          ),
        ),
        AppSpace.sm.wBox,
        Text(
          title,
          style: AppText.title(context),
        ),
      ],
    );
  }
}

class _FamilyCard extends StatelessWidget {
  final FamilyBrief family;
  final VoidCallback onTap;

  const _FamilyCard({required this.family, required this.onTap});

  @override
  Widget build(BuildContext context) {
    return AppCard(
      child: AppListRow(
        title: family.name,
        onTap: onTap,
        leading: EntityImage(image: family.image, name: family.name, size: AppSize.avatarMd.h),
        trailing: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(
              family.memberCount.toString(),
              style: AppText.caption(context),
            ),
            AppSpace.xs.wBox,
            Icon(Icons.people_outline,
                color: AppRole.textSecondary, size: AppSize.iconSm.sp),
          ],
        ),
      ),
    );
  }
}

