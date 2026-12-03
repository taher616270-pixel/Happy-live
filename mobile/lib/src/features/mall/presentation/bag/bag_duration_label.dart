import 'package:general/src/features/mall/bag_time_left.dart';
import 'package:general/src/features/mall/mall_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/mall/mall.dart';

/// The line under a bag cell. A pack nobody wore yet has no `expire`: its clock starts at the first use (owner decision 10-15).
String bagDurationLabel(MyBagEntity data) {
  final expire = data.expire ?? '';
  if (expire.isEmpty) {
    final days = data.days ?? 0;
    final start = MallStrings.durationStartsOnFirstUse.tr();
    return days > 0
        ? '$start - ${daysOfAWare(days)}'
        : start;
  }
  return expire.length > 10
      ? getTimeDifference(expire)
      : '$expire ${StringManager.days.tr()}';
}
