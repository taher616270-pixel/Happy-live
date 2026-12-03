import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/wallet/diamonds/user_diamond_strings.dart';
import 'package:general/src/features/wallet/diamonds/user_diamond_panel.dart';
import 'package:general/src/features/wallet/wallet_slots.dart';

/// Id of the diamonds tab the wallet draws itself (the user diamond, for every user).
const String userDiamondTabId = 'user_diamond';

/// The wallet's own second tab, registered in the same `wallet.tab` place the features use, right after coins. It draws no balance card
/// under the header: the page holds its own.
final PlaceEntry userDiamondTab = PlaceEntry(
  id: userDiamondTabId,
  order: 10,
  feature: walletFeature,
  data: {
    'titleKey': UserDiamondStrings.tab,
    'builder': (context) => const UserDiamondPanel(),
  },
);
