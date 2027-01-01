import 'package:general/src/features/vip/domain/entity/vip_bag_item_entity.dart';
import 'package:general/src/features/vip/domain/entity/vip_center_entity.dart' as catalog;

/// What the VIP screens decide from the levels and the bag, with no widget in it.
abstract final class VipCenterLogic {
  /// The subscription that runs now (the one the centre is about), or null when none does: running means the server's `active` word and an end
  /// that has not passed.
  static VipBagItemEntity? running(List<VipBagItemEntity> bag, {DateTime? now}) {
    final seconds = (now ?? DateTime.now()).millisecondsSinceEpoch ~/ 1000;
    for (final item in bag) {
      if (item.state != VipBagItemEntity.stateActive) continue;
      final end = item.endsAt;
      if (end != null && end > 0 && end < seconds) continue;
      return item;
    }
    return null;
  }

  /// Whole days left of [item]: 0 when it never started or has ended; null when it never ends.
  static int? daysLeft(VipBagItemEntity item, {DateTime? now}) {
    final end = item.endsAt;
    if (end == null) return 0;
    if (end == 0) return null;
    final seconds = (now ?? DateTime.now()).millisecondsSinceEpoch ~/ 1000;
    final left = end - seconds;
    return left <= 0 ? 0 : (left / 86400).ceil();
  }

  /// How much of the subscription is left, 0 to 1; null when it has no length to measure (or never ends).
  static double? progress(VipBagItemEntity item, {DateTime? now}) {
    final left = daysLeft(item, now: now);
    if (left == null || item.totalDays <= 0) return null;
    return (left / item.totalDays).clamp(0.0, 1.0);
  }

  /// The catalogue entry of a bag row (by the level's id, else its level number).
  static catalog.VipCenterEntity? levelOf(List<catalog.VipCenterEntity> levels, VipBagItemEntity item) {
    for (final l in levels) {
      if (l.id != null && l.id == item.vip?.id) return l;
    }
    for (final l in levels) {
      if (l.level != null && l.level == item.vip?.level) return l;
    }
    return null;
  }

  /// The levels by their number, lowest first.
  static List<catalog.VipCenterEntity> sorted(List<catalog.VipCenterEntity> levels) =>
      [...levels]..sort((a, b) => (a.level ?? 0).compareTo(b.level ?? 0));

  /// The level just above [level] (null when [level] is the top, or none is given).
  static catalog.VipCenterEntity? next(List<catalog.VipCenterEntity> levels, int? level) {
    if (level == null) return null;
    for (final l in sorted(levels)) {
      if ((l.level ?? 0) > level) return l;
    }
    return null;
  }

  /// The privileges [level] has that [from] has not (nothing to compare with: all of the level's).
  static List<catalog.PrivilegsEntity> addedBy(catalog.VipCenterEntity level, catalog.VipCenterEntity? from) {
    final mine = {
      for (final p in from?.privilgesData ?? const <catalog.PrivilegsEntity>[])
        if (p.active) p.id,
    };
    return [
      for (final p in level.privilgesData ?? const <catalog.PrivilegsEntity>[])
        if (p.active && !mine.contains(p.id)) p,
    ];
  }

  /// How many of the privileges a level carries (the active ones) and how many there are.
  static ({int have, int total}) privilegeCount(catalog.VipCenterEntity level) {
    final all = level.privilgesData ?? const <catalog.PrivilegsEntity>[];
    return (have: all.where((p) => p.active).length, total: all.length);
  }

  /// The bag rows to list: not ended, the running one first, then the others as the server sent them.
  static List<VipBagItemEntity> bagRows(List<VipBagItemEntity> bag, {int? level}) {
    final rows = [
      for (final item in bag)
        if (item.state != VipBagItemEntity.stateEnded && (level == null || item.vip?.level == level)) item,
    ];
    final active = rows.where((r) => r.state == VipBagItemEntity.stateActive).toList();
    return [...active, ...rows.where((r) => r.state != VipBagItemEntity.stateActive)];
  }

  /// The level numbers in the bag, lowest first (the bag's tabs).
  static List<int> bagLevels(List<VipBagItemEntity> bag) {
    final levels = {for (final i in bag) if (i.state != VipBagItemEntity.stateEnded && i.vip?.level != null) i.vip!.level!}.toList()..sort();
    return levels;
  }

  /// Only a VIP still in the bag (never started) can be given away: the server refuses a running or stopped one.
  static bool canGive(VipBagItemEntity item) => item.state == VipBagItemEntity.stateBag;
}
