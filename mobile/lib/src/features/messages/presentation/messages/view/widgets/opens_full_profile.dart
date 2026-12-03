import 'package:general/src/core/index.dart';

/// The chat header answers a tap anywhere on its picture, name and line by opening the person's full profile, not the small card.
void openFullProfile(BuildContext context, String userId) => Methods().userProfileNavigator(context: context, userId: userId);
