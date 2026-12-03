import 'package:general/src/core/base/deep_link_handler.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/presentation/visitor_profile/screens/visitor_profile_page.dart';

/// `profile_<userId>` — opens a user profile.
///
/// The visitor page it reads its "already open on this user" marker from is the
/// profile feature's own (`VisitorProfilePage`, which `ProfileModule` routes to),
/// so the import moves from core to inside the feature.
class ProfileDeepLinkHandler implements DeepLinkHandler {
  const ProfileDeepLinkHandler();

  static const String _prefix = 'profile_';

  @override
  bool canHandle(DeepLink link) => link.hasPrefix(_prefix);

  @override
  Future<void> handle(BuildContext context, DeepLink link) async {
    final String userId = link.stripPrefix(_prefix);

    if (VisitorProfilePage.currentUserId == userId) {
      return;
    }

    if (VisitorProfilePage.currentUserId != "" &&
        VisitorProfilePage.currentUserId != userId) {
      Navigator.popUntil(
        context,
        (route) {
          return route.settings.name == Routes.layout;
        },
      );
      Methods().userProfileNavigator(
        context: context,
        userId: userId,
      );
    } else {
      Methods().userProfileNavigator(
        context: context,
        userId: userId,
      );
    }
  }
}
