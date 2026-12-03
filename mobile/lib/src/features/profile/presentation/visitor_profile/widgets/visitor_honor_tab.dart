import 'package:general/src/core/index.dart';
import 'package:general/src/core/base/slots.dart';

/// تاب شرف - Medals + Gift Wall (Frames) + Titles + Entrance effects
class VisitorHonorTab extends StatelessWidget {
  final String userId;

  const VisitorHonorTab({
    super.key,
    required this.userId,
  });

  @override
  Widget build(BuildContext context) {
    return ListView(
      // Nested inside the general tab's scroll: shrink-wrapped, the parent owns the vertical scroll.
      shrinkWrap: true,
      physics: const NeverScrollableScrollPhysics(),
      padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.md.h),
      children: [
        for (final section in userProfileSections.visible())
          if (section.placement == UserProfilePlacement.honor)
            section.build(context, UserProfileSubject(id: userId)),
      ],
    );
  }
}
