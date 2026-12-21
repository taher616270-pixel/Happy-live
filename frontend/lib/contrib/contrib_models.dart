/// Room rank centre models — the web adaptation of TGParty's
/// `rank_room` (mobile/lib/src/features/room/presentation/component/
/// room_header/rank_room). One board, three periods; every figure is
/// the server's (`/api/room/contributors`), nothing is invented here:
/// a field the server did not send stays empty/0 and is not drawn.
enum ContribPeriod { daily, weekly, monthly }

class ContribEntry {
  const ContribEntry({
    required this.userId,
    required this.userCode,
    required this.name,
    required this.avatarUrl,
    required this.amount,
    this.wealthLevel = 0,
    this.wealthBadgeUrl = '',
    this.charmLevel = 0,
    this.charmBadgeUrl = '',
    this.frameUrl = '',
  });

  final String userId;

  /// The public ID the server sends as `user_code` ('' until it does).
  final String userCode;
  final String name;
  final String avatarUrl;

  /// Coins this user sent in the room during the period.
  final int amount;

  /// Sender (wealth) / receiver (charm) levels and their plate
  /// pictures, exactly as the identity enrichment sends them.
  final int wealthLevel;
  final String wealthBadgeUrl;
  final int charmLevel;
  final String charmBadgeUrl;

  /// The worn avatar frame picture, '' when none is worn.
  final String frameUrl;

  bool get hasIdentity =>
      wealthBadgeUrl.isNotEmpty ||
      charmBadgeUrl.isNotEmpty ||
      wealthLevel > 0 ||
      charmLevel > 0;
}

class ContribData {
  const ContribData({
    required this.entries,
    this.me,
    this.myRank,
  });

  /// Ranked contributors, best first (server order, at most 30).
  final List<ContribEntry> entries;

  /// The reader's own row, pinned under the list.
  final ContribEntry? me;

  /// The reader's place, null when unranked in this period.
  final int? myRank;
}
