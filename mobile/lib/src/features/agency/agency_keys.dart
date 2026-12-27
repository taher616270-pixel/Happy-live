import 'package:general/src/core/cache/cache_space.dart';

/// The agency's own place in the cache: the badges answer is kept in a box of this space.
final CacheSpace agencySpace = CacheSpace('agency', maxBytes: 1 << 20)..register(feature: 'agencies');

/// Local-store names the agency feature keeps its own data under.
class AgencyKeys {
  const AgencyKeys._();

  static final String badgesBox = agencySpace.declareBox('badges');
  static const String badgesKey = 'agency_badges';
  static const String hostVisibleKey = 'host_agency_status';
}
