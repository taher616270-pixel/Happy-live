import 'package:general/src/features/chats/chat_strings.dart';
import 'package:general/src/core/index.dart';

String chatDayLabel(DateTime when) {
  final local = when.toLocal();
  final now = DateTime.now();
  final today = DateTime(now.year, now.month, now.day);
  final that = DateTime(local.year, local.month, local.day);
  final diff = today.difference(that).inDays;
  if (diff == 0) return StringManager.today.tr();
  if (diff == 1) return StringManager.yesterday.tr();
  if (diff >= 2 && diff <= 6) return chatWeekdayLabel(that.weekday);
  return '${that.day} ${_monthAr(that.month)} ${that.year}';
}

String chatDayLabelFromMs(int ms) =>
    chatDayLabel(DateTime.fromMillisecondsSinceEpoch(ms));

String? chatDayLabelFromIso(String? iso) {
  if (iso == null || iso.isEmpty) return null;
  final dt = DateTime.tryParse(iso);
  if (dt == null) return null;
  return chatDayLabel(dt);
}

bool sameLocalDayMs(int a, int b) {
  final da = DateTime.fromMillisecondsSinceEpoch(a).toLocal();
  final dbb = DateTime.fromMillisecondsSinceEpoch(b).toLocal();
  return da.year == dbb.year && da.month == dbb.month && da.day == dbb.day;
}

bool sameLocalDayIso(String? a, String? b) {
  final da = a == null ? null : DateTime.tryParse(a);
  final dbb = b == null ? null : DateTime.tryParse(b);
  if (da == null || dbb == null) return true;
  final la = da.toLocal();
  final lb = dbb.toLocal();
  return la.year == lb.year && la.month == lb.month && la.day == lb.day;
}

String chatWeekdayLabel(int weekday) {
  switch (weekday) {
    case DateTime.saturday:
      return ChatStrings.weekdaySaturday.tr();
    case DateTime.sunday:
      return ChatStrings.weekdaySunday.tr();
    case DateTime.monday:
      return ChatStrings.weekdayMonday.tr();
    case DateTime.tuesday:
      return ChatStrings.weekdayTuesday.tr();
    case DateTime.wednesday:
      return ChatStrings.weekdayWednesday.tr();
    case DateTime.thursday:
      return ChatStrings.weekdayThursday.tr();
    case DateTime.friday:
      return ChatStrings.weekdayFriday.tr();
  }
  return '';
}

String _monthAr(int month) {
  const monthKeys = [
    ChatStrings.monthJanuary,
    ChatStrings.monthFebruary,
    ChatStrings.monthMarch,
    ChatStrings.monthApril,
    ChatStrings.monthMay,
    ChatStrings.monthJune,
    ChatStrings.monthJuly,
    ChatStrings.monthAugust,
    ChatStrings.monthSeptember,
    ChatStrings.monthOctober,
    ChatStrings.monthNovember,
    ChatStrings.monthDecember,
  ];
  return monthKeys[(month - 1).clamp(0, 11)].tr();
}

class ChatDaySeparator extends StatelessWidget {
  const ChatDaySeparator({super.key, required this.label});

  final String label;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Container(
        margin: context.paddingSymmetric(vertical: AppSpace.sm),
        padding: context.paddingSymmetric(vertical: AppSpace.xs, horizontal: AppSpace.md),
        decoration: BoxDecoration(
          color: ColorManager.surfaceCardColor,
          borderRadius: AppRadius.md.radius,
        ),
        child: TextWidget(
          label,
          isTranslate: false,
          style: context.bodySmall.colorExt(ColorManager.secondaryText),
        ),
      ),
    );
  }
}

class ChatStartIndicator extends StatelessWidget {
  const ChatStartIndicator({super.key});

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: context.paddingSymmetric(vertical: AppSpace.md),
        child: TextWidget(
          ChatStrings.noOlderMessages,
          style: context.bodySmall.colorExt(ColorManager.secondaryText),
        ),
      ),
    );
  }
}
