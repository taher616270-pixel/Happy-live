import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/entities/user_entity.dart';

/// The blocks the features register on a profile's general tab (the agency card, the family card, the couple card...),
/// in their order; each draws its own title. Nothing registered, nothing drawn.
class VisitorRelationTab extends StatelessWidget {
  final UserEntity? user;

  const VisitorRelationTab({
    super.key,
    required this.user,
  });

  @override
  Widget build(BuildContext context) {
    final subject = UserProfileSubject(
      id: user?.id.toString() ?? '',
      name: user?.name,
      image: user?.profile?.image,
      data: {
        // every field a feature keeps on the user: the sections read their own
        ...?user?.extras.values,
      },
    );
    return ListView(
      // Nested inside the general tab's scroll: shrink-wrapped, the parent owns the vertical scroll.
      shrinkWrap: true,
      physics: const NeverScrollableScrollPhysics(),
      padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.md.h),
      children: [
        for (final section in userProfileSections.visible())
          if (section.placement == UserProfilePlacement.section) ...[
            section.build(context, subject),
            16.hBox,
          ],
      ],
    );
  }
}
