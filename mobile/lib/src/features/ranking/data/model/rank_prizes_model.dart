/// The prizes of one board as `GET ranking/prizes` answers them: for each schedule a prize is paid on, the ranges of places and what each pays. Read
/// leniently: a field that is not what it should be is left out, so an answer of another shape (or none) reads as a board with no prize.
class RankPrizes {
  /// Schedule name (`daily`, `weekly`, `monthly`) to its ranges, best places first.
  final Map<String, List<PrizeRange>> schedules;

  const RankPrizes(this.schedules);

  static const RankPrizes none = RankPrizes({});

  static const List<String> scheduleNames = ['daily', 'weekly', 'monthly'];

  /// The schedule an inner tab of a board stands for: the hourly tab shows the day's prizes (an hour pays none).
  static const List<String> scheduleOfTab = ['daily', 'daily', 'weekly', 'monthly'];

  /// True when any schedule has a prize: the prize button is drawn only then.
  bool get isEmpty => schedules.values.every((r) => r.isEmpty);

  List<PrizeRange> forTab(int tab) => schedules[scheduleOfTab[tab.clamp(0, scheduleOfTab.length - 1)]] ?? const [];

  factory RankPrizes.fromJson(Object? json) {
    final raw = json is Map ? json['schedules'] : null;
    if (raw is! Map) return none;
    final out = <String, List<PrizeRange>>{};
    for (final name in scheduleNames) {
      final list = raw[name];
      out[name] = [
        if (list is List)
          for (final r in list)
            if (r is Map) PrizeRange._from(r),
      ].whereType<PrizeRange>().toList();
    }
    return RankPrizes(out);
  }
}

/// A whole number out of what a server sent: an int, a double with no fraction (JSON of some stacks writes `3.0`) or a numeric text; null for anything else.
int? wholeNumber(Object? v) {
  if (v is int) return v;
  if (v is num) return v == v.truncateToDouble() && v.isFinite ? v.toInt() : null;
  if (v is String) {
    final n = num.tryParse(v.trim());
    return n == null ? null : wholeNumber(n);
  }
  return null;
}

/// The places [min] to [max] and what each of them is paid.
class PrizeRange {
  final int min;
  final int max;
  final List<Prize> prizes;

  const PrizeRange(this.min, this.max, this.prizes);

  bool get isSingle => min == max;

  static PrizeRange? _from(Map r) {
    final min = wholeNumber(r['min']);
    final max = wholeNumber(r['max']);
    if (min == null || min < 1) return null;
    final prizes = [
      if (r['prizes'] is List)
        for (final p in r['prizes'] as List)
          if (p is Map) Prize._from(p),
    ].whereType<Prize>().toList();
    if (prizes.isEmpty) return null;
    return PrizeRange(min, max != null && max >= min ? max : min, prizes);
  }
}

/// One prize: its [kind] (coins, vip, ware, badge ...), the [name] and [image] the store gives it, the coin [amount] of a coin prize and the [days] it lasts.
class Prize {
  final String kind;
  final String name;
  final String image;
  final int? amount;
  final int? days;

  const Prize(this.kind, this.name, this.image, this.amount, this.days);

  static Prize? _from(Map p) {
    final kind = p['kind'];
    if (kind is! String || kind.isEmpty) return null;
    final name = p['name'];
    final image = p['image'];
    final amount = wholeNumber(p['amount']);
    final days = wholeNumber(p['days']);
    return Prize(
      kind,
      name is String ? name : '',
      image is String ? image : '',
      amount,
      days != null && days > 0 ? days : null,
    );
  }
}
