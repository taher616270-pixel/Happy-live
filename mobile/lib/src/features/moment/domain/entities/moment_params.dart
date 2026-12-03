import 'package:general/src/features/moment/domain/entities/moment_gift.dart';

/// Route arguments owned by the moment feature. Moved verbatim out of
/// `core/base/parameters.dart` so `core` no longer imports moment entities.

class GiftRankArguments {
  final List<MomentGiftEntity> momentGiftList;
  final int topIndexes;

  GiftRankArguments({
    required this.momentGiftList,
    required this.topIndexes,
  });
}
