/// ألعاب الغرفة السريعة كما في حزمة الغرف الأصلية:
/// النرد / حجر ورقة مقص / الرقم المحظوظ. النتيجة تأتي من الخادم (kind/value).
enum RoomInteractionKind { dice, rps, lucky }

extension RoomInteractionKindWire on RoomInteractionKind {
  String get wire => switch (this) {
        RoomInteractionKind.dice => 'dice',
        RoomInteractionKind.rps => 'rps',
        RoomInteractionKind.lucky => 'lucky',
      };

  String get label => switch (this) {
        RoomInteractionKind.dice => 'النرد',
        RoomInteractionKind.rps => 'حجر ورقة مقص',
        RoomInteractionKind.lucky => 'الرقم المحظوظ',
      };

  /// أيقونة البلاطة كما في الحزمة (number-12 / rps_game_icon / dices).
  String get tileAsset => switch (this) {
        RoomInteractionKind.dice =>
          '../mobile/lib/src/features/room/assets/icons/dices.png',
        RoomInteractionKind.rps =>
          '../mobile/lib/src/features/room/assets/icons/rps_game_icon.png',
        RoomInteractionKind.lucky =>
          '../mobile/lib/src/features/room/assets/icons/number-12.png',
      };

  static RoomInteractionKind? fromWire(String? value) => switch (value) {
        'dice' => RoomInteractionKind.dice,
        'rps' => RoomInteractionKind.rps,
        'lucky' => RoomInteractionKind.lucky,
        _ => null,
      };
}

/// أصول النتائج المنسوخة كما هي من الحزمة.
abstract final class RoomInteractionAssets {
  static String diceFace(int value) {
    final face = value.clamp(1, 6);
    return '../mobile/lib/src/features/room/interactions/assets/icons/dice$face.png';
  }

  /// 0 حجر / 1 ورقة / 2 مقص (img_1/img_2/img_3 في الحزمة).
  static String rpsFace(int value) {
    final face = value.clamp(0, 2) + 1;
    return '../mobile/lib/src/features/room/interactions/assets/images/img_$face.png';
  }

  static String luckyDigit(int digit) {
    final d = digit.clamp(1, 9);
    return '../mobile/lib/src/features/room/interactions/assets/icons/ic_digital_$d.png';
  }

  static const String luckySvga =
      '../mobile/lib/src/features/room/interactions/assets/icons/number.svga';
  static const String dicesIcon = '../mobile/lib/src/features/room/assets/icons/dices.png';
}
