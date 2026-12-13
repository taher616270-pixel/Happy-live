import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/agency/agency_strings.dart';
import 'package:general/src/features/agency/presentation/ranking/agency_rank_board.dart';

/// Top-level so a container rebuild registers the very same object again. Order 50 and the title are the slot the board held
/// when the screen drew it itself. An entry of the `ranking.tab` place; the screen hands the builder the values of its look.
final PlaceEntry agencyRankingTab = PlaceEntry(
  id: 'agency',
  order: 50,
  feature: 'agencies',
  data: {
    'titleKey': AgencyStrings.agency1,
    'builder': (BuildContext _, Map<String, Object?> scope) =>
        AgencyRankBoard(scope: AgencyRankScope(scope)),
  },
);
