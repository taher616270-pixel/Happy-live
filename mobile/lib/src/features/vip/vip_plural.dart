import 'package:general/src/core/index.dart';
import 'package:general/src/features/vip/vip_strings.dart';

/// The texts of one noun: the plain one (a count of one, every count of a hundred and more, and every count a language gives no other form),
/// then the forms a language with a dual and a plural of its own writes (Arabic: "عملتان", "3 عملات", "11 عملة").
typedef _Noun = ({String plain, String two, String few, String many, String one});

const _coins = (plain: VipStrings.coinsCount, two: VipStrings.coinsTwo, few: VipStrings.coinsFew, many: VipStrings.coinsMany, one: VipStrings.coinsCount);
const _days = (plain: VipStrings.daysCount, two: VipStrings.daysTwo, few: VipStrings.daysFew, many: VipStrings.daysMany, one: VipStrings.daysCount);
const _privileges = (plain: VipStrings.nPrivileges, two: VipStrings.nPrivilegesTwo, few: VipStrings.nPrivilegesFew, many: VipStrings.nPrivilegesMany, one: VipStrings.nPrivilegesOne);
const _privilegesOf = (plain: VipStrings.privilegesOf, two: VipStrings.privilegesOfTwo, few: VipStrings.privilegesOfFew, many: VipStrings.privilegesOfMany, one: VipStrings.privilegesOfOne);
const _privilegesInLevel = (plain: VipStrings.privilegesInYourLevel, two: VipStrings.privilegesInYourLevelTwo, few: VipStrings.privilegesInYourLevelFew, many: VipStrings.privilegesInYourLevelMany, one: VipStrings.privilegesInYourLevelOne);
const _includes = (plain: VipStrings.includesPrivileges, two: VipStrings.includesPrivilegesTwo, few: VipStrings.includesPrivilegesFew, many: VipStrings.includesPrivilegesMany, one: VipStrings.includesPrivilegesOne);
const _unlocks = (plain: VipStrings.unlocksPrivileges, two: VipStrings.unlocksPrivilegesTwo, few: VipStrings.unlocksPrivilegesFew, many: VipStrings.unlocksPrivilegesMany, one: VipStrings.unlocksPrivilegesOne);
const _daysLeftOf = (plain: VipStrings.daysLeftOf, two: VipStrings.daysLeftOfTwo, few: VipStrings.daysLeftOfFew, many: VipStrings.daysLeftOfMany, one: VipStrings.daysLeftOfOne);
const _daysLeftOnly = (plain: VipStrings.daysLeftOnly, two: VipStrings.daysLeftOnlyTwo, few: VipStrings.daysLeftOnlyFew, many: VipStrings.daysLeftOnlyMany, one: VipStrings.daysLeftOnlyOne);
const _yourLevelLeft = (plain: VipStrings.yourLevelDaysLeft, two: VipStrings.yourLevelDaysLeftTwo, few: VipStrings.yourLevelDaysLeftFew, many: VipStrings.yourLevelDaysLeftMany, one: VipStrings.yourLevelDaysLeftOne);

/// [count] of [noun] in the language of the app: the form the language's own plural rules give that count, or the plain text when the language
/// has no text for that form (a key a language does not translate reads back as itself).
String _written(_Noun noun, int count) {
  // a price or a term of a level is paid, so it is written in full with its thousands grouped (1,000,000), never shortened
  return _writtenBy(noun, count, {'count': AppNum.full(count)});
}

String _fill(String text, Map<String, String> args) => args.entries.fold(text, (t, e) => t.replaceAll('{${e.key}}', e.value));

/// A text with named parts whose wording follows the number [by] (one of them, or another): "4 of 6 privileges" follows the 6, "3 days left of 5" the 3.
String _writtenBy(_Noun noun, int by, Map<String, String> args) {
  final form = Intl.pluralLogic<String>(by, one: 'one', two: 'two', few: 'few', many: 'many', other: 'plain', locale: AppLanguage.code);
  final key = switch (form) {
    'one' => noun.one,
    'two' => noun.two,
    'few' => noun.few,
    'many' => noun.many,
    _ => noun.plain,
  };
  final text = key.tr(namedArgs: args);
  return text == _fill(key, args) ? noun.plain.tr(namedArgs: args) : text;
}

/// "6 privileges" / "6 امتيازات".
String vipPrivileges(int count) => _written(_privileges, count);

/// "4 of 6 privileges" / "4 من 6 امتيازات": the unit follows the total.
String vipPrivilegesOf(int count, int total) => _writtenBy(_privilegesOf, total, {'count': '$count', 'total': '$total'});

/// "4 of 6 privileges in your level".
String vipPrivilegesInLevel(int count, int total) => _writtenBy(_privilegesInLevel, total, {'count': '$count', 'total': '$total'});

/// "Includes 5 of 6 privileges".
String vipIncludesPrivileges(int count, int total) => _writtenBy(_includes, total, {'count': '$count', 'total': '$total'});

/// "Unlocks 2 privileges:".
String vipUnlocksPrivileges(int count) => _writtenBy(_unlocks, count, {'count': '$count'});

/// "12 of 30 days left" / "باقي 3 أيام من 5": the unit follows the days left.
String vipDaysLeftOf(int left, int total) => _writtenBy(_daysLeftOf, left, {'left': '$left', 'total': '$total'});

/// "12 days left".
String vipDaysLeftOnly(int left) => _writtenBy(_daysLeftOnly, left, {'left': '$left'});

/// "Your level - 3 days left".
String vipYourLevelDaysLeft(int left) => _writtenBy(_yourLevelLeft, left, {'days': '$left'});

/// "5000 Coins" / "5000 عملة": the price of a level, with the unit in the form its count takes.
String vipCoins(int count) => _written(_coins, count);

/// The coin word alone, in the form [count] takes ("Coins", "عملة", "عملتان"): the same text as [vipCoins] with no number in it.
String vipCoinsUnit(int count) => _writtenBy(_coins, count, {'count': ''}).trim();

/// "30 days" / "30 يومًا": the length of a level, with the unit in the form its count takes.
String vipDays(int count) => _written(_days, count);

/// The price as the server sent it (int, numeric string, double): a text that is no number is written as it came, with the plain unit.
String vipCoinsOf(String price) {
  final count = int.tryParse(price.trim());
  return count == null ? VipStrings.coinsCount.tr(namedArgs: {'count': price}) : vipCoins(count);
}

/// The length as the server sent it: a text that is no number is written as it came, with the plain unit.
String vipDaysOf(String days) {
  final count = int.tryParse(days.trim());
  return count == null ? VipStrings.daysCount.tr(namedArgs: {'count': days}) : vipDays(count);
}
