import 'dart:convert';

/// اسم وصورة وضع الغرفة كما يحرّرهم المالك من اللوحة (`config.room_modes`).
///
/// الوضع نفسه (عدد الكراسي والصفوف) تعريفه في الكيت وما بيتغيّرش؛ اللي بيتغيّر
/// هو الوش: [name] بدل المفتاح المترجم، و[image] بدل الكراسي المرسومة.
///
/// 🔴 السيرفر القديم مش بيبعت `room_modes` أصلًا ⇒ الخريطة بتفضل فاضية ⇒ كل
/// كارت يرجع لشكله الحالي بالحرف. أي حقل فاضي في صف موجود بيتعامل بنفس
/// المنطق: فاضي = «سيب اللي موجود».
///
/// [enabled] بيوصل من اللوحة للعلم فقط — بوابة الإظهار الفعلية هي
/// `ConstantsManager.isRoomModeEnabled` (المبنية على `active_mode`)، مصدر واحد
/// عشان ما يبقاش عندنا مفتاحين بيتخانقوا على نفس القرار.
class RoomModeMeta {
  final String id;
  final String name;
  final String image;
  final bool enabled;

  /// The seat pictures of this mode as the server resolved them (mode's own,
  /// else the global one, else ''): a stored path, '' = the bundled picture.
  final String micOpen;
  final String micClose;

  const RoomModeMeta({
    required this.id,
    this.name = '',
    this.image = '',
    this.enabled = true,
    this.micOpen = '',
    this.micClose = '',
  });

  bool get hasImage => image.isNotEmpty;
  bool get hasName => name.isNotEmpty;

  static RoomModeMeta? fromJson(dynamic raw) {
    if (raw is! Map) return null;
    final id = raw['id']?.toString().trim() ?? '';
    if (id.isEmpty) return null;
    return RoomModeMeta(
      id: id,
      name: raw['name']?.toString().trim() ?? '',
      image: raw['image']?.toString().trim() ?? '',
      enabled: raw['enabled'] != false && raw['enabled'] != 0,
      micOpen: _micSide(raw['mic_images'], 'open'),
      micClose: _micSide(raw['mic_images'], 'close'),
    );
  }

  static String _micSide(dynamic mic, String side) =>
      mic is Map ? mic[side]?.toString().trim() ?? '' : '';

  @override
  bool operator ==(Object other) =>
      other is RoomModeMeta &&
      other.id == id &&
      other.name == name &&
      other.image == image &&
      other.enabled == enabled &&
      other.micOpen == micOpen &&
      other.micClose == micClose;

  @override
  int get hashCode => Object.hash(id, name, image, enabled, micOpen, micClose);

  Map<String, dynamic> toJson() =>
      {
        'id': id,
        'name': name,
        'image': image,
        'enabled': enabled,
        'mic_images': {'open': micOpen, 'close': micClose},
      };

  /// الشكل اللي بيوصل في الـconfig: قائمة صفوف. الصف اللي من غير `id` بيتترمى
  /// بدل ما يبوّظ البارس كله.
  static Map<String, RoomModeMeta> mapFromJson(dynamic raw) {
    if (raw is! List) return const {};
    final result = <String, RoomModeMeta>{};
    for (final row in raw) {
      final meta = fromJson(row);
      if (meta != null) result[meta.id] = meta;
    }
    return Map.unmodifiable(result);
  }

  /// صيغة الكاش (Hive): نفس شكل السيرفر عشان الإقلاع البارد يقرا بنفس البارس.
  static String encodeMap(Map<String, RoomModeMeta> modes) =>
      modes.isEmpty ? '' : jsonEncode([for (final m in modes.values) m.toJson()]);

  /// كاش تالف أو فاضي = خريطة فاضية = السلوك الافتراضي، مش سبب لفشل إقلاع.
  static Map<String, RoomModeMeta> decodeMap(String? raw) {
    if (raw == null || raw.isEmpty) return const {};
    try {
      return mapFromJson(jsonDecode(raw));
    } catch (_) {
      return const {};
    }
  }
}
