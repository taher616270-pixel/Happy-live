import 'package:general/src/core/base/slots.dart';
import 'package:general/src/features/family/family_routes.dart';

/// The family screens take the family id as a non-null String, so a push that
/// arrives without one opens the family list instead of crashing the route.
String? _familyId(Map<String, dynamic> data) {
  final id = '${data['family_id'] ?? ''}';
  return id.isEmpty ? null : id;
}

final familyPushRoute = NotificationRoute(
  id: 'family',
  feature: 'families',
  open: (nav, data) {
    final id = _familyId(data);
    if (id == null) {
      nav.pushNamed(FamilyRoutes.familyRankPage);
      return;
    }
    nav.pushNamed(FamilyRoutes.familyScreen, arguments: id);
  },
);

final familyJoinRequestPushRoute = NotificationRoute(
  id: 'request-join-family',
  feature: 'families',
  open: (nav, data) {
    final id = _familyId(data);
    if (id == null) {
      nav.pushNamed(FamilyRoutes.familyRankPage);
      return;
    }
    nav.pushNamed(FamilyRoutes.familyRequests, arguments: id);
  },
);

final familyAcceptedPushRoute = NotificationRoute(
  id: 'accept-user-family',
  feature: 'families',
  open: (nav, data) {
    final id = _familyId(data);
    if (id == null) {
      nav.pushNamed(FamilyRoutes.familyRankPage);
      return;
    }
    nav.pushNamed(FamilyRoutes.familyScreen, arguments: id);
  },
);

final familyLevelUpPushRoute = NotificationRoute(
  id: 'family-level-upgrade',
  feature: 'families',
  open: (nav, data) {
    final id = _familyId(data);
    if (id == null) {
      nav.pushNamed(FamilyRoutes.familyRankPage);
      return;
    }
    nav.pushNamed(FamilyRoutes.familyScreen, arguments: id);
  },
);
