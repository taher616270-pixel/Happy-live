import 'package:general/src/components/most_used/most_used_tracker.dart';

/// The gifts' own "Most Used" counters on this device.
final MostUsedTracker giftMostUsed = MostUsedTracker.ofKind('gift');

/// Synthetic category id of the "Most Used" tab in the gift sheet.
/// (-1 = none, -2 = bag, -3 = search are already taken.)
const int giftMostUsedCategoryId = -4;
