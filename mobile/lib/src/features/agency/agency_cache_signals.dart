import 'package:general/src/components/payload_flag/payload_flag.dart';

/// The panel marks the agency badges stale (app-check `badges_agency`): the agency re-fetches them and stamps its client time after a
/// successful fetch, so the signal turns itself off on the next app-check.
final PayloadFlag agencyBadgesStale = PayloadFlag('badges_agency', null);
