import 'package:general/src/core/index.dart';

/// One privilege on the VIP Settings screen, as `GET /vips/settings` answers it: every privilege the installed features registered, whether the
/// user's level unlocks it, whether it has a button, the button's state and the lowest level that unlocks it.
class VipSettingRow extends Equatable {
  const VipSettingRow({
    required this.type,
    required this.name,
    this.title = '',
    this.img1 = '',
    this.img2 = '',
    this.unlocked = false,
    this.switchable = false,
    this.isOn = false,
    this.minLevel,
    this.minLevelName = '',
  });

  factory VipSettingRow.fromJson(Map<String, dynamic> json) => VipSettingRow(
        type: parseValue<int>(json['type'], 0),
        name: parseValue<String>(json['name'], ''),
        title: parseValue<String>(json['title'], ''),
        img1: parseValue<String>(json['img1'], ''),
        img2: parseValue<String>(json['img2'], ''),
        unlocked: parseValue<bool>(json['unlocked'], false),
        switchable: parseValue<bool>(json['switchable'], false),
        isOn: parseValue<bool>(json['is_on'], false),
        minLevel: json['min_level'] == null ? null : parseValue<int>(json['min_level'], 0),
        minLevelName: parseValue<String>(json['min_level_name'], ''),
      );

  final int type;
  final String name;
  final String title;
  final String img1;
  final String img2;
  final bool unlocked;
  final bool switchable;
  final bool isOn;
  final int? minLevel;
  final String minLevelName;

  VipSettingRow withOn(bool on) => VipSettingRow(
        type: type,
        name: name,
        title: title,
        img1: img1,
        img2: img2,
        unlocked: unlocked,
        switchable: switchable,
        isOn: on,
        minLevel: minLevel,
        minLevelName: minLevelName,
      );

  @override
  List<Object?> get props => [type, name, title, img1, img2, unlocked, switchable, isOn, minLevel, minLevelName];
}

/// The whole settings answer: the level that runs (null when none runs), how many privileges it unlocks and the rows.
class VipSettingsData extends Equatable {
  const VipSettingsData({this.level, this.unlocked = 0, this.total = 0, this.rows = const []});

  factory VipSettingsData.fromJson(Map<String, dynamic> json) => VipSettingsData(
        level: json['level'] == null ? null : parseValue<int>(json['level'], 0),
        unlocked: parseValue<int>(json['unlocked'], 0),
        total: parseValue<int>(json['total'], 0),
        rows: json['privileges'] is List
            ? [for (final r in json['privileges'] as List) if (r is Map<String, dynamic>) VipSettingRow.fromJson(r)]
            : const [],
      );

  final int? level;
  final int unlocked;
  final int total;
  final List<VipSettingRow> rows;

  VipSettingsData withRow(VipSettingRow row) => VipSettingsData(
        level: level,
        unlocked: unlocked,
        total: total,
        rows: [for (final r in rows) r.type == row.type ? row : r],
      );

  @override
  List<Object?> get props => [level, unlocked, total, rows];
}

/// One line of the gift history: a VIP the user sent or received.
class VipGiftEntry extends Equatable {
  const VipGiftEntry({required this.id, required this.sent, required this.level, required this.days, required this.userName, this.createdAt});

  factory VipGiftEntry.fromJson(Map<String, dynamic> json) => VipGiftEntry(
        id: parseValue<int>(json['id'], 0),
        sent: json['direction'] == 'sent',
        level: json['level'] == null ? null : parseValue<int>(json['level'], 0),
        days: parseValue<int>(json['days'], 0),
        userName: parseValue<String>(json['user_name'], ''),
        createdAt: DateTime.tryParse(parseValue<String>(json['created_at'], '')),
      );

  final int id;
  final bool sent;
  final int? level;
  final int days;
  final String userName;
  final DateTime? createdAt;

  @override
  List<Object?> get props => [id, sent, level, days, userName, createdAt];
}

/// The person a gift would go to: [userId] is the small id the send uses, [number] the one people see and search by.
class VipRecipient extends Equatable {
  const VipRecipient({required this.userId, required this.name, required this.number, this.img = ''});

  factory VipRecipient.fromJson(Map<String, dynamic> json) => VipRecipient(
        userId: parseValue<int>(json['user_id'], 0),
        name: parseValue<String>(json['name'], ''),
        number: parseValue<String>(json['number'], ''),
        img: parseValue<String>(json['img'], ''),
      );

  final int userId;
  final String name;
  final String number;
  final String img;

  @override
  List<Object?> get props => [userId, name, number, img];
}
