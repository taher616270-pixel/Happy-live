/// The route names the family feature owns. They sat in `core/routes/routes.dart`
/// (so every screen could push them by name); the profile rows and
/// the notifications now reach the family screens through slots, and the names live
/// with the screens. The strings are unchanged.
abstract final class FamilyRoutes {
  static const String familyScreen = "/family_screen";
  static const String createFamilyScreen = "/create_family_screen";
  static const String familyRankPage = "/family_rank_screen";
  static const String familyRequests = "/family_requests";
  static const String familyMembers = "/family_members";
  static const String deleteScreen = "/deleteScreen";
  static const String createFamilyIntro = "/create_family_intro";
}
